<?php

namespace App\Http\Controllers\Police;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit;
use App\Support\CaseProgress;
use App\Support\Databases;
use App\Support\Identity;
use App\Support\NextId;
use App\Support\People;
use App\Support\Referrals;
use App\Services\HubApiService;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Accident case management for traffic police (DFD 3.0).
 * The case itself lives in the Case database (MySQL); the page also reads the
 * original report (SQL Server), officer names (User DB), inspections and violations (PostgreSQL).
 */
class CaseController extends Controller
{
    public const OPEN = CaseProgress::OPEN;
    public const INVESTIGATING = CaseProgress::INVESTIGATING;
    public const PENDING_EVIDENCE = 'CST0003';
    public const CLOSED = 'CST0004';
    public const LEAD_STATUSES = [self::INVESTIGATING, self::PENDING_EVIDENCE];

    public const ROLES_IN_CASE = ['Lead Investigator', 'Assisting Officer'];
    public const DAMAGE = ['None', 'Minor', 'Moderate', 'Severe', 'Written off'];
    public const STATEMENT_TYPES = ['Driver statement', 'Rider statement', 'Passenger statement', 'Victim statement', 'Witness statement'];
    public const FILE_RULE = ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:20480'];
    /** Evidence types that are video recordings; only the public reporter uploads video. */
    public const VIDEO_TYPES = ['CCTV footage', 'Dashcam footage', 'Video'];

  public function index(Request $request): View
{
    $user = $request->user();
    $status = $request->query('status', 'active');
    $search = trim((string) $request->query('q', ''));

    [$data, $error] = Databases::attempt('cases', function ($db) use ($user, $status, $search) {
        $query = $db->table('vw_accident_case_summary as c')
        ->leftJoin('vw_cases_pending_evidence as pe', 'pe.case_id', '=', 'c.case_id')
        ->select([
            'c.*',
            'pe.investigation_evidence_count',
            'pe.latest_evidence_upload',
        ]);

        $assignedCases = $db->table('CASE_ASSIGNMENT')
            ->where('officer_id', $user->user_id)
            ->whereIn('assignment_status', ['Active', 'Completed'])
            ->select('case_id');

        $query->whereIn('c.case_id', $assignedCases);

        if ($status === 'active') {
            $query->where('c.case_status_id', '<>', self::CLOSED);
        } elseif ($status !== 'all') {
            $query->where('c.case_status_id', $status);
        }

        if ($search !== '') {
            $query->where(fn ($q) => $q
                ->where('c.case_id', 'like', "%{$search}%")
                ->orWhere('c.case_name', 'like', "%{$search}%"));
        }

        $cases = $query->orderByDesc('c.updated_date')
            ->paginate(15)
            ->withQueryString();

        $leads = $db->table('CASE_ASSIGNMENT')
            ->whereIn('case_id', $cases->pluck('case_id'))
            ->whereIn('assignment_status', ['Active', 'Completed'])
            ->where('role_in_case', 'Lead Investigator')
            ->orderByDesc('assigned_date')
            ->get(['case_id', 'officer_id'])
            ->unique('case_id')
            ->pluck('officer_id', 'case_id');

        return [
            'cases' => $cases,
            'leads' => $leads,
            'statuses' => $db->table('CASE_STATUS_LOOKUP')
                ->orderBy('case_status_id')
                ->pluck('case_status_name', 'case_status_id'),
        ];
    });

    $locationIds = $data ? $data['cases']->pluck('location_id') : collect();

    [$locations] = $locationIds->isEmpty()
        ? [collect()]
        : Databases::attempt('reports', fn ($db) => $db->table('ACCIDENT_LOCATION')
            ->whereIn('location_id', $locationIds)
            ->pluck('location_description', 'location_id'), collect());

    $officers = People::names($data ? $data['leads']->values() : []);

    return view('police.cases.index', compact(
        'data', 'error', 'status', 'search', 'locations', 'officers'
    ));
}

