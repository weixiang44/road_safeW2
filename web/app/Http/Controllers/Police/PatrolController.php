<?php

namespace App\Http\Controllers\Police;

use App\Http\Controllers\Controller;
use App\Http\Controllers\HotspotController;
use App\Http\Controllers\ReportController as PublicReports;
use App\Models\User;
use App\Support\Databases;
use App\Support\Offenders;
use App\Support\People;
use App\Services\HubApiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Patrol planning and enforcement activities (DFD 5.0 Traffic Enforcement).
 * Stored in the Enforcement database: PostgreSQL on the Ubuntu VM, so table names are lowercase in code.
 */
class PatrolController extends Controller
{
    public const TYPES = ['Patrol', 'Roadblock', 'Speed trap', 'Awareness campaign'];
    public const STATUSES = ['Planned', 'Ongoing', 'Completed', 'Cancelled'];
    public const CREW_ROLES = ['Team leader', 'Officer'];

    /** Which status a patrol can move to from each status. */
    public const NEXT = [
        'Planned' => ['Ongoing', 'Cancelled'],
        'Ongoing' => ['Completed', 'Cancelled'],
        'Completed' => [],
        'Cancelled' => [],
    ];

    public function index(Request $request, HubApiService $hub): View
    {
        // Read enforcement activities through FastAPI; the Exabytes host has no PDO PostgreSQL driver.
        $status = in_array($request->query('status'), self::STATUSES, true) ? $request->query('status') : null;
        $type = in_array($request->query('type'), self::TYPES, true) ? $request->query('type') : null;

        try {
            $response = $hub->query('pg', 'patrol_activity_list');
            $allPatrols = collect($response['rows'] ?? [])
                ->map(fn ($row) => (object) $row);

            if ($status) {
                $allPatrols = $allPatrols->where('status', $status);
            }
            if ($type) {
                $allPatrols = $allPatrols->where('activity_type', $type);
            }

            $allPatrols = in_array($status, ['Planned', 'Ongoing'], true)
                ? $allPatrols->sortBy(fn ($patrol) => Carbon::parse($patrol->start_time)->timestamp)->values()
                : $allPatrols->sortByDesc(fn ($patrol) => Carbon::parse($patrol->start_time)->timestamp)->values();

            $perPage = 15;
            $page = max(1, LengthAwarePaginator::resolveCurrentPage());
            $patrols = new LengthAwarePaginator(
                $allPatrols->forPage($page, $perPage)->values(),
                $allPatrols->count(),
                $perPage,
                $page,
                ['path' => $request->url(), 'query' => $request->query()]
            );
            $error = null;
        } catch (\Throwable $e) {
            report($e);
            $patrols = null;
            $error = 'Patrol activities cannot be loaded right now.';
        }

        $planners = People::names($patrols ? $patrols->getCollection()->pluck('assigned_by_traffic_police_id') : []);

        return view('police.patrols.index', compact('patrols', 'error', 'status', 'type', 'planners'));
    }

    public function create(): View
    {
        // Accident hotspot data feeds patrol planning (DFD: D3 to 5.0). Use the AI prediction when it exists,
        // Patrols are planned a week ahead, so this uses the 7-day prediction;
        // otherwise the roads with the most verified accidents in the last 180 days.
        [$predicted] = Databases::attempt('cases', fn ($db) => $db->table('HOTSPOT_PREDICTION')
            ->where('window_days', HotspotController::WINDOW_DAYS)
            ->where('generated_at', $db->table('HOTSPOT_PREDICTION')->where('window_days', HotspotController::WINDOW_DAYS)->max('generated_at'))
            ->orderByDesc('risk_score')->limit(5)
            ->get(['zone_label as label', 'centre_latitude as lat', 'centre_longitude as lng', 'risk_level', 'risk_score']), collect());

        [$busiest, $busiestError] = $predicted->isNotEmpty() ? [collect(), null] : Databases::attempt('reports', fn ($db) => $db->table('ACCIDENT_REPORT as r')
            ->join('ACCIDENT_LOCATION as l', 'l.report_id', '=', 'r.report_id')
            ->where('r.status', 'Verified')
            ->where('r.date_submitted', '>=', now()->subDays(180))
            ->groupBy('l.location_description')
            ->orderByDesc(DB::raw('COUNT(*)'))
            ->limit(5)
            ->get([DB::raw('l.location_description as label'), DB::raw('AVG(r.latitude) as lat'), DB::raw('AVG(r.longitude) as lng'), DB::raw('COUNT(*) as accidents')]), collect());

        [$officers, $officersError] = Databases::attempt('users', fn ($db) => $db->table('USERS')
            ->whereIn('role_id', User::POLICE_ROLES)->where('account_status', 'Active')
            ->orderBy('full_name')->pluck('full_name', 'user_id'), collect());

        return view('police.patrols.create', [
            'types' => self::TYPES,
            'predicted' => $predicted,
            'busiest' => $busiest,
            'busiestError' => $busiestError,
            'officers' => $officers,
            'officersError' => $officersError,
        ]);
    }

