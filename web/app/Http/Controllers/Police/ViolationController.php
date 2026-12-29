<?php

namespace App\Http\Controllers\Police;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\CaseProgress;
use App\Support\Databases;
use App\Support\Identity;
// RoadSafe v2 — Resolve the existing helper for person IDs in the separate case database.
use App\Support\NextId;
use App\Support\Offenders;
use App\Support\People;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Traffic violations, their evidence and outcomes (DFD 5.0), in the Enforcement database
 * (PostgreSQL on the Ubuntu VM). A violation comes from a patrol (roadside stop) or from an accident case.
 */
class ViolationController extends Controller
{
    public const OUTCOME_TYPES = ['Summons issued', 'Warning', 'Vehicle impounded', 'Referred to court'];
    /**
     * Payment of a summons is handled outside RoadSafe, so officers record only what was done (the outcome type).
     * The outcome_status column is kept for the ERD and always stored as 'Pending'.
     */
    public const OUTCOME_STATUS_STORED = 'Pending';
    public const EVIDENCE_TYPES = ['Photo', 'Speed camera reading', 'Breathalyser result', 'Document'];


public function index(Request $request, \App\Services\HubApiService $hub): View
{
    $type = $request->query('type');
    $outcome = in_array($request->query('outcome'), [...self::OUTCOME_TYPES, 'none'], true)
        ? $request->query('outcome') : null;
    $source = in_array($request->query('source'), ['case', 'patrol', 'roadblock', 'speedtrap'], true)
        ? $request->query('source') : null;
    $search = trim((string) $request->query('q', ''));

    $data = null;
    $error = null;

    try {
        // Retrieve violation records and offence types from PostgreSQL through the Hub API.
        $response = $hub->query('pg', 'traffic_violation_list');
        $typeResponse = $hub->query('pg', 'violation_type_list');

        abort_unless(($response['ok'] ?? false), 502, 'Unable to retrieve traffic violations.');
        abort_unless(($typeResponse['ok'] ?? false), 502, 'Unable to retrieve violation types.');

        $violations = collect($response['rows'] ?? [])
            ->map(fn ($row) => (object) $row);

        $types = collect($typeResponse['rows'] ?? [])
            ->pluck('violation_name', 'violation_type_id');

        // Apply the existing filters.
        if ($type) {
            $violations = $violations->filter(
                fn ($v) => (string) $v->violation_type_id === (string) $type
            );
        }

        if ($outcome === 'none') {
            $violations = $violations->filter(fn ($v) => empty($v->outcome_type));
        } elseif ($outcome) {
            $violations = $violations->filter(
                fn ($v) => $v->outcome_type === $outcome
            );
        }

        if ($source === 'case') {
            $violations = $violations->filter(fn ($v) => ! empty($v->case_id));
        } elseif ($source) {
            $violations = $violations->filter(function ($v) use ($source) {
                // Older Hub versions only return the "Type, Road" display name.
                $activityType = $v->activity_type ?? Str::before((string) $v->activity_name, ',');

                return ! empty($v->activity_id)
                    && strtolower(str_replace(' ', '', $activityType)) === $source;
            });
        }

        if ($search !== '') {
            $people = Offenders::matching($search);
            $needle = mb_strtolower($search);

            $violations = $violations->filter(function ($v) use ($needle, $people) {
                return str_contains(mb_strtolower((string) $v->violation_id), $needle)
                    || str_contains(mb_strtolower((string) $v->case_id), $needle)
                    || str_contains(mb_strtolower((string) $v->activity_name), $needle)
                    || $people->contains($v->identity_id);
            });
        }

        $violations = $violations->sortByDesc('violation_date')->values();

        $perPage = 20;
        $currentPage = LengthAwarePaginator::resolveCurrentPage();
        $total = $violations->count();

        $pageItems = $violations
            ->slice(($currentPage - 1) * $perPage, $perPage)
            ->values();

        // Reuse the existing Case database lookup for offender names and plates.
        Offenders::attach($pageItems);

        $paginated = new LengthAwarePaginator(
            $pageItems,
            $total,
            $perPage,
            $currentPage,
            [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
                'query' => $request->query(),
            ]
        );

        $data = [
            'violations' => $paginated,
            'types' => $types,
        ];
    } catch (\Throwable $e) {
        report($e);
        $error = 'Unable to load traffic violations from the Hub API. Please try again.';
    }

    return view('police.violations.index', compact(
        'data', 'error', 'type', 'outcome', 'source', 'search'
    ));
}

public function show(string $violationId): View
{
    $hub = app(\App\Services\HubApiService::class);
    $params = ['violation_id' => $violationId];

    try {
        $response = $hub->query('pg', 'traffic_violation_detail', $params);

        if (! ($response['ok'] ?? false) || ! is_array($response['rows'] ?? null)) {
            throw new \RuntimeException('The hub did not return violation details.');
        }
    } catch (\Throwable $e) {
        report($e);

        abort(503, 'Violation details are temporarily unavailable.');
    }

    $row = $response['rows'][0] ?? null;
    abort_if(! $row, 404, "Violation {$violationId} does not exist.");

    $violation = (object) $row;
    Offenders::attach([$violation]);

    $unavailable = [];

    $loadRelated = function (string $query, string $label) use ($hub, $params, &$unavailable) {
        try {
            $response = $hub->query('pg', $query, $params);

            if (! ($response['ok'] ?? false) || ! is_array($response['rows'] ?? null)) {
                throw new \RuntimeException("The hub did not return {$label}.");
            }

            return collect($response['rows'])->map(fn ($row) => (object) $row);
        } catch (\Throwable $e) {
            report($e);
            $unavailable[] = $label;

            return collect();
        }
    };

    $evidence = $loadRelated('violation_evidence_by_violation', 'evidence');
    $outcomes = $loadRelated('violation_outcomes_by_violation', 'outcomes');

    $identityId = $violation->identity_id ?? null;
    $caseId = $violation->case_id ?? null;

    [$offender, $offenderError] = $identityId || $caseId
        ? Databases::attempt('cases', fn ($db) => [
            'person' => $identityId ? $db->table('INVOLVED_PERSON as p')
                ->join('PERSON_ROLE_LOOKUP as r', 'r.person_role_id', '=', 'p.person_role_id')
                ->leftJoin('INVOLVED_VEHICLE as car', 'car.vehicle_plate_number_id', '=', 'p.vehicle_plate_number_id')
                ->leftJoin('VEHICLE_TYPE_LOOKUP as vt', 'vt.vehicle_type_id', '=', 'car.vehicle_type_id')
                ->where('p.identity_id', $identityId)
                ->first([
                    'p.identity_id',
                    'p.full_name',
                    'p.ic_number',
                    'p.contact_info',
                    'p.vehicle_plate_number_id',
                    'car.vehicle_model',
                    'vt.vehicle_type_name',
                    'r.role_name',
                ]) : null,
            'case' => $caseId ? $db->table('ACCIDENT_CASE')
                ->where('case_id', $caseId)
                ->first(['case_id', 'case_name', 'location_id']) : null,
        ])
        : [null, null];

    // Incident context is optional. Keep the case link usable when reports are offline.
    $incident = null;
    if ($locationId = $offender['case']->location_id ?? null) {
        try {
            $origin = $hub->query('mssql', 'case_origin_report', ['location_id' => $locationId]);
            $row = $origin['rows'][0] ?? [];
            $incident = collect([$row['report_type'] ?? null, $row['location_description'] ?? null])
                ->filter()->implode(' · ');
        } catch (\Throwable $e) {
            report($e);
        }
    }

    $names = People::names($outcomes->pluck('recorded_by_traffic_police_id'));

    if ($unavailable) {
        session()->now(
            'error',
            'Could not load '.implode(' and ', $unavailable).'. Reload before adding more records.'
        );
    }

    return view('police.violations.show', compact(
        'violation',
        'evidence',
        'outcomes',
        'offender',
        'offenderError',
        'incident',
        'unavailable',
        'names'
    ));
}