    public function show(string $caseId, HubApiService $hub): View
{
    $db = DB::connection('cases');

    $case = $db->table('vw_accident_case_summary')
        ->where('case_id', $caseId)
        ->first();

    abort_if(! $case, 404, "Case {$caseId} does not exist.");
    $this->requireOfficerOnCase($db, $caseId);

    [$timeline, $timelineError] = Databases::attempt(
    'cases',
    fn ($db) => $db->table('vw_case_timeline')
        ->where('case_id', $caseId)
        ->orderByDesc('event_at')
        ->orderBy('event_type')
        ->orderByDesc('event_id')
        ->limit(20)
        ->get(),
    collect()
    );

    $assignments = $db->table('CASE_ASSIGNMENT')
        ->where('case_id', $caseId)->orderBy('assigned_date')->get();

    $logs = $db->table('INVESTIGATION_LOG')
        ->where('case_id', $caseId)->orderByDesc('log_date')->get();

    $evidence = $db->table('vw_case_evidence_details')
        ->where('case_id', $caseId)->orderBy('upload_date')->get();

    $vehicles = $db->table('vw_case_vehicle_details')
        ->where('case_id', $caseId)->orderBy('vehicle_plate_number_id')->get();

    $people = $db->table('vw_case_involved_person_details')
        ->where('case_id', $caseId)->orderBy('identity_id')->get();

    $statements = $db->table('vw_case_statement_details')
        ->where('case_id', $caseId)->orderBy('recorded_date')->get();

    $lookups = [
        'statuses' => $db->table('CASE_STATUS_LOOKUP')
            ->orderBy('case_status_id')->pluck('case_status_name', 'case_status_id'),
        'evidenceTypes' => $db->table('CASE_EVIDENCE_TYPE_LOOKUP')
            ->whereNotIn('type_name', self::VIDEO_TYPES)
            ->orderBy('evidence_type_id')->pluck('type_name', 'evidence_type_id'),
        'vehicleTypes' => $db->table('VEHICLE_TYPE_LOOKUP')
            ->orderBy('vehicle_type_id')->pluck('vehicle_type_name', 'vehicle_type_id'),
        'legalStatuses' => $db->table('LEGAL_STATUS_LOOKUP')
            ->orderBy('legal_status_id')->pluck('legal_status_name', 'legal_status_id'),
        'injuryStatuses' => $db->table('INJURY_STATUS_LOOKUP')
            ->orderBy('injury_status_id')->pluck('injury_status_name', 'injury_status_id'),
        'personRoles' => $db->table('PERSON_ROLE_LOOKUP')
            ->orderBy('person_role_id')->pluck('role_name', 'person_role_id'),
    ];

    try {
        $originResponse = $hub->query('mssql', 'case_origin_report', [
            'location_id' => $case->location_id,
        ]);

        $originRow = $originResponse['rows'][0] ?? null;
        $origin = $originRow ? (object) $originRow : null;
        $originError = null;
    } catch (\Throwable $e) {
        report($e);
        $origin = null;
        $originError = 'Accident reports cannot be loaded right now.';
    }

    try {
        $inspectionResponse = $hub->query('pg2', 'case_inspections', [
            'case_id' => $caseId,
        ]);

        $inspections = collect($inspectionResponse['rows'] ?? [])
            ->map(fn ($row) => (object) $row);
        $inspectionsError = null;
    } catch (\Throwable $e) {
        report($e);
        $inspections = collect();
        $inspectionsError = 'Road inspections cannot be loaded right now.';
    }

    try {
        $violationResponse = $hub->query('pg', 'traffic_violations_by_case', [
            'case_id' => $caseId,
        ]);

        $violations = collect($violationResponse['rows'] ?? [])
            ->map(fn ($row) => (object) $row);
        $violationsError = null;
    } catch (\Throwable $e) {
        report($e);
        $violations = collect();
        $violationsError = 'Traffic violations cannot be loaded right now.';
    }

    try {
        $typeResponse = $hub->query('pg', 'violation_type_list');

        $violationTypes = collect($typeResponse['rows'] ?? [])
            ->pluck('violation_name', 'violation_type_id');
    } catch (\Throwable $e) {
        report($e);
        $violationTypes = collect();
    }

    Referrals::attach($inspections);

    // Only attribute assignments with an exact audit reference in this case.
    $refs = $assignments->pluck('case_assignment_id')->map(fn ($id) => "Assignment {$id}");
    [$actors] = Databases::attempt('users', fn ($users) => $users->table('AUDIT_LOG')
        ->where('module', 'Accident Case')->where('record_id', $caseId)
        ->where('action', 'Add officers')->whereIn('details', $refs)
        ->pluck('user_id', 'details'), collect());

    foreach ($assignments as $assignment) {
        $assignment->assigned_by = $actors->get("Assignment {$assignment->case_assignment_id}");
    }

    $names = People::names(collect()
        ->merge($actors->values())
        ->merge($assignments->pluck('officer_id'))
        ->merge($timeline->pluck('officer_id'))
        ->merge($logs->pluck('officer_id'))
        ->merge($evidence->pluck('officer_id'))
        ->merge($statements->pluck('officer_id'))
        ->merge($inspections->pluck('inspector_id'))
        ->merge($inspections->pluck('requested_by'))
        ->filter());

    $assignedIds = $assignments->where('assignment_status', 'Active')->pluck('officer_id');
    [$teamUsers] = Databases::attempt('users', fn ($users) => $users->table('USERS')
        ->whereIn('user_id', $assignments->pluck('officer_id'))
        ->get(['user_id', 'role_id', 'account_status'])
        ->keyBy('user_id'), collect());

    $availableOfficers = collect();
    if (auth()->user()->isSeniorPolice() && $assignedIds->containsStrict(auth()->id())
        && $case->case_status_id !== self::CLOSED) {
        [$availableOfficers] = Databases::attempt('users', fn ($users) => $users->table('USERS')
            ->where('role_id', User::ROLE_POLICE)
            ->where('account_status', 'Active')
            ->whereNotIn('user_id', $assignedIds)
            ->orderBy('full_name')
            ->pluck('full_name', 'user_id'), collect());
    }

    $officerWorkloads = collect();

    if ($availableOfficers->isNotEmpty()) {
        [$officerWorkloads] = Databases::attempt('cases', fn ($db) =>
             $db->table('vw_officer_case_workload')
                 ->whereIn('officer_id', $availableOfficers->keys()->all())
                    ->pluck('open_case_count', 'officer_id')
             );
        }

    $personNames = $people->pluck('full_name', 'identity_id');

    return view('police.cases.show', compact(
    'case', 'assignments', 'logs', 'evidence', 'vehicles', 'people',
    'statements', 'lookups', 'origin', 'originError', 'inspections',
    'inspectionsError', 'violations', 'violationsError', 'violationTypes',
    'names', 'availableOfficers', 'officerWorkloads', 'personNames',
    'timeline', 'timelineError','teamUsers',
    ));
}

public function updateStatus(Request $request, string $caseId): RedirectResponse
{
    $db = DB::connection('cases');    
    $case = $this->findCase($db, $caseId, allowReopen: true);
    $allowed = [self::OPEN, self::INVESTIGATING, self::PENDING_EVIDENCE, self::CLOSED];
    if (! $request->user()->isSeniorPolice()) {
        $isLead = $db->table('CASE_ASSIGNMENT')
            ->where('case_id', $caseId)
            ->where('officer_id', $request->user()->user_id)
            ->where('assignment_status', 'Active')
            ->where('role_in_case', 'Lead Investigator')
            ->exists();
        abort_unless($isLead, 403);
        $allowed = self::LEAD_STATUSES;
    }

    $data = $request->validate([
        'case_status_id' => ['required', 'string',
            Rule::exists('cases.CASE_STATUS_LOOKUP', 'case_status_id')],
    ]);
    $newStatusId = $data['case_status_id'];
    abort_unless(in_array($newStatusId, $allowed, true), 403);

    $newStatusId = $data['case_status_id'];

    try {
        $result = $db->selectOne(
            'CALL sp_change_case_status(?, ?, ?)',
            [
                $case->case_id,
                $request->user()->user_id,
                $newStatusId,
            ],
            false // A CALL that writes data must use the write connection.
        );

        if (! $result || $result->case_status_id !== $newStatusId) {
            throw new \RuntimeException('The procedure did not confirm the case status.');
        }
    }   catch (\Illuminate\Database\QueryException $e) {
            report($e);

            $message = match ($e->errorInfo[2] ?? null) {
                'A closed case must have a closure date.' =>
                    'The case could not be closed because its closure date was missing.',
                'Only a closed case can have a closure date.' =>
                    'The case could not be saved because a non-closed case cannot have a closure date.',
            default =>
                'The status change could not be confirmed. Reload the case before trying again.',
        };

    return back()->withInput()->withErrors([
        'case_status_id' => $message,
    ]);
 }   catch (\Throwable $e) {
        report($e);

        return back()->withInput()->withErrors([
            'case_status_id' => 'The status change could not be confirmed. Reload the case and check its current status before trying again.',
        ]);
    }

    $statusName = $result->case_status_name;

    if ((int) $result->status_changed === 1) {
        $action = match (true) {
            $result->case_status_id === self::CLOSED => 'Close case',
            $result->previous_status_id === self::CLOSED => 'Reopen case',
            default => 'Change case status',
        };

        Audit::log($action, 'Accident Case', $caseId,
            "{$result->previous_status_id} to {$result->case_status_id} ({$statusName})");
    }

    $message = match (true) {
        (int) $result->status_changed === 0 =>
            "The status was already {$statusName}.",
        $result->case_status_id === self::CLOSED =>
            "Case {$caseId} closed. Active officer assignments were marked as completed.",
        $result->previous_status_id === self::CLOSED =>
            "Case {$caseId} reopened as {$statusName}. Completed assignments were reactivated.",
        default =>
            "Case {$caseId} is now {$statusName}.",
    };

    return back()->with('success', $message);
}