    public function store(Request $request, HubApiService $hub): RedirectResponse
    {
        $data = $request->validate([
            'activity_type' => ['required', Rule::in(self::TYPES)],
            'road' => ['required', 'string', 'max:120'],
            'start_time' => ['required', 'date', 'after_or_equal:today'],
            'end_time' => ['required', 'date', 'after:start_time'],
            'latitude' => ['required', 'numeric', 'between:'.implode(',', PublicReports::BOUNDS['lat'])],
            'longitude' => ['required', 'numeric', 'between:'.implode(',', PublicReports::BOUNDS['lng'])],
            'description' => ['nullable', 'string', 'max:500'],
            'leader' => ['required', 'string'],
            'crew' => ['nullable', 'array'],
            'crew.*' => ['string'],
        ], [
            'road.required' => 'Enter the road or area for this activity.',
            'start_time.after_or_equal' => 'Plan from today onwards.',
            'end_time.after' => 'The end time must be after the start time.',
            'latitude.required' => 'Pin the location on the map, or pick one of the suggested roads.',
            'longitude.required' => 'Pin the location on the map, or pick one of the suggested roads.',
            'latitude.between' => 'That point is outside Melaka.',
            'longitude.between' => 'That point is outside Melaka.',
            'leader.required' => 'Choose who leads this activity.',
        ]);

        // The leader goes first, then the other officers. All are users in the User database (MySQL),
        // so check them there before writing to PostgreSQL.
        $crew = array_values(array_unique([$data['leader'], ...($data['crew'] ?? [])]));

        try {
            $valid = DB::connection('users')->table('USERS')
                ->whereIn('user_id', $crew)
                ->whereIn('role_id', User::POLICE_ROLES)
                ->where('account_status', 'Active')
                ->count();

            if ($valid !== count($crew)) {
                return back()->withInput()->withErrors([
                    'crew' => 'Every crew member must be an active traffic police officer.',
                ]);
            }

            // RoadSafe v2 — Keep the planner and leader separate. The first crew member leads the patrol.
            $result = $hub->enforcementAction($request, 'plan_enforcement_activity', [
                'activity_name' => $data['activity_type'].', '.$data['road'],
                'activity_type' => $data['activity_type'],
                'start_time' => Carbon::parse($data['start_time'])->toDateTimeString(),
                'end_time' => Carbon::parse($data['end_time'])->toDateTimeString(),
                'latitude' => round($data['latitude'], 7),
                'longitude' => round($data['longitude'], 7),
                'description_json' => json_encode($data['description'] ?? null, JSON_THROW_ON_ERROR),
                'planner_id' => $request->user()->user_id,
                'assigned_date' => now()->toDateTimeString(),
                'crew_json' => json_encode($crew, JSON_THROW_ON_ERROR),
            ]);

            $activityId = $result['returned'] ?? null;

            if (! ($result['ok'] ?? false) || ! is_string($activityId) || $activityId === '') {
                throw new \RuntimeException('The hub did not return a planned activity ID.');
            }
        } catch (\Throwable $e) {
            report($e);

            return back()->withInput()->with(
                'error',
                'Planning could not be confirmed. Check the Enforcement list before submitting again.'
            );
        }

        return redirect()->route('police.patrols.show', $activityId)
            ->with('success', "{$activityId} planned. The crew can see it on their dashboard.");
    }

    public function show(string $activityId, HubApiService $hub): View
    {
        // Read activity details and related enforcement records through FastAPI.
        $activityResponse = $hub->query('pg', 'enforcement_activity_detail', [
            'activity_id' => $activityId,
        ]);
        $activityRow = $activityResponse['rows'][0] ?? null;
        abort_if(! $activityRow, 404, "Activity {$activityId} does not exist.");
        $activity = (object) $activityRow;

        $crewResponse = $hub->query('pg', 'enforcement_crew_by_activity', [
            'activity_id' => $activityId,
        ]);
        $crew = collect($crewResponse['rows'] ?? [])
            ->map(fn ($row) => (object) $row);

        $violationResponse = $hub->query('pg', 'traffic_violations_by_activity', [
            'activity_id' => $activityId,
        ]);
        $violations = collect($violationResponse['rows'] ?? [])
            ->map(fn ($row) => (object) $row);
        Offenders::attach($violations);

        $typeResponse = $hub->query('pg', 'violation_type_list');
        $types = collect($typeResponse['rows'] ?? [])
            ->pluck('violation_name', 'violation_type_id');

        $names = People::names($crew->pluck('traffic_police_id')->push($activity->assigned_by_traffic_police_id));
        [$available] = Databases::attempt('users', fn ($u) => $u->table('USERS')
            ->whereIn('role_id', User::POLICE_ROLES)->where('account_status', 'Active')
            ->whereNotIn('user_id', $crew->pluck('traffic_police_id'))
            ->orderBy('full_name')->pluck('full_name', 'user_id'), collect());

        return view('police.patrols.show', [
            'activity' => $activity,
            'crew' => $crew,
            'violations' => $violations,
            'types' => $types,
            'names' => $names,
            'available' => $available,
            'next' => self::NEXT[$activity->status] ?? [],
            'outcomeTypes' => ViolationController::OUTCOME_TYPES,
            'vehicleTypes' => Databases::attempt('cases', fn ($c) => $c->table('VEHICLE_TYPE_LOOKUP')->orderBy('vehicle_type_id')->pluck('vehicle_type_name', 'vehicle_type_id'), collect())[0],
        ]);
    }

