<?php

namespace App\Http\Controllers;

use App\Support\Audit;
use App\Support\Databases;
use App\Support\NextId;
use App\Services\HubApiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Accident reports from the public (DFD process 2.0, Road Accident Reporting).
 */
class ReportController extends Controller
{
    public const TYPES = [
        'Vehicle collision', 'Motorcycle skid', 'Single vehicle crash', 'Pedestrian knocked down', 'Multi-vehicle collision', 'Others',
    ];

    /** Rough bounding box of Melaka state, to catch a pin dropped in the wrong place. */
    public const BOUNDS = ['lat' => [2.0, 2.6], 'lng' => [101.95, 102.65]];

    public const EVIDENCE_PHOTO = 'EVT0001';
    public const EVIDENCE_VIDEO = 'EVT0007';
    public const MAX_FILES = 3;

    public function create(Request $request): View
    {
        return view('reports.create', [
            'user' => $request->user(),
            'types' => self::TYPES,
            'districts' => HomeController::DISTRICTS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $others = $request->input('report_type') === 'Others';
        $data = $request->validate([
            'report_type' => ['required', Rule::in(self::TYPES)],
            'road' => ['required', 'string', 'min:3', 'max:150'],
            'district' => ['required', Rule::in(HomeController::DISTRICTS)],
            'latitude' => ['required', 'numeric', 'between:'.implode(',', self::BOUNDS['lat'])],
            'longitude' => ['required', 'numeric', 'between:'.implode(',', self::BOUNDS['lng'])],
            // "Others" needs a fuller description, since the type alone says nothing.
            'statement' => ['required', 'string', $others ? 'min:40' : 'min:20', 'max:2000'],
            'media' => ['nullable', 'array', 'max:'.self::MAX_FILES],
            'media.*' => ['file', 'mimes:jpg,jpeg,png,webp,mp4,mov,webm', 'max:51200'],
        ], [
            'report_type.required' => 'Choose the type of accident.',
            'road.required' => 'Enter the road where it happened.',
            'district.required' => 'Choose the district.',
            'statement.required' => 'Describe what happened.',
            'latitude.required' => 'Tap the map where the accident happened, or use your current location.',
            'longitude.required' => 'Tap the map where the accident happened, or use your current location.',
            'latitude.between' => 'That point is outside Melaka. Move the pin on the map.',
            'longitude.between' => 'That point is outside Melaka. Move the pin on the map.',
            'statement.min' => $others
                ? 'For "Others", describe what happened in at least 40 characters.'
                : 'Describe what happened in at least 20 characters.',
            'media.max' => 'Attach up to '.self::MAX_FILES.' photos or videos.',
            'media.*.mimes' => 'Photos must be JPG, PNG or WebP; videos must be MP4, MOV or WebM.',
            'media.*.max' => 'Each photo or video must be 50 MB or smaller.',
        ]);

        // The reporter is the signed-in account.
        
$user = $request->user();
$hub = app(HubApiService::class);
$storedPaths = [];
$reportId = null;
$now = now();

try {
    // Get the next report ID from SQL Server through FastAPI.
    $reportResponse = $hub->query('mssql', 'next_public_report_id');

    $reportId = $reportResponse['rows'][0]['report_id'] ?? null;

    // Get the next location ID.
    $locationResponse = $hub->query('mssql', 'next_public_location_id');

    $locationId = $locationResponse['rows'][0]['location_id'] ?? null;

    if (!$reportId || !$locationId) {
        throw new \RuntimeException('Unable to generate report or location ID.');
    }

    // Insert the report and location through FastAPI.
    $hub->postAction('mssql', 'submit_public_accident_report', [
        'report_id' => $reportId,
        'reporter_name' => $user->full_name,
        'report_type' => $data['report_type'],
        'date_submitted' => $now->format('Y-m-d H:i:s'),
        'reporter_contact' => $user->phone_number ?? $user->email,
        'statement' => $data['statement'],
        'latitude' => round($data['latitude'], 7),
        'longitude' => round($data['longitude'], 7),
        'user_id' => $user->user_id,
        'location_id' => $locationId,
        'location_description' => trim($data['road']).', '.$data['district'],
        'location_report_id' => $reportId,
    ]);

    // Keep photo/video records in the MySQL Case database.
    $files = $request->file('media', []);

    if ($files) {
        DB::connection('cases')->transaction(function ($cases) use ($files, $reportId, $now, &$storedPaths) {
            foreach (array_values($files) as $i => $file) {
                $isVideo = str_starts_with((string) $file->getMimeType(), 'video/');
                $name = ($isVideo ? 'video-' : 'photo-').($i + 1).'.'.$file->extension();

                $path = $file->storeAs("evidence/{$reportId}", $name, 'local');
                $storedPaths[] = $path;

                $cases->table('CASE_EVIDENCE')->insert([
                    'evidence_id' => NextId::for($cases, 'CASE_EVIDENCE', 'evidence_id', 'EVD'),
                    'file_path' => $path,
                    'description' => $isVideo ? 'Video from reporter' : 'Photo from reporter',
                    'upload_date' => $now,
                    'evidence_stage' => 'Report',
                    'report_id' => $reportId,
                    'case_id' => null,
                    'officer_id' => null,
                    'evidence_type_id' => $isVideo ? self::EVIDENCE_VIDEO : self::EVIDENCE_PHOTO,
                ]);
            }
        });
    }

} catch (Throwable $e) {
    Storage::disk('local')->delete($storedPaths);
    report($e);

    return back()->withInput()->with('error',
        'Your report could not be saved because a RoadSafe database did not respond. Please try again.');
}

Audit::log(
    'Send report',
    'Accident Reporting',
    $reportId,
    $data['report_type'].' at '.trim($data['road'])
);

        return redirect()->route('reports.show', $reportId)
            ->with('success', "Report {$reportId} sent. Traffic police will review it, and its status will change here.");
    }

    /**
     * Public dashboard: how a report moves through RoadSafe, the person's own reports at a glance,
     * and the state-wide numbers that used to sit on the home page.
     */
   
public function dashboard(Request $request): View
{
    $hub = app(HubApiService::class);
    $userId = $request->user()->user_id;

    $stats = [
        'received' => 0,
        'verified' => 0,
        'pending' => 0,
        'districts' => [],
        'mine' => collect(),
    ];

    $statsError = null;

    try {
        // Overall dashboard statistics
        $summaryResponse = $hub->query('mssql', 'dashboard_public_stats', [
            'days' => 30,
        ]);

        abort_unless(
            $summaryResponse['ok'] ?? false,
            502,
            'Unable to retrieve public dashboard statistics.'
        );

        $summary = collect($summaryResponse['rows'] ?? [])->first() ?? [];

        $stats['received'] = (int) ($summary['received'] ?? 0);
        $stats['verified'] = (int) ($summary['verified'] ?? 0);
        $stats['pending'] = (int) ($summary['pending'] ?? 0);

        // Verified accident reports grouped by district
        foreach (HomeController::DISTRICTS as $district) {
            $districtResponse = $hub->query('mssql', 'dashboard_public_district_count', [
                'district_pattern' => '%'.$district,
            ]);

            abort_unless(
                $districtResponse['ok'] ?? false,
                502,
                'Unable to retrieve district statistics.'
            );

            $districtRow = collect($districtResponse['rows'] ?? [])->first() ?? [];

            $stats['districts'][$district] = (int) ($districtRow['total'] ?? 0);
        }

        // Reports belonging to the logged-in user
        $mineResponse = $hub->query('mssql', 'dashboard_my_report_counts', [
            'user_id' => $userId,
        ]);

        abort_unless(
            $mineResponse['ok'] ?? false,
            502,
            'Unable to retrieve your report statistics.'
        );

        $stats['mine'] = collect($mineResponse['rows'] ?? [])
            ->mapWithKeys(fn ($row) => [
                $row['status'] => (int) $row['total'],
            ]);

    } catch (\Throwable $e) {
        $statsError = $e->getMessage();
        report($e);
    }

    // Keep the existing dashboard view and hotspot map.
    return view('reports.dashboard', [
        'stats' => $stats,
        'statsError' => $statsError,
        'map' => HotspotController::publicMap(),
    ]);
}

    /** One of the person's own reports, read-only: what they sent and how far it has gone. */
   public function show(Request $request, string $reportId): View
{
    $hub = app(HubApiService::class);

    $response = $hub->query('mssql', 'accident_report_detail', [
        'report_id' => $reportId,
    ]);

    abort_unless($response['ok'] ?? false, 502, 'Unable to retrieve report details.');

    $report = collect($response['rows'] ?? [])
        ->map(fn ($row) => (object) $row)
        ->first();

    abort_if(
        ! $report || $report->user_id != $request->user()->user_id,
        404,
        "You have no report {$reportId}."
    );

    // Retrieve uploaded evidence from MySQL.
    [$media, $mediaError] = Databases::attempt('cases', fn ($db) => $db->table('CASE_EVIDENCE')
        ->where('report_id', $reportId)
        ->where('evidence_stage', 'Report')
        ->orderBy('upload_date')
        ->get(), collect());

    // Retrieve case progress from MySQL.
    [$case] = $report->case_id
        ? Databases::attempt('cases', fn ($db) => $db->table('ACCIDENT_CASE as c')
            ->join('CASE_STATUS_LOOKUP as s', 's.case_status_id', '=', 'c.case_status_id')
            ->where('c.case_id', $report->case_id)
            ->first(['c.case_id', 's.case_status_name', 'c.updated_date']))
        : [null];

    return view('reports.show', compact('report', 'media', 'mediaError', 'case'));
}

    /** A photo or video the person attached to their own report. */
    public function media(Request $request, string $evidenceId): StreamedResponse
{
    // Get evidence information from the MySQL Case database.
    $item = DB::connection('cases')
        ->table('CASE_EVIDENCE')
        ->where('evidence_id', $evidenceId)
        ->where('evidence_stage', 'Report')
        ->first();

    abort_unless($item, 404);

    // Check report ownership through FastAPI.
    $response = app(HubApiService::class)->query(
        'mssql',
        'accident_report_detail',
        ['report_id' => $item->report_id]
    );

    abort_unless($response['ok'] ?? false, 502);

    $report = collect($response['rows'] ?? [])->first();

    abort_unless(
        $report && $report['user_id'] == $request->user()->user_id,
        404
    );

    // Serve the uploaded file from Laravel storage.
    abort_unless(Storage::disk('local')->exists($item->file_path), 404);

    return Storage::disk('local')->response($item->file_path);
}

   public function mine(Request $request): View
{
    $hub = app(HubApiService::class);
    $userId = $request->user()->user_id;

    $reports = collect();
    $error = null;

    try {
        $response = $hub->query('mssql', 'my_accident_reports', [
            'user_id' => $userId,
        ]);

        if (! ($response['ok'] ?? false)) {
            throw new \RuntimeException('Unable to retrieve your accident reports.');
        }

        $reports = collect($response['rows'] ?? [])
            ->map(fn ($row) =>(object) $row);

    } catch (Throwable $e) {
        $error = 'Accident reports could not be loaded. Please try again.';
        report($e);
    }

    // Case progress remains in the MySQL Case database.
    $caseIds = $reports->pluck('case_id')->filter()->unique()->values();

    [$cases, $caseError] = $caseIds->isEmpty()
        ? [collect(), null]
        : Databases::attempt('cases', fn ($db) => $db->table('ACCIDENT_CASE as c')
            ->join('CASE_STATUS_LOOKUP as s', 's.case_status_id', '=', 'c.case_status_id')
            ->whereIn('c.case_id', $caseIds)
            ->get(['c.case_id', 's.case_status_name', 'c.updated_date'])
            ->keyBy('case_id'), collect());

    return view('reports.mine', compact('reports', 'error', 'cases', 'caseError'));
}

}