    public function addLog(Request $request, string $caseId): RedirectResponse
{
    $db = DB::connection('cases');
    $case = $this->findCase($db, $caseId);

    $data = $request->validateWithBag('log', [
        'findings' => ['required', 'string', 'min:5', 'max:1000'],
    ], [
        'findings.required' => 'Write what you found before saving.',
    ]);

    $unconfirmed = 'Saving could not be confirmed. Check the investigation log before submitting again.';

    try {
        $logId = NextId::for($db, 'INVESTIGATION_LOG', 'log_id', 'LOG');

        $result = $db->selectOne(
            'CALL sp_add_investigation_findings(?, ?, ?, ?)',
            [
                $logId,
                $case->case_id,
                $request->user()->user_id,
                $data['findings'],
            ],
            false // Use the write connection.
        );

        if (! $result || $result->log_id !== $logId) {
            throw new \RuntimeException('The procedure did not confirm the finding.');
        }
    } catch (\Illuminate\Database\QueryException $e) {
        report($e);

        $message = match ($e->errorInfo[2] ?? null) {
            'An investigation finding cannot be blank.' =>
                'Write what you found before saving.',
            'Findings must contain between 5 and 1000 characters.' =>
                'Enter a finding between 5 and 1,000 characters.',
            'This officer is not assigned to the accident case.' =>
                'Your case assignment changed. Reload the case and check your access.',
            'This investigation log ID already exists. Use a new log ID.' =>
                'Another finding used the same ID. No finding was added. Try saving again.',
            'The case update date cannot be earlier than its creation date.' =>
                'The status was not changed because the update time is earlier than the case creation time. Ask the RoadSafe IT officer to check the case dates.',
            'The case closure date cannot be earlier than its creation date.' =>
                'The case could not be closed because the closure time is earlier than the case creation time. Ask the RoadSafe IT officer to check the case dates.',
            default => $unconfirmed,
        };

        return back()->withInput()->withErrors(['findings' => $message], 'log');
    } catch (\Throwable $e) {
        report($e);

        return back()->withInput()->withErrors(['findings' => $unconfirmed], 'log');
    }

    // The findings procedure normally performs this transition itself.
    if ((int) $result->status_changed === 0) {
        CaseProgress::afterSave($db, $caseId);
    }

    Audit::log('Add investigation finding', 'Accident Case', $caseId,
        "Finding {$logId}".((int) $result->status_changed === 1 ? ' - status changed to Under Investigation' : ''));

    $message = (int) $result->status_changed === 1
        ? 'Finding added to the log. The case is now Under Investigation.'
        : 'Finding added to the log.';

    return back()->with('success', $message);
}