    public function updateStatus(Request $request, string $activityId, HubApiService $hub): RedirectResponse
    {
        // Read the current activity through FastAPI before validating the transition.
        $activityResponse = $hub->query('pg', 'enforcement_activity_detail', [
            'activity_id' => $activityId,
        ]);
        $activityRow = $activityResponse['rows'][0] ?? null;
        abort_if(! $activityRow, 404);

        $activity = (object) $activityRow;

        $data = $request->validate(
            ['status' => ['required', Rule::in(self::NEXT[$activity->status] ?? [])]],
            ['status.in' => "A {$activity->status} activity cannot change to that status."]
        );

        // Preserve the scheduled times unless the activity is started/finished early.
        $startTime = Carbon::parse($activity->start_time);
        $endTime = Carbon::parse($activity->end_time);
        $now = now();

        if ($data['status'] === 'Ongoing' && $now->lt($startTime)) {
            $startTime = $now->copy();

            if ($now->gte($endTime)) {
                $endTime = $now->copy()->addHours(3);
            }
        }

        if ($data['status'] === 'Completed' && $now->lt($endTime)) {
            $endTime = $now->copy();
        }

        try {
            // RoadSafe v2 — Send the previous status and adjusted times so the Hub can reject stale updates.
            $result = $hub->enforcementAction($request, 'update_enforcement_activity_status', [
                'status' => $data['status'],
                'start_time' => $startTime->toDateTimeString(),
                'end_time' => $endTime->toDateTimeString(),
                'activity_id' => $activityId,
                'current_status' => $activity->status,
            ]);

            if (! ($result['ok'] ?? false) || (int) ($result['affected'] ?? 0) !== 1) {
                return back()->with('error', 'The activity status was not updated. It may have changed already; refresh and try again.');
            }
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'The activity status cannot be updated right now. Please try again.');
        }

        return back()->with('success', match ($data['status']) {
            'Ongoing' => "{$activityId} started. Record violations as they happen.",
            'Completed' => "{$activityId} completed.",
            default => "{$activityId} cancelled.",
        });
    }

    public function addCrew(Request $request, string $activityId, HubApiService $hub): RedirectResponse
{
    $data = $request->validateWithBag('crew', [
        'traffic_police_id' => ['required', 'string'],
        'role' => ['required', Rule::in(self::CREW_ROLES)],
    ]);

    try {
        $officer = DB::connection('users')->table('USERS')
            ->where('user_id', $data['traffic_police_id'])
            ->whereIn('role_id', User::POLICE_ROLES)
            ->where('account_status', 'Active')
            ->first(['full_name']);

        if (! $officer) {
            return back()->withErrors([
                'traffic_police_id' => 'Choose an active traffic police officer.',
            ], 'crew');
        }

        // RoadSafe v2 — officer_id is the new member. The signed-in officer performs the action.
        $result = $hub->enforcementAction($request, 'add_enforcement_crew', [
            'officer_id' => $data['traffic_police_id'],
            'role' => $data['role'],
            'activity_id' => $activityId,
            'assigned_date' => now()->toDateTimeString(),
        ]);

        if (! ($result['ok'] ?? false)) {
            throw new \RuntimeException('The hub did not confirm the crew update.');
        }

        if (empty($result['returned'])) {
            return back()->withErrors([
                'traffic_police_id' => 'The officer is already in the crew or the activity no longer exists.',
            ], 'crew');
        }
    } catch (\Throwable $e) {
        report($e);

        return back()->with('error', 'Adding the officer could not be confirmed. Reload the crew list before retrying.');
    }

    return back()->with('success', "{$officer->full_name} joined the crew as {$data['role']}.");
}

    public function removeCrew(Request $request, string $activityId, string $officerId, HubApiService $hub): RedirectResponse {
    try {
        // RoadSafe v2 — The request identifies who removed the member named by the route.
        $result = $hub->enforcementAction($request, 'remove_enforcement_crew', [
            'activity_id' => $activityId,
            'officer_id' => $officerId,
        ]);

        $outcome = $result['returned'] ?? null;

        if (! ($result['ok'] ?? false)
            || ! in_array($outcome, ['removed', 'last_officer', 'not_found'], true)) {
            throw new \RuntimeException('The hub did not confirm the crew removal.');
        }
    } catch (\Throwable $e) {
        report($e);

        return back()->with(
            'error',
            'Removal could not be confirmed. Reload the crew list before retrying.'
        );
    }

    return match ($outcome) {
        'removed' => back()->with('success', 'Officer removed from the crew.'),
        'last_officer' => back()->with('error', 'An activity needs at least one officer. Add someone else first.'),
        'not_found' => back()->with('error', 'That officer is no longer on this crew.'),
    };
}
}
