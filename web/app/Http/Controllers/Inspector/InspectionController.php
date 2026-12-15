<?php

namespace App\Http\Controllers\Inspector;

use Throwable;
use App\Services\HubApiService;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Police\CaseController;
use App\Http\Controllers\ReportController as PublicReports;
use App\Models\User;
use App\Support\Audit;
use App\Support\Databases;
use App\Support\NextId;
use App\Support\People;
use App\Support\Referrals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Road inspections, hazards and corrective actions (DFD 4.0 Road Inspection).
 * Stored in the Inspection database: PostgreSQL on Windows, so table names are lowercase in code.
 */
class InspectionController extends Controller
{
    public const HAZARD_TYPES = ['Pothole', 'Faded road markings', 'Damaged guardrail', 'Poor street lighting',
        'Water ponding', 'Overgrown vegetation', 'Missing signage', 'Other'];
    public const SEVERITIES = ['Low', 'Medium', 'High', 'Critical'];
    public const AGENCIES = ['JKR Melaka', 'Majlis Bandaraya Melaka Bersejarah', 'Majlis Perbandaran Hang Tuah Jaya',
        'Majlis Perbandaran Alor Gajah', 'Majlis Perbandaran Jasin', 'PLUS Malaysia'];
    public const ACTION_STATUSES = ['Pending', 'In Progress', 'Completed'];