     public function appointLead(Request $request, string $caseId, string $assignmentId): RedirectResponse
    {
        abort_unless($request->user()->isSeniorPolice(), 403);
        $db = DB::connection('cases');

        $previous = $db->transaction(function () use ($db, $caseId, $assignmentId) {
            $this->findCase($db, $caseId, lock: true);

            $active = $db->table('CASE_ASSIGNMENT')
                ->where('case_id', $caseId)
                ->where('assignment_status', 'Active');

            $team = (clone $active)->lockForUpdate()->get();
            $target = $team->firstWhere('case_assignment_id', $assignmentId);
            abort_unless($target, 404);
            abort_unless($target->role_in_case === 'Assisting Officer', 409);
            abort_if($target->officer_id === auth()->id(), 403);

            $eligible = User::whereKey($target->officer_id)
                ->where('role_id', User::ROLE_POLICE)
                ->where('account_status', 'Active')
                ->exists();
            abort_unless($eligible, 403, 'Choose an active traffic officer.');

            $old = $team->where('role_in_case', 'Lead Investigator')
                ->pluck('case_assignment_id')->implode(', ');

            (clone $active)->where('role_in_case', 'Lead Investigator')
                ->update(['role_in_case' => 'Assisting Officer']);

            $changed = (clone $active)->where('case_assignment_id', $assignmentId)
                ->where('role_in_case', 'Assisting Officer')
                ->update(['role_in_case' => 'Lead Investigator']);

            abort_unless($changed === 1, 409, 'The team changed. Reload the case.');

            $db->table('ACCIDENT_CASE')->where('case_id', $caseId)
                ->update(['updated_date' => now()]);

            return $old ?: 'none';
        }, 3);

        Audit::log('Appoint Lead Investigator', 'Accident Case', $caseId,
            "Previous assignment {$previous}, new assignment {$assignmentId}");

        return back()->with('success', 'Lead investigator updated.');
    }

    /** Add assisting officers to an open case. */
   public function addOfficer(Request $request, string $caseId): RedirectResponse
{
    $db = DB::connection('cases');
    $case = $this->findCase($db, $caseId);

    $request->merge([
        'officer_ids' => array_values(array_filter(
            (array) $request->input('officer_ids')
        )),
    ]);

    $data = $request->validateWithBag('officer', [
        'officer_ids' => ['required', 'array', 'min:1'],
        'officer_ids.*' => ['string', 'max:20'],
    ], [
        'officer_ids.required' => 'Choose an officer to add.',
    ]);

    $ids = array_values(array_unique($data['officer_ids']));

    try {
        $valid = DB::connection('users')->table('USERS')
            ->whereIn('user_id', $ids)
            ->where('role_id', User::ROLE_POLICE)
            ->where('account_status', 'Active')
            ->count();

        if ($valid !== count($ids)) {
            return back()->withInput()->withErrors([
                'officer_ids' => 'Choose active traffic police officers only.',
            ], 'officer');
        }

        $firstId = NextId::for($db, 'CASE_ASSIGNMENT', 'case_assignment_id', 'ASG');
        $firstNumber = (int) substr($firstId, 3);

        $assignments = [];
        foreach ($ids as $offset => $officerId) {
            $assignments[] = [
                'assignment_id' => 'ASG'.str_pad(
                    (string) ($firstNumber + $offset),
                    4,
                    '0',
                    STR_PAD_LEFT
                ),
                'officer_id' => $officerId,
            ];
        }

        $result = $db->selectOne(
            'CALL sp_assign_case_officer(?, ?, ?)',
            [
                $case->case_id,
                $request->user()->user_id,
                json_encode($assignments, JSON_THROW_ON_ERROR),
            ],
            false // Use the write connection.
        );

        if (! $result || (int) $result->officers_added !== count($ids)) {
            throw new \RuntimeException('The procedure did not confirm the full assignment batch.');
        }
    } catch (\Illuminate\Database\QueryException $e) {
        report($e);

        $message = match ($e->errorInfo[2] ?? null) {
            'One of the selected officers is already assigned to this case.' =>
                'One of the selected officers is already on this case. Remove that officer from your selection and try again.',
            'An assignment ID already exists. No officers were added.' =>
                'Another request used an assignment ID while you were saving. No officers were added. Refresh the case and try again.',
            'You must be assigned to this case to add officers.' =>
                'Your case assignment changed. Reload the case and check your access.',
            'Assignment status must be Active, Completed, or Reassigned.' =>
                'The case assignment could not be saved because its status was invalid. Reload the case and try again.',
                default =>
                'Adding the officers could not be confirmed. Check the case’s officer list before retrying.',
        };

        return back()->withInput()->withErrors(['officer_ids' => $message], 'officer');
    } catch (\Throwable $e) {
        report($e);

        return back()->withInput()->withErrors([
            'officer_ids' => 'Adding the officers could not be confirmed. Check the case’s officer list before retrying.',
        ], 'officer');
    }

    CaseProgress::afterSave($db, $caseId);
    foreach ($assignments as $assignment) {
        Audit::log('Add officers', 'Accident Case', $caseId, "Assignment {$assignment['assignment_id']}");
    }
    $names = People::names($ids)->values()->implode(', ');

    return back()->with('success', "Added to the case: {$names}.");
}