    /** A roadside violation recorded during a patrol. */
public function storeForPatrol(Request $request, string $activityId): RedirectResponse
{
    $hub = app(\App\Services\HubApiService::class);

    try {
        $activityResponse = $hub->query('pg', 'enforcement_activity_detail', [
            'activity_id' => $activityId,
        ]);

        if (! ($activityResponse['ok'] ?? false)) {
            throw new \RuntimeException('The hub could not load the enforcement activity.');
        }
    } catch (\Throwable $e) {
        report($e);

        return back()->withInput()->with(
            'error',
            'The enforcement activity could not be loaded. Please try again.'
        );
    }

    $activityRow = $activityResponse['rows'][0] ?? null;
    abort_if(! $activityRow, 404);

    $activity = (object) $activityRow;

    if (! in_array($activity->status, ['Ongoing', 'Completed'], true)) {
        return back()->with(
            'error',
            "Start {$activityId} before recording violations. It is {$activity->status} now."
        );
    }

    $plate = strtoupper(preg_replace('/\s+/', ' ', trim((string) $request->input('vehicle_plate'))));
    $ic = $request->input('ic_number');
    $request->merge([
        'vehicle_plate' => $plate ?: null,
        'ic_number' => is_string($ic) ? Identity::normaliseIc($ic) : $ic,
        'contact_info' => $request->filled('contact_info')
            ? Identity::normalisePhone($request->input('contact_info'))
            : null,
    ]);

    try {
        $rules = $this->rules($request);
        $cases = DB::connection('cases');
        $knownVehicle = $plate !== '' && $cases->table('INVOLVED_VEHICLE')
            ->where('vehicle_plate_number_id', $plate)
            ->exists();
        $startTime = Carbon::parse($activity->start_time);
    } catch (\Throwable $e) {
        report($e);

        return back()->withInput()->with(
            'error',
            'The offence types or case database could not be loaded. Please try again.'
        );
    }

    $newVehicle = $plate !== '' && ! $knownVehicle;

    $data = $request->validateWithBag('violation', $rules + [
        'offender_name' => ['required', 'string', 'min:3', 'max:150', 'regex:'.Identity::NAME_PATTERN],
        'ic_number' => ['bail', 'nullable', 'string', 'size:14', Identity::icRule()],
        'person_role' => ['required', Rule::in(['Driver', 'Rider', 'Passenger', 'Pedestrian'])],
        'contact_info' => ['nullable', 'string', 'max:'.Identity::PHONE_MAX, 'regex:'.Identity::PHONE_PATTERN],
        'vehicle_plate' => [
            Rule::requiredIf(in_array($request->input('person_role'), ['Driver', 'Rider'], true)),
            'nullable', 'string', 'max:20', 'regex:/^[A-Z0-9 ]+$/',
        ],
        'vehicle_type_id' => [
            Rule::requiredIf($plate !== '' && ($newVehicle || $request->has('vehicle_type_id'))),
            'nullable',
            Rule::exists('cases.VEHICLE_TYPE_LOOKUP', 'vehicle_type_id'),
        ],
        'vehicle_model' => [Rule::requiredIf($newVehicle), 'nullable', 'string', 'max:100'],
        'violation_date' => [
            'required', 'date',
            'after_or_equal:'.$startTime->format('Y-m-d H:i'),
            'before_or_equal:now',
        ],
    ], [
        'violation_date.after_or_equal' => 'The time must be during the activity, which started '.$startTime->format('j M, g:i a').'.',
        'violation_date.before_or_equal' => 'The time cannot be in the future.',
        'ic_number.size' => 'Enter the IC number as 12 digits, for example 900101-04-5123.',
        'offender_name.required' => 'Enter the name of the person stopped, as on their IC or licence.',
        'offender_name.regex' => 'The name can only have letters, spaces and . \' @ / -',
        'contact_info.regex' => 'Enter a mobile number of 10 to 15 digits, for example 012-3456789.',
        'vehicle_plate.required' => 'Enter the plate of the vehicle they were driving or riding.',
        'vehicle_plate.regex' => 'Use letters, numbers and spaces only, e.g. MCD 4821.',
        'vehicle_type_id.required' => 'Choose a vehicle type for this plate.',
        'vehicle_model.required' => 'This plate is new to RoadSafe, so enter the vehicle model.',
    ] + self::RULE_MESSAGES);

    try {
        $description = json_encode($data['description'] ?? null, JSON_THROW_ON_ERROR);
        $violationDate = Carbon::parse($data['violation_date'])->toDateTimeString();

        $identityId = $cases->transaction(function ($db) use ($data, $newVehicle, $activity, $activityId) {
            if ($newVehicle) {
                $db->table('INVOLVED_VEHICLE')->insert([
                    'vehicle_plate_number_id' => $data['vehicle_plate'],
                    'vehicle_model' => $data['vehicle_model'],
                    'damage_status' => 'None',
                    'vehicle_type_id' => $data['vehicle_type_id'],
                    'case_id' => null,
                ]);
            }

            $id = NextId::for($db, 'INVOLVED_PERSON', 'identity_id', 'PER');

            $db->table('INVOLVED_PERSON')->insert([
                'identity_id' => $id,
                'full_name' => $data['offender_name'],
                'ic_number' => $data['ic_number'] ?? null,
                'contact_info' => $data['contact_info'] ?? null,
                'description' => 'Stopped during '.Str::lower($activity->activity_type).' '.$activityId,
                'vehicle_plate_number_id' => $data['vehicle_plate'] ?? null,
                'legal_status_id' => $db->table('LEGAL_STATUS_LOOKUP')
                    ->where('legal_status_name', 'Under investigation')->value('legal_status_id'),
                'injury_status_id' => $db->table('INJURY_STATUS_LOOKUP')
                    ->where('injury_status_name', 'None')->value('injury_status_id'),
                'person_role_id' => $db->table('PERSON_ROLE_LOOKUP')
                    ->where('role_name', $data['person_role'])->value('person_role_id'),
                'case_id' => null,
            ]);

            return $id;
        });

        // RoadSafe v2 — Keep the case database person ID separate from the officer who records the offence.
        $response = $hub->enforcementAction($request, 'record_patrol_violation', [
            'violation_type_id' => $data['violation_type_id'],
            'identity_id' => $identityId,
            'activity_id' => $activityId,
            'violation_date' => $violationDate,
            'description_json' => $description,
        ]);

        $violationId = $response['returned'] ?? null;

        if (! ($response['ok'] ?? false) || ! is_string($violationId) || $violationId === '') {
            throw new \RuntimeException('The hub did not return a patrol violation ID.');
        }
    } catch (\Throwable $e) {
        report($e);

        return back()->withInput()->with(
            'error',
            'Recording could not be confirmed. Check the patrol’s violation list before submitting again.'
        );
    }

    Audit::log(
        'Record violation',
        'Traffic Enforcement',
        $violationId,
        $data['offender_name']
    );

    return redirect()->route('police.violations.show', $violationId)
        ->with('success', "{$violationId} recorded. Add evidence and the outcome below.");
}