    /** Which status an inspection can move to from each status. A request is accepted with accept(), not here. */
    public const NEXT = [
        'Requested' => ['Cancelled'],
        'Scheduled' => ['In Progress', 'Cancelled'],
        'In Progress' => ['Completed', 'Cancelled'],
        'Completed' => [],
        'Cancelled' => [],
    ];

public function index(Request $request): View
{
    $status = $request->query('view') === 'requests'
        ? 'Requested'
        : $request->query('status');

    $status = in_array($status, array_keys(self::NEXT + ['Completed' => [], 'Cancelled' => []]), true)
        ? $status
        : null;

    $view = $status === 'Requested' ? 'requests' : 'list';
    $me = $request->user()->user_id;

    $error = null;
    $requestCount = 0;

    try {
        $hub = app(HubApiService::class);

        $response = $hub->query('pg2', 'inspector_inspections_index', [
        'status' => $status ?: 'ALL',
        'inspector_id' => $me,
    ]);

        $countResponse = $hub->query('pg2', 'inspector_inspection_request_count');

       $rows = collect($response['rows'] ?? [])
    ->map(fn ($row) => (object) $row);

        $requestCount = (int) ($countResponse['rows'][0]['total'] ?? 0);

        $perPage = 15;
        $currentPage = LengthAwarePaginator::resolveCurrentPage();
        $total = $rows->count();

        $items = new LengthAwarePaginator(
            $rows->forPage($currentPage, $perPage)->values(),
            $total,
            $perPage,
            $currentPage,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

    } catch (Throwable $e) {
        report($e);
        $error = 'Inspection records could not be loaded right now.';
        $items = null;
    }

    $rows = $items ? collect($items->items()) : collect();

    Referrals::attach($rows);

    $caseIds = $rows->pluck('case_id')->filter()->unique();

    [$cases] = $caseIds->isEmpty()
        ? [collect()]
        : Databases::attempt('cases', fn ($db) => $db->table('ACCIDENT_CASE')
            ->whereIn('case_id', $caseIds)
            ->pluck('case_name', 'case_id'), collect());

    $inspectors = People::names(
        $rows->pluck('inspector_id')->merge($rows->pluck('requested_by'))->filter()
    );

    return view('inspector.inspections.index', compact(
        'items',
        'error',
        'status',
        'view',
        'cases',
        'inspectors',
        'requestCount'
    ));
}

    public function create(Request $request): View
    {
        // Open accident cases with no inspection yet (Case DB, MySQL, minus what the Inspection DB already covers).
        [$covered] = Databases::attempt('inspections', fn ($db) => $db->table('inspection_schedule')
            ->whereNotNull('case_id')->where('status', '<>', 'Cancelled')->pluck('case_id'), collect());
        [$openCases, $casesError] = Databases::attempt('cases', fn ($db) => $db->table('ACCIDENT_CASE')
            ->where('case_status_id', '<>', CaseController::CLOSED)
            ->orderByDesc('created_date')
            ->get(['case_id', 'case_name', 'location_id', 'created_date']), collect());

        // Location names for those cases come from the Report DB (SQL Server).
        [$locations] = $openCases->isEmpty() ? [collect()] : Databases::attempt('reports', fn ($db) => $db->table('ACCIDENT_LOCATION')
            ->whereIn('location_id', $openCases->pluck('location_id'))->pluck('location_description', 'location_id'), collect());

        [$inspectors, $inspectorsError] = Databases::attempt('users', fn ($db) => $db->table('USERS')
            ->where('role_id', User::ROLE_INSPECTOR)->where('account_status', 'Active')->orderBy('full_name')->pluck('full_name', 'user_id'), collect());

        $uncovered = $openCases->reject(fn ($c) => $covered->contains($c->case_id))->values();

        return view('inspector.inspections.create', [
            'uncovered' => $uncovered,
            'allOpen' => $openCases,
            'locations' => $locations,
            'casesError' => $casesError,
            'inspectors' => $inspectors,
            'inspectorsError' => $inspectorsError,
            'selectedCase' => $request->query('case'),
        ]);
    }

   public function store(Request $request, HubApiService $hub): RedirectResponse
{
    $data = $request->validate([
        'inspection_date' => ['required', 'date', 'after_or_equal:today'],
        'location_area' => ['required', 'string', 'max:200'],
        'case_id' => ['nullable', 'string'],
        'inspector_id' => ['required', 'string'],
    ], [
        'inspection_date.after_or_equal' => 'Schedule from today onwards.',
        'location_area.required' => 'Enter the road or area to inspect.',
    ]);

    $caseId = $data['case_id'] ?? null;

    try {
        if ($caseId && ! DB::connection('cases')->table('ACCIDENT_CASE')
            ->where('case_id', $caseId)->exists()) {
            return back()->withInput()->withErrors([
                'case_id' => 'That case does not exist.',
            ]);
        }

        $isInspector = DB::connection('users')->table('USERS')
            ->where('user_id', $data['inspector_id'])
            ->where('role_id', User::ROLE_INSPECTOR)
            ->where('account_status', 'Active')
            ->exists();

        if (! $isInspector) {
            return back()->withInput()->withErrors([
                'inspector_id' => 'Choose an active road inspector.',
            ]);
        }

        $result = $hub->postAction('pg2', 'schedule_road_inspection', [
            'inspection_date' => Carbon::parse($data['inspection_date'])->toDateTimeString(),
            'location_area' => $data['location_area'],
            'case_id_json' => json_encode($caseId ?: null, JSON_THROW_ON_ERROR),
            'inspector_id' => $data['inspector_id'],
        ]);

        $id = $result['returned'] ?? null;

        if (! ($result['ok'] ?? false) || ! is_string($id) || $id === '') {
            throw new \RuntimeException('The hub did not return the inspection ID.');
        }
    } catch (\Throwable $e) {
        report($e);

        return back()->withInput()->with(
            'error',
            'Scheduling could not be confirmed. Check the Inspections list before submitting again.'
        );
    }

    return redirect()->route('inspector.inspections.show', $id)
        ->with('success', "{$id} scheduled.");
}

    public function show(string $scheduleId, HubApiService $hub): View
{
    $params = ['schedule_id' => $scheduleId];

    try {
        $response = $hub->query('pg2', 'inspector_inspection_detail', $params);

        if (! ($response['ok'] ?? false) || ! is_array($response['rows'] ?? null)) {
            throw new \RuntimeException('The hub did not return inspection details.');
        }
    } catch (\Throwable $e) {
        report($e);

        abort(503, 'Inspection details are temporarily unavailable.');
    }

    $row = $response['rows'][0] ?? null;
    abort_if(! $row, 404, "Inspection {$scheduleId} does not exist.");

    $inspection = (object) $row;
    Referrals::attach([$inspection]);

    $unavailable = [];

    $loadRelated = function (string $query, string $label) use ($hub, $params, &$unavailable) {
        try {
            $result = $hub->query('pg2', $query, $params);

            if (! ($result['ok'] ?? false) || ! is_array($result['rows'] ?? null)) {
                throw new \RuntimeException("The hub did not return {$label}.");
            }

            return collect($result['rows'])->map(fn ($row) => (object) $row);
        } catch (\Throwable $e) {
            report($e);
            $unavailable[] = $label;

            return collect();
        }
    };

    $hazards = $loadRelated('inspector_hazards_by_schedule', 'hazards');
    $actions = $loadRelated('inspector_actions_by_schedule', 'maintenance requests')
        ->groupBy('hazard_id');

    $caseId = $inspection->case_id ?? null;

    [$case, $caseError] = $caseId
        ? Databases::attempt('cases', fn ($db) => $db->table('ACCIDENT_CASE as c')
            ->join('CASE_STATUS_LOOKUP as s', 's.case_status_id', '=', 'c.case_status_id')
            ->where('c.case_id', $caseId)
            ->first(['c.case_id', 'c.case_name', 'c.location_id', 's.case_status_name']))
        : [null, null];

    [$spot] = $case
        ? Databases::attempt('reports', fn ($db) => $db->table('ACCIDENT_LOCATION as l')
            ->join('ACCIDENT_REPORT as r', 'r.report_id', '=', 'l.report_id')
            ->where('l.location_id', $case->location_id)
            ->first(['l.location_description', 'r.latitude', 'r.longitude', 'r.report_type']))
        : [null];

    if ($unavailable) {
        session()->now(
            'error',
            'Could not load '.implode(' and ', $unavailable).'. Reload before adding more records.'
        );
    }

    return view('inspector.inspections.show', [
        'inspection' => $inspection,
        'hazards' => $hazards,
        'actions' => $actions,
        'case' => $case,
        'caseError' => $caseError,
        'spot' => $spot,
        'names' => People::names(
            $actions->flatten(1)->pluck('user_id')
                ->push($inspection->inspector_id ?? null)
                ->push($inspection->requested_by ?? null)
                ->filter()
        ),
        'next' => self::NEXT[$inspection->status] ?? [],
    ]);
}

    /** An inspector takes a traffic police referral and books a date for it. */
    public function accept(
    Request $request,
    string $scheduleId,
    HubApiService $hub
): RedirectResponse {
    $data = $request->validateWithBag('accept', [
        'inspection_date' => ['required', 'date', 'after_or_equal:today'],
    ], [
        'inspection_date.after_or_equal' => 'Choose today or a later date.',
    ]);

    try {
        $inspectionDate = Carbon::parse($data['inspection_date']);

        $result = $hub->postAction('pg2', 'accept_inspection_request', [
            'status' => 'Scheduled',
            'inspector_id' => $request->user()->user_id,
            'inspection_date' => $inspectionDate->toDateTimeString(),
            'schedule_id' => $scheduleId,
            'current_status' => 'Requested',
        ]);

        $affected = $result['affected'] ?? null;

        if (! ($result['ok'] ?? false) || ! in_array($affected, [0, 1], true)) {
            throw new \RuntimeException('The hub did not confirm the inspection assignment.');
        }
    } catch (\Throwable $e) {
        report($e);

        return back()->withInput()->with(
            'error',
            'Acceptance could not be confirmed. Reload the inspection and check its status and assigned inspector before retrying.'
        );
    }

    if ($affected === 0) {
        return back()->withInput()->with(
            'error',
            "{$scheduleId} is no longer available to accept. Refresh the Requests list."
        );
    }

    $scheduledFor = $inspectionDate->format('j M Y, g:i a');

    Audit::log(
        'Accept inspection request',
        'Road Inspection',
        $scheduleId,
        "Scheduled for {$scheduledFor}"
    );

    return redirect()->route('inspector.inspections.show', $scheduleId)
        ->with('success', "{$scheduleId} is yours, scheduled for {$scheduledFor}.");
}

   public function updateStatus(
    Request $request,
    string $scheduleId,
    HubApiService $hub
): RedirectResponse {
    try {
        $response = $hub->query('pg2', 'inspector_inspection_status_detail', [
            'schedule_id' => $scheduleId,
        ]);

        if (! ($response['ok'] ?? false) || ! is_array($response['rows'] ?? null)) {
            throw new \RuntimeException('The hub did not return the inspection status.');
        }
    } catch (\Throwable $e) {
        report($e);

        return back()->with('error', 'The inspection status could not be loaded. Please try again.');
    }

    $row = $response['rows'][0] ?? null;
    abort_if(! $row, 404, 'Inspection not found.');

    $inspection = (object) $row;
    $inspectorId = $request->user()->user_id;

    $data = $request->validate([
        'status' => ['required', Rule::in(self::NEXT[$inspection->status] ?? [])],
    ], [
        'status.in' => "A {$inspection->status} inspection cannot change to that status.",
    ]);

    $status = $data['status'];

    if ($inspection->status === 'Scheduled'
        && $status === 'In Progress'
        && $inspection->inspector_id !== $inspectorId) {
        return back()->with('error', "{$scheduleId} is assigned to another inspector.");
    }

    try {
        $result = $hub->postAction('pg2', 'update_inspection_status', [
            'status' => $status,
            'schedule_id' => $scheduleId,
            'current_status' => $inspection->status,
        ]);

        if (! ($result['ok'] ?? false) || ! isset($result['affected'])) {
            throw new \RuntimeException('The hub did not confirm the inspection status update.');
        }
    } catch (\Throwable $e) {
        report($e);

        return back()->with(
            'error',
            'The status update could not be confirmed. Reload the inspection and check its status before retrying.'
        );
    }

    if ((int) $result['affected'] !== 1) {
        return back()->with(
            'error',
            'The inspection status may have changed. Refresh the page and check its current status.'
        );
    }

    Audit::log('Inspection '.strtolower($status), 'Road Inspection', $scheduleId);

    if ($status === 'Completed' && ! empty($inspection->case_id)) {
        try {
            $logged = $this->reportToCase($inspection, $inspectorId);
        } catch (\Throwable $e) {
            report($e);
            $logged = false;
        }

        if (! $logged) {
            return back()->with(
                'error',
                "{$scheduleId} is completed, but adding the findings to case {$inspection->case_id} could not be confirmed. Tell the investigating officer."
            );
        }

        return back()->with(
            'success',
            "{$scheduleId} completed. The findings were added to case {$inspection->case_id}'s investigation log."
        );
    }

    return back()->with('success', match ($status) {
        'In Progress' => "{$scheduleId} started. Record each hazard you find.",
        'Completed' => "{$scheduleId} completed.",
        default => "{$scheduleId} cancelled.",
    });
}

    /**
     * Writes the inspection result into the accident case's investigation log (Case DB, MySQL),
     * so the investigating officers see it next to their own findings.
     */
private function reportToCase(object $inspection, string $inspectorId): bool
{
    try {
        $hub = app(HubApiService::class);

        $response = $hub->query('pg2', 'inspector_hazards_for_case_log', [
            'schedule_id' => $inspection->schedule_id,
        ]);

        if (! ($response['ok'] ?? false) || ! is_array($response['rows'] ?? null)) {
            throw new \RuntimeException('The hub did not return the inspection hazards.');
        }

        $hazards = collect($response['rows']);

        $summary = $hazards->isEmpty()
            ? 'no road hazards were found'
            : $hazards->count().' '.str('hazard')->plural($hazards->count()).' found: '
                .$hazards->map(fn ($hazard) =>
                    "{$hazard['hazard_type']} ({$hazard['severity_level']})"
                    .(! empty($hazard['description']) ? ", {$hazard['description']}" : '')
                )->implode('; ');

        $findings = str(
            "Road inspection {$inspection->schedule_id} completed at {$inspection->location_area}: {$summary}."
        )->limit(995)->toString();

        $cases = DB::connection('cases');

        $cases->transaction(function () use ($cases, $inspection, $inspectorId, $findings) {
            $now = now();

            $cases->table('INVESTIGATION_LOG')->insert([
                'log_id' => NextId::for($cases, 'INVESTIGATION_LOG', 'log_id', 'LOG'),
                'findings' => $findings,
                'log_date' => $now,
                'case_id' => $inspection->case_id,
                'officer_id' => $inspectorId,
            ]);

            $cases->table('ACCIDENT_CASE')
                ->where('case_id', $inspection->case_id)
                ->update(['updated_date' => $now]);
        });

        return true;
    } catch (\Throwable $e) {
        report($e);

        return false;
    }
}

public function addHazard(Request $request, string $scheduleId, HubApiService $hub): RedirectResponse
{
    $data = $request->validateWithBag('hazard', [
        'hazard_type' => ['required', Rule::in(self::HAZARD_TYPES)],
        'severity_level' => ['required', Rule::in(self::SEVERITIES)],
        'description' => ['required', 'string', 'min:3', 'max:500'],
        'latitude' => ['required', 'numeric', 'between:'.implode(',', PublicReports::BOUNDS['lat'])],
        'longitude' => ['required', 'numeric', 'between:'.implode(',', PublicReports::BOUNDS['lng'])],
        'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
    ], [
        'latitude.required' => 'Tap the map where the hazard is.',
        'longitude.required' => 'Tap the map where the hazard is.',
        'description.required' => 'Describe the hazard and where it is.',
        'latitude.between' => 'That point is outside Melaka.',
        'longitude.between' => 'That point is outside Melaka.',
        'photo.max' => 'The photo must be 10 MB or smaller.',
    ]);

    try {
        $path = null;

        if ($request->hasFile('photo')) {
            $path = $request->file('photo')->store("inspections/{$scheduleId}", 'local');

            if (! $path) {
                throw new \RuntimeException('The hazard photo could not be stored.');
            }
        }

        $result = $hub->postAction('pg2', 'record_inspection_hazard', [
            'schedule_id' => $scheduleId,
            'hazard_type' => $data['hazard_type'],
            'severity_level' => $data['severity_level'],
            'latitude' => round($data['latitude'], 7),
            'longitude' => round($data['longitude'], 7),
            'description' => $data['description'],
            'image_path_json' => json_encode($path, JSON_THROW_ON_ERROR),
            'reported_at' => now()->toDateTimeString(),
        ]);

        if (! ($result['ok'] ?? false)) {
            throw new \RuntimeException('The hub did not confirm the hazard write.');
        }

        $hazardId = $result['returned'] ?? null;

        if (! is_string($hazardId) || $hazardId === '') {
            if ($path) {
                Storage::disk('local')->delete($path);
            }

            return back()->withInput()->with(
                'error',
                'No hazard was recorded. The inspection must exist and be In Progress or Completed.'
            );
        }
    } catch (\Throwable $e) {
        report($e);

        return back()->withInput()->with(
            'error',
            'Saving the hazard could not be confirmed. Check Hazards found before retrying.'
        );
    }

    return back()->with(
        'success',
        "{$hazardId} recorded: {$data['hazard_type']}, {$data['severity_level']}."
            .($data['severity_level'] === 'Low' ? '' : ' Send a maintenance request for it below.')
    );
}

    public function hazardPhoto(string $hazardId, HubApiService $hub): StreamedResponse
{
    try {
        $result = $hub->query('pg2', 'inspector_hazard_photo', [
            'hazard_id' => $hazardId,
        ]);

        if (! ($result['ok'] ?? false)) {
            throw new \RuntimeException('The hub could not load the hazard photo path.');
        }
    } catch (\Throwable $e) {
        report($e);

        abort(503, 'Hazard photo details are temporarily unavailable.');
    }

    $path = $result['rows'][0]['image_url'] ?? null;
    abort_unless(is_string($path) && str_starts_with($path, 'inspections/'), 404,
        'This hazard has no photo on this server.');

    try {
        $disk = Storage::disk('local');

        if ($disk->exists($path)) {
            return $disk->response($path);
        }
    } catch (\Throwable $e) {
        report($e);

        abort(503, 'The hazard photo could not be read.');
    }

    abort(404, 'This photo is not on this server.');
}

    public function addAction(Request $request, string $hazardId, HubApiService $hub): RedirectResponse {
    $data = $request->validateWithBag('action-'.$hazardId, [
        'action_details' => ['required', 'string', 'min:5', 'max:500'],
        'assigned_agency' => ['required', Rule::in(self::AGENCIES)],
        'assigned_to' => ['required', 'string', 'min:3', 'max:150'],
    ], [
        'action_details.required' => 'Describe the repair needed.',
        'assigned_to.required' => 'Say which team or contractor will do the work.',
    ]);

    try {
        $result = $hub->postAction('pg2', 'create_maintenance_request', [
            'action_details' => $data['action_details'],
            'assigned_agency' => $data['assigned_agency'],
            'assigned_to' => $data['assigned_to'],
            'user_id' => $request->user()->user_id,
            'hazard_id' => $hazardId,
        ]);

        if (! ($result['ok'] ?? false) || ! array_key_exists('returned', $result)) {
            throw new \RuntimeException('The hub did not confirm the maintenance request.');
        }

        $actionId = $result['returned'];

        if ($actionId === null) {
            return back()->withInput()->with(
                'error',
                'No maintenance request was created because the hazard could not be found.'
            );
        }
    } catch (\Throwable $e) {
        report($e);

        return back()->withInput()->with(
            'error',
            'The request could not be confirmed. Check the hazard’s maintenance requests before submitting again.'
        );
    }

    Audit::log(
        'Send maintenance request',
        'Road Inspection',
        $actionId,
        "{$data['assigned_agency']}, {$data['assigned_to']}"
    );

    return back()->with(
        'success',
        "Maintenance request {$actionId} sent to {$data['assigned_to']} ({$data['assigned_agency']})."
    );
}

   public function actions(Request $request, HubApiService $hub): View
{
    $status = in_array($request->query('status'), [...self::ACTION_STATUSES, 'open', 'all'], true)
        ? $request->query('status')
        : 'open';
    $agency = in_array($request->query('agency'), self::AGENCIES, true)
        ? $request->query('agency')
        : null;

    $actions = null;
    $error = null;
    $perPage = 15;
    $page = LengthAwarePaginator::resolveCurrentPage();

    try {
        $response = $hub->query('pg2', 'inspector_maintenance_page', [
            'status' => $status,
            'agency' => $agency ?? 'all',
            'offset' => ($page - 1) * $perPage,
        ]);

        $result = $response['rows'][0] ?? null;

        if (! ($response['ok'] ?? false) || ! is_array($result['items'] ?? null)) {
            throw new \RuntimeException('The hub did not return the maintenance page.');
        }

        $items = collect($result['items'])->map(fn ($row) => (object) $row);

        $actions = new LengthAwarePaginator(
            $items,
            (int) $result['total'],
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );
    } catch (\Throwable $e) {
        report($e);
        $error = 'Maintenance requests cannot be loaded right now.';
    }

    $names = People::names($actions ? collect($actions->items())->pluck('user_id') : []);

    return view('inspector.actions', compact('actions', 'error', 'status', 'agency', 'names'));
}

    public function updateAction(
    Request $request,
    string $actionId,
    HubApiService $hub
): RedirectResponse {
    $data = $request->validate([
        'action_status' => ['required', Rule::in(self::ACTION_STATUSES)],
    ]);

    $status = $data['action_status'];

    try {
        $result = $hub->postAction('pg2', 'update_maintenance_status', [
            'action_id' => $actionId,
            'action_status' => $status,
            'changed_at' => now()->toDateTimeString(),
        ]);

        if (! ($result['ok'] ?? false) || ! array_key_exists('returned', $result)) {
            throw new \RuntimeException('The hub did not confirm the maintenance status update.');
        }
    } catch (\Throwable $e) {
        report($e);

        return back()->with(
            'error',
            'The status update could not be confirmed. Reload the request and check its status before retrying.'
        );
    }

    abort_if($result['returned'] === null, 404, 'Maintenance request not found.');

    Audit::log('Maintenance '.strtolower($status), 'Road Inspection', $actionId);

    return back()->with('success', "{$actionId} is now {$status}.");
    }
}