    /**
     * Refers the case to road inspectors (DFD: Accident Hotspot Data to 4.0 Road Inspection).
     * Writes a request to the Inspection database, and the reason to this case's investigation log,
     * where the inspectors read it (see App\Support\Referrals).
     */
    public function referToInspection(Request $request, string $caseId): RedirectResponse
    {
        $cases = DB::connection('cases');
        $case = $this->findCase($cases, $caseId);
        $data = $request->validateWithBag('referral', [
            'location_area' => ['required', 'string', 'min:3', 'max:200'],
            'request_note' => ['required', 'string', 'min:10', 'max:500'],
        ], [
            'location_area.required' => 'Say which stretch of road the inspectors should check.',
            'request_note.required' => 'Say what the inspectors should look at.',
            'request_note.min' => 'Describe the road problem in at least 10 characters.',
        ]);

        $inspections = DB::connection('inspections');
        $open = $inspections->table('inspection_schedule')->where('case_id', $caseId)
            ->whereIn('status', ['Requested', 'Scheduled', 'In Progress'])->value('schedule_id');
        if ($open) {
            return back()->with('error', "This case already has an open road inspection ({$open}).");
        }

        $scheduleId = $inspections->transaction(function ($db) use ($caseId, $data) {
            $id = NextId::for($db, 'inspection_schedule', 'schedule_id', 'SCH');
            $db->table('inspection_schedule')->insert([
                'schedule_id' => $id,
                'inspection_date' => now(),
                'location_area' => $data['location_area'],
                'status' => 'Requested',
                'case_id' => $caseId,
                'inspector_id' => null,
            ]);

            return $id;
        });

        $cases->transaction(function () use ($cases, $case, $data, $scheduleId, $request) {
            $cases->table('INVESTIGATION_LOG')->insert([
                'log_id' => NextId::for($cases, 'INVESTIGATION_LOG', 'log_id', 'LOG'),
                'findings' => Referrals::findings($scheduleId, $data['request_note']),
                'log_date' => now(),
                'case_id' => $case->case_id,
                'officer_id' => $request->user()->user_id,
            ]);
            CaseProgress::touchDetail($cases, $case->case_id);
        });
        Audit::log('Refer to road inspection', 'Accident Case', $caseId, "Inspection request {$scheduleId}");

        return back()->with('success', "Referred to road inspectors as {$scheduleId}. Their findings will appear in the investigation log.");
    }

    public function removeOfficer(
        Request $request,
        string $caseId,
        string $assignmentId
    ): RedirectResponse {
        $db = DB::connection('cases');
        $this->findCase($db, $caseId);

    try {
        $removed = $db->transaction(function () use ($db, $caseId, $assignmentId) {
            $this->findCase($db, $caseId, lock: true);
            $assignment = $db->table('CASE_ASSIGNMENT')
                ->where('case_id', $caseId)
                ->where('case_assignment_id', $assignmentId)
                ->lockForUpdate()
                ->first();

            abort_unless($assignment, 404);

            if ($assignment->assignment_status === 'Reassigned') {
                return null;
            }

            if ($assignment->assignment_status !== 'Active'
                || $assignment->role_in_case !== 'Assisting Officer'
                || $assignment->officer_id === auth()->id()
                || ! User::whereKey($assignment->officer_id)
                    ->where('role_id', User::ROLE_POLICE)->exists()) {
                return false;
            }

            $db->table('CASE_ASSIGNMENT')
                ->where('case_id', $caseId)
                ->where('case_assignment_id', $assignmentId)
                ->update(['assignment_status' => 'Reassigned']);

            $db->table('ACCIDENT_CASE')->where('case_id', $caseId)
                ->update(['updated_date' => now()]);

            return $assignment;
        });
    } catch (\Illuminate\Database\QueryException $e) {
        report($e);

        $message = match ($e->errorInfo[2] ?? null) {
            'Assignment status must be Active, Completed, or Reassigned.' =>
                'The database rejected the assignment status. Reload the case before trying again.',
            default =>
                'Removing the officer could not be confirmed. Reload the case and check the officer list before retrying.',
        };

        return back()->with('error', $message);
    }

    if ($removed === null) {
        return back()->with('error', 'This officer was already removed from the case.');
    }

    if ($removed === false) {
        return back()->with(
            'error',
            'Only another assisting officer can be removed. Transfer the lead before removing a lead investigator.'
        );
    }

    Audit::log('Remove officer', 'Accident Case', $caseId,
        "Officer {$removed->officer_id}, assignment {$assignmentId}: {$removed->assignment_status} to Reassigned");

    return back()->with(
        'success',
        'Officer taken off the case. The assignment stays in the history as Reassigned.'
    );
}