    /** A violation found while investigating an accident case; the offender is a person in that case. */
    public function storeForCase(Request $request, string $caseId, \App\Services\HubApiService $hub): RedirectResponse
    {
        // The case and the person live in the Case database (MySQL); check both before writing to PostgreSQL.
        $cases = DB::connection('cases');
        $case = $cases->table('ACCIDENT_CASE')->where('case_id', $caseId)->first();
        abort_unless($case, 404);
        abort_if($case->case_status_id === CaseController::CLOSED, 403);
        abort_unless($cases->table('CASE_ASSIGNMENT')->where('case_id', $caseId)->where('officer_id', $request->user()->user_id)
            ->where('assignment_status', 'Active')->exists(), 403, "Case {$caseId} is assigned to other officers.");

        $data = $request->validateWithBag('caseViolation', $this->rules($request) + [
            'identity_id' => ['required', Rule::exists('cases.INVOLVED_PERSON', 'identity_id')->where('case_id', $caseId)],
            'violation_date' => ['required', 'date', 'before_or_equal:now'],
        ], ['identity_id.exists' => 'Choose a person recorded in this case.'] + self::RULE_MESSAGES);

        $offenderName = $cases->table('INVOLVED_PERSON')
            ->where('case_id', $caseId)
            ->where('identity_id', $data['identity_id'])
            ->value('full_name');

        try {
            // RoadSafe v2 — Use the checked Hub action for case violations. The unused direct insert helper was removed.
            $result = $hub->enforcementAction($request, 'record_case_violation', [
                'case_id' => $caseId,
                'violation_type_id' => $data['violation_type_id'],
                'identity_id' => $data['identity_id'],
                'violation_date' => Carbon::parse($data['violation_date'])->toDateTimeString(),
                'description_json' => json_encode(
                    $data['description'] ?? null,
                    JSON_THROW_ON_ERROR
                ),
            ]);

            $violationId = $result['returned'] ?? null;
            if (! ($result['ok'] ?? false) || ! is_string($violationId) || $violationId === '') {
                throw new \RuntimeException('The hub did not return a violation ID.');
            }
        } catch (\Throwable $e) {
            report($e);

            return back()->withInput()->with(
                'error',
                'Recording could not be confirmed. Check the case’s Traffic violations list before submitting again.'
            );
        }

        CaseProgress::afterSave($cases, $caseId);
        Audit::log('Record violation', 'Traffic Enforcement', $violationId, $offenderName);

        return redirect()->route('police.violations.show', $violationId)
    ->with('success', "{$violationId} recorded against case {$caseId}. Add the outcome below.");
    }

public function addEvidence(Request $request, string $violationId): RedirectResponse
{
    $data = $request->validateWithBag('evidence', [
        'evidence_type' => ['required', Rule::in(self::EVIDENCE_TYPES)],
        'description' => ['nullable', 'string', 'max:500'],
        'file' => CaseController::FILE_RULE,
    ], [
        'file.max' => 'The file must be 20 MB or smaller.',
        'file.mimes' => 'Upload a photo (JPG, PNG, WebP) or a PDF.',
    ]);

    try {
        $hub = app(\App\Services\HubApiService::class);
        $evidenceId = null;
        // RoadSafe v2 — Only the legacy Hub reserves evidence IDs before upload.
        if (! $hub->procedureContract()) {
            $idResponse = $hub->query('pg', 'generate_violation_evidence_id');
            $evidenceId = $idResponse['rows'][0]['violation_evidence_id'] ?? null;

            if (! ($idResponse['ok'] ?? false) || ! is_string($evidenceId) || $evidenceId === '') {
                throw new \RuntimeException('The hub did not return an evidence ID.');
            }
        }

        $description = json_encode($data['description'] ?? null, JSON_THROW_ON_ERROR);
        $file = $request->file('file');
        $filename = ($evidenceId === null ? '' : $evidenceId.'-').Str::uuid().'.'.$file->extension();
        $path = $file->storeAs("violations/{$violationId}", $filename, 'local');

        if (! $path) {
            throw new \RuntimeException('The evidence file could not be stored.');
        }

        // RoadSafe v2 — The service omits the preallocated ID when PostgreSQL assigns it.
        $response = $hub->enforcementAction($request, 'record_violation_evidence', [
            'violation_evidence_id' => $evidenceId,
            'violation_id' => $violationId,
            'description_json' => $description,
            'file_path' => $path,
            'evidence_type' => $data['evidence_type'],
            'uploaded_at' => now()->toDateTimeString(),
            'check_violation_id' => $violationId,
        ]);

        if (! ($response['ok'] ?? false)) {
            throw new \RuntimeException('The hub did not confirm the evidence write.');
        }

        // RoadSafe v2 — Show the actual ID returned by PostgreSQL. An uncertain reply must not erase the upload.
        if ($hub->procedureContract()) {
            $evidenceId = $response['returned'] ?? null;
            if (! is_string($evidenceId) || trim($evidenceId) === '') {
                throw new \RuntimeException('Missing evidence ID after upload.');
            }
        }

        if (empty($response['returned'])) {
            Storage::disk('local')->delete($path);

            return back()->withInput()->with(
                'error',
                'No evidence was recorded. Check that the violation still exists.'
            );
        }
    } catch (\Throwable $e) {
        report($e);

        return back()->withInput()->with(
            'error',
            'The upload could not be confirmed. Check the evidence list before retrying. If you retry, select the file again.'
        );
    }

    return back()->with('success', "Evidence {$evidenceId} uploaded.");
}

public function evidenceFile(string $violationId, string $evidenceId): StreamedResponse
{
    try {
        $hub = app(\App\Services\HubApiService::class);
        $response = $hub->query('pg', 'violation_evidence_by_violation', [
            'violation_id' => $violationId,
        ]);

        if (! ($response['ok'] ?? false)) {
            throw new \RuntimeException('The hub could not load the evidence records.');
        }
    } catch (\Throwable $e) {
        report($e);

        abort(503, 'Evidence details are temporarily unavailable.');
    }

    $item = collect($response['rows'] ?? [])
        ->firstWhere('violation_evidence_id', $evidenceId);
    $path = $item['file_path'] ?? null;

    abort_if(! is_string($path) || $path === '', 404, 'Evidence record not found.');

    try {
        $disk = Storage::disk('local');
        $exists = $disk->exists($path);

        if ($exists) {
            $contentType = $disk->mimeType($path) ?: 'application/octet-stream';
            $stream = $disk->readStream($path);

            if (! is_resource($stream)) {
                throw new \RuntimeException('Could not open the evidence file.');
            }
        }
    } catch (\Throwable $e) {
        report($e);

        abort(503, 'The evidence file could not be read. Please try again later.');
    }

    abort_unless($exists, 404, 'Evidence file is not available on this server.');

    return response()->stream(static function () use ($stream): void {
        try {
            fpassthru($stream);
        } finally {
            fclose($stream);
        }
    }, 200, [
        'Content-Type' => $contentType,
        'Content-Disposition' => 'inline',
        'Cache-Control' => 'private, no-store',
    ]);
}

public function addOutcome(Request $request, string $violationId): RedirectResponse
{
    $data = $request->validateWithBag('outcome', [
        'outcome_type' => ['required', Rule::in(self::OUTCOME_TYPES)],
        'description' => ['nullable', 'string', 'max:500'],
    ]);

    try {
        $hub = app(\App\Services\HubApiService::class);

        // RoadSafe v2 — Bind the audit actor to the logged-in officer for outcomes too.
        $response = $hub->enforcementAction($request, 'record_enforcement_outcome', [
            'outcome_type' => $data['outcome_type'],
            'outcome_status' => self::OUTCOME_STATUS_STORED,
            'outcome_date' => now()->toDateTimeString(),
            'recorded_by_traffic_police_id' => $request->user()->user_id,
            'violation_id' => $violationId,
            'description_json' => json_encode(
                $data['description'] ?? null,
                JSON_THROW_ON_ERROR
            ),
            'check_violation_id' => $violationId,
        ]);
    } catch (\Throwable $e) {
        report($e);

        return back()->withInput()->with(
            'error',
            'Saving the outcome could not be confirmed. Check the outcome list before submitting again.'
        );
    }

    if (! ($response['ok'] ?? false) || empty($response['returned'])) {
        return back()->withInput()->with(
            'error',
            'No outcome was recorded. Check that the violation still exists.'
        );
    }

    Audit::log(
        'Record outcome',
        'Traffic Enforcement',
        $violationId,
        $data['outcome_type']
    );

    return back()->with('success', "Outcome recorded: {$data['outcome_type']}.");
}

    /** The catch-all offence type: its description must say what the offence was. */
    public const OTHERS = 'Others';

private function rules(Request $request): array
{
    $hub = app(\App\Services\HubApiService::class);
    $response = $hub->query('pg', 'violation_type_list');

    abort_unless(($response['ok'] ?? false), 502, 'Unable to retrieve violation types.');

    $types = collect($response['rows'] ?? []);
    $others = $types->firstWhere('violation_name', self::OTHERS)['violation_type_id'] ?? null;
    $typeIds = $types->pluck('violation_type_id')->all();

    return [
        'violation_type_id' => ['required', Rule::in($typeIds)],
        'description' => [
            Rule::requiredIf($others && $request->input('violation_type_id') === $others),
            'nullable',
            'string',
            'max:500'
        ],
    ];
}

    private const RULE_MESSAGES = ['description.required' => 'Describe the offence: it is required when the offence is Others.'];
}