  public function addEvidence(Request $request, string $caseId): RedirectResponse
{
    $db = DB::connection('cases');
    $case = $this->findCase($db, $caseId);

    $data = $request->validateWithBag('evidence', [
        'evidence_type_id' => [
            'required',
            Rule::exists('cases.CASE_EVIDENCE_TYPE_LOOKUP', 'evidence_type_id')
                ->whereNotIn('type_name', self::VIDEO_TYPES),
        ],
        'description' => ['nullable', 'string', 'max:500'],
        'file' => self::FILE_RULE,
    ], [
        'file.max' => 'The file must be 20 MB or smaller.',
        'file.mimes' => 'Upload a photo (JPG, PNG, WebP) or a PDF.',
    ]);

    try {
        $evidenceId = NextId::for($db, 'CASE_EVIDENCE', 'evidence_id', 'EVD');
        $path = $request->file('file')->store("evidence/{$case->case_id}", 'local');

        if (! $path) {
            throw new \RuntimeException('The evidence file could not be stored.');
        }
    } catch (\Throwable $e) {
        report($e);

        return back()->withInput()->withErrors([
            'file' => 'The evidence upload could not be prepared. Select the file and try again.',
        ], 'evidence');
    }

    $unconfirmed = 'Saving could not be confirmed. Check the evidence list before uploading again.';

    try {
        $result = $db->selectOne(
            'CALL sp_add_case_evidence(?, ?, ?, ?, ?, ?)',
            [
                $evidenceId,
                $case->case_id,
                $request->user()->user_id,
                $data['evidence_type_id'],
                $path,
                $data['description'] ?? null,
            ],
            false // Use the write connection.
        );

        if (! $result || $result->evidence_id !== $evidenceId) {
            throw new \RuntimeException('The procedure did not confirm the evidence ID.');
        }
    } catch (\Illuminate\Database\QueryException $e) {
        report($e);

        if (($e->errorInfo[0] ?? null) !== '45000') {
            return back()->withInput()->withErrors(['file' => $unconfirmed], 'evidence');
        }

        // The procedure rejected the request and rolled back its writes.
        try {
            Storage::disk('local')->delete($path);
        } catch (\Throwable $cleanupError) {
            report($cleanupError);
        }

        $errors = match ($e->errorInfo[2] ?? '') {
            'Choose a valid evidence type.' =>
                ['evidence_type_id' => 'Choose a valid evidence type.'],
            'This officer is not assigned to the accident case.' =>
                ['file' => 'Your case assignment changed. Reload the case and check your access.'],
            'This evidence ID already exists. Use a new evidence ID.' =>
                ['file' => 'Another upload used that evidence ID. Select the file again and retry.'],
            'Investigation evidence must have a case ID.' =>
                 ['file' => 'The evidence could not be linked to this case. Reopen the case and select the file again.'],
            'Report evidence must have a report ID.' =>
                 ['file' => 'The evidence could not be linked to its accident report. Check the report before trying again.'],
                default =>
                ['file' => 'The database rejected the evidence. Check the case and upload details.'],
        };

        return back()->withInput()->withErrors($errors, 'evidence');
    } catch (\Throwable $e) {
        report($e);

        return back()->withInput()->withErrors(['file' => $unconfirmed], 'evidence');
    }

    CaseProgress::afterSave($db, $caseId);
    Audit::log('Add case evidence', 'Accident Case', $caseId, "Evidence {$evidenceId}");

    return back()->with('success', "Evidence {$evidenceId} uploaded.");
}

    public function addVehicle(Request $request, string $caseId): RedirectResponse
    {
        $db = DB::connection('cases');
        $case = $this->findCase($db, $caseId);
        $request->merge(['vehicle_plate_number_id' => strtoupper(preg_replace('/\s+/', ' ', trim((string) $request->input('vehicle_plate_number_id'))))]);
        $data = $request->validateWithBag('vehicle', [
            'vehicle_plate_number_id' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9 ]+$/'],
            'vehicle_model' => ['required', 'string', 'max:100'],
            'damage_status' => ['required', Rule::in(self::DAMAGE)],
            'vehicle_type_id' => ['required', Rule::exists('cases.VEHICLE_TYPE_LOOKUP', 'vehicle_type_id')],
        ], ['vehicle_plate_number_id.regex' => 'Use letters, numbers and spaces only, for example MCD 4821.']);

        // The ERD makes the plate the key, so a plate can only be in one case. A vehicle stopped
        // on patrol has no case yet, so it is moved into this one with the details given here.
        $existing = $db->table('INVOLVED_VEHICLE')->where('vehicle_plate_number_id', $data['vehicle_plate_number_id'])->first(['case_id']);
        if ($existing && $existing->case_id) {
            return back()->withInput()->withErrors(['vehicle_plate_number_id' => "{$data['vehicle_plate_number_id']} is already recorded in case {$existing->case_id}."], 'vehicle');
        }

     try {
         $db->transaction(function () use ($db, $case, $data, $existing) {
            if ($existing) {
                $db->table('INVOLVED_VEHICLE')
                    ->where('vehicle_plate_number_id', $data['vehicle_plate_number_id'])
                    ->update($data + ['case_id' => $case->case_id]);
                 } else {
                    $db->table('INVOLVED_VEHICLE')->insert(
                         $data + ['case_id' => $case->case_id]
                    );
                }

            CaseProgress::touchDetail($db, $case->case_id);
        });
    } catch (\Illuminate\Database\QueryException $e) {
        report($e);

        $message = match ($e->errorInfo[2] ?? null) {
            'Cannot move this vehicle while a person in its case is linked to it.' =>
                'This vehicle is still linked to a person in another case. Check that link before adding the vehicle.',
            default =>
                'The vehicle save could not be confirmed. Check the case’s vehicle list before retrying.',
     };

    return back()->withInput()->withErrors([
        'vehicle_plate_number_id' => $message,
    ], 'vehicle');
}

        Audit::log('Add vehicle', 'Accident Case', $caseId,
            "Vehicle type {$data['vehicle_type_id']}, plate ending ".substr($data['vehicle_plate_number_id'], -3));

        return back()->with('success', "Vehicle {$data['vehicle_plate_number_id']} added.");
    }

    public function addPerson(Request $request, string $caseId): RedirectResponse
    {
        $db = DB::connection('cases');
        $case = $this->findCase($db, $caseId);
        $request->merge(['ic_number' => $request->filled('ic_number') ? Identity::normaliseIc($request->input('ic_number')) : null]);
        $data = $request->validateWithBag('person', [
            'full_name' => ['required', 'string', 'max:150'],
            'ic_number' => ['nullable', 'string', 'size:14', Identity::icRule()],
            'contact_info' => ['nullable', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:500'],
            'person_role_id' => ['required', Rule::exists('cases.PERSON_ROLE_LOOKUP', 'person_role_id')],
            'injury_status_id' => ['required', Rule::exists('cases.INJURY_STATUS_LOOKUP', 'injury_status_id')],
            'legal_status_id' => ['required', Rule::exists('cases.LEGAL_STATUS_LOOKUP', 'legal_status_id')],
            'vehicle_plate_number_id' => ['nullable', Rule::exists('cases.INVOLVED_VEHICLE', 'vehicle_plate_number_id')->where('case_id', $caseId)],
        ], [
            'vehicle_plate_number_id.exists' => 'Choose a vehicle that is recorded in this case.',
            'ic_number.size' => 'Enter the IC number as 12 digits, for example 900101-04-5123.',
        ]);

        try {
         $identityId = NextId::for($db, 'INVOLVED_PERSON', 'identity_id', 'PER');

        $db->transaction(function () use ($db, $case, $data, $identityId) {
             $db->table('INVOLVED_PERSON')->insert($data + [
            'identity_id' => $identityId,
            'case_id' => $case->case_id,
        ]);

        CaseProgress::touchDetail($db, $case->case_id);
    });
    } catch (\Illuminate\Database\QueryException $e) {
         report($e);

    if (($e->errorInfo[0] ?? null) === '45000'
        && ($e->errorInfo[2] ?? null)
            === 'The selected vehicle must belong to the same accident case as the person.') {
        return back()->withInput()->withErrors([
            'vehicle_plate_number_id' => 'Choose a vehicle recorded in this case.',
        ], 'person');
    }

    return back()->withInput()->withErrors([
        'full_name' => 'Saving the person could not be confirmed. Check the case’s People involved list before trying again.',
    ], 'person');
}
        Audit::log('Add involved person', 'Accident Case', $caseId, "Person {$identityId}");

        return back()->with('success', "{$data['full_name']} added as {$identityId}.");
    }

  public function updatePerson(
    Request $request,
    string $caseId,
    string $identityId
): RedirectResponse {
    $db = DB::connection('cases');
    $this->findCase($db, $caseId);

    $person = $db->table('INVOLVED_PERSON')
        ->where('case_id', $caseId)
        ->where('identity_id', $identityId)
        ->first(['full_name']);

    abort_unless($person, 404);

    // Use the person ID from the route to reopen the correct edit dialog.
    $request->merge([
        'edited_id' => $identityId,
        'ic_number' => $request->filled('ic_number')
            ? Identity::normaliseIc($request->input('ic_number'))
            : null,
    ]);

    $data = $request->validateWithBag('editPerson', [
        'ic_number' => ['nullable', 'string', 'size:14', Identity::icRule()],
        'contact_info' => ['nullable', 'string', 'max:50'],
        'description' => ['nullable', 'string', 'max:500'],
        'legal_status_id' => [
            'required',
            Rule::exists('cases.LEGAL_STATUS_LOOKUP', 'legal_status_id'),
        ],
        'injury_status_id' => [
            'required',
            Rule::exists('cases.INJURY_STATUS_LOOKUP', 'injury_status_id'),
        ],
    ], [
        'ic_number.size' => 'Enter the IC number as 12 digits, for example 900101-04-5123.',
    ]);

    try {
        $changed = $db->transaction(function () use ($db, $caseId, $identityId, $data) {
            $count = $db->table('INVOLVED_PERSON')
                ->where('case_id', $caseId)
                ->where('identity_id', $identityId)
                ->update($data);

            if ($count > 0) {
                CaseProgress::touchDetail($db, $caseId);
            }

            return $count;
        });
    } catch (\Illuminate\Database\QueryException $e) {
        report($e);

        $message = 'The person’s details could not be saved. Reload the case and check the record before trying again.';

        if (($e->errorInfo[0] ?? null) === '45000'
            && ($e->errorInfo[2] ?? null)
                === 'The selected vehicle must belong to the same accident case as the person.') {
            $message = 'This person is linked to a vehicle outside this case. Correct the vehicle link before saving.';
        }

        return back()
            ->withInput()
            ->with('edited_id', $identityId)
            ->withErrors(['person' => $message], 'editPerson');
    }

    if ($changed > 0) {
        Audit::log('Update involved person', 'Accident Case', $caseId, "Person {$identityId}");
    }

    return back()->with('success', "{$person->full_name}'s details saved.");
}

   public function addStatement(Request $request, string $caseId): RedirectResponse
{
    $db = DB::connection('cases');
    $case = $this->findCase($db, $caseId);

    $data = $request->validateWithBag('statement', [
        'identity_id' => [
            'required',
            Rule::exists('cases.INVOLVED_PERSON', 'identity_id')
                ->where('case_id', $case->case_id),
        ],
        'statement_type' => ['required', Rule::in(self::STATEMENT_TYPES)],
        'file' => self::FILE_RULE,
    ], [
        'identity_id.exists' => 'Choose a person recorded in this case.',
        'file.max' => 'The file must be 20 MB or smaller.',
    ]);

    try {
        $statementId = NextId::for($db, 'CASE_STATEMENT', 'case_statement_id', 'STM');
        $path = $request->file('file')->store("statements/{$case->case_id}", 'local');

        if (! $path) {
            throw new \RuntimeException('The statement file could not be stored.');
        }
    } catch (\Throwable $e) {
        report($e);

        return back()->withInput()->withErrors([
            'file' => 'The statement upload could not be prepared. Select the file and try again.',
        ], 'statement');
    }

    try {
        $result = $db->selectOne(
            'CALL sp_register_case_statement(?, ?, ?, ?, ?, ?)',
            [
                $statementId,
                $case->case_id,
                $data['identity_id'],
                $request->user()->user_id,
                $data['statement_type'],
                $path,
            ],
            false // Use the write connection.
        );

        if (! $result || $result->case_statement_id !== $statementId) {
            throw new \RuntimeException('The procedure did not confirm the statement ID.');
        }
    } catch (\Illuminate\Database\QueryException $e) {
        report($e);

        if (($e->errorInfo[0] ?? null) === '45000') {
            // The procedure rejected the write and rolled back.
            try {
                Storage::disk('local')->delete($path);
            } catch (\Throwable $cleanupError) {
                report($cleanupError);
            }

            $message = match ($e->errorInfo[2] ?? '') {
                'Choose a person recorded in this accident case.' =>
                    'Choose a person recorded in this case.',
                'This officer is not assigned to the accident case.' =>
                    'Your case assignment changed. Reload the case and check your access.',
                'This statement ID already exists. Use a new statement ID.' =>
                    'Another statement used that ID. Select the file again and retry.',
                'A statement type and stored file path are required.' =>
                    'Choose a statement type and select the file again before saving.',
                    default =>
                    'The database rejected the statement. Check the case and statement details.',
            };

            return back()->withInput()->withErrors(['file' => $message], 'statement');
        }

        return back()->withInput()->withErrors([
            'file' => 'Saving could not be confirmed. Check the statement list before uploading again.',
        ], 'statement');
    } catch (\Throwable $e) {
        report($e);

        return back()->withInput()->withErrors([
            'file' => 'Saving could not be confirmed. Check the statement list before uploading again.',
        ], 'statement');
    }

    CaseProgress::afterSave($db, $caseId);
    Audit::log('Register case statement', 'Accident Case', $caseId, "Statement {$statementId}");

    return back()->with('success', "Statement {$statementId} recorded.");
}

    public function statementFile(string $caseId, string $statementId): StreamedResponse
{
    $db = DB::connection('cases');
    $this->requireOfficerOnCase($db, $caseId);

    $item = $db->table('vw_case_statement_details')
        ->where('case_id', $caseId)
        ->where('case_statement_id', $statementId)
        ->first(['file_path']);

    abort_if(
        ! $item || ! Storage::disk('local')->exists($item->file_path),
        404,
        'This statement file is not on this server.'
    );

    return Storage::disk('local')->response($item->file_path);
}

    private function findCase(
        ConnectionInterface $db,
        string $caseId,
        bool $allowReopen = false,
        bool $lock = false
    ): object {
        $query = $db->table('ACCIDENT_CASE')->where('case_id', $caseId);
        if ($lock) {
            $query->lockForUpdate();
        }

        $case = $query->first();
        abort_unless($case, 404);

        $closed = $case->case_status_id === self::CLOSED;
        if ($closed) {
            abort_unless($allowReopen && auth()->user()->isSeniorPolice(), 403);
        }

        $member = $db->table('CASE_ASSIGNMENT')
            ->where('case_id', $caseId)
            ->where('officer_id', auth()->id())
            ->where('assignment_status', $closed ? 'Completed' : 'Active');

        if ($lock) {
            $member->lockForUpdate();
        }

        abort_unless($member->first(), 403, 'You are not assigned to this case.');

        return $case;
    }

    /**
     * A case is open only to the officers assigned to it, now or before it closed.
     * Officers taken off a case (Reassigned) lose access, and others cannot read or write to it.
     */
    private function requireOfficerOnCase(ConnectionInterface $db, string $caseId): void
    {
        $onCase = $db->table('CASE_ASSIGNMENT')->where('case_id', $caseId)->where('officer_id', auth()->id())
            ->whereIn('assignment_status', ['Active', 'Completed'])->exists();
        abort_unless($onCase, 403, "Case {$caseId} is assigned to other officers. Ask its lead investigator to add you if you need it.");
    }

    private function statusName(ConnectionInterface $db, string $statusId): string
    {
        return (string) $db->table('CASE_STATUS_LOOKUP')->where('case_status_id', $statusId)->value('case_status_name');
    }
}
