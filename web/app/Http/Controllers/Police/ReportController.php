<?php

namespace App\Http\Controllers\Police;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Databases;
use App\Support\NextId;
use App\Support\People;
use App\Services\HubApiService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Traffic police review of public reports (DFD: Report Verification Details, then 3.0 Accident Case Management).
 */
class ReportController extends Controller
{
    public const STATUSES = ['Pending', 'Verified', 'Rejected'];
    public const CASE_OPEN = 'CST0001';

    
public function index(Request $request, HubApiService $hub): View
{
    $status = in_array($request->query('status'), [...self::STATUSES, 'All'], true)
        ? $request->query('status')
        : 'Pending';

    $search = trim((string) $request->query('q', ''));

    $perPage = 15;
    $currentPage = LengthAwarePaginator::resolveCurrentPage();

    try {
        $result = $status === 'All'
            ? $hub->query('mssql', 'accident_report_list')
            : $hub->query('mssql', 'accident_reports_by_status', [
                'status' => $status,
            ]);

        $rows = collect($result['rows'] ?? [])
            ->map(fn ($row) => (object) $row);

        if ($search !== '') {
            $term = strtolower($search);

            $rows = $rows->filter(function ($report) use ($term) {
                return str_contains(strtolower((string) $report->report_id), $term)
                    || str_contains(strtolower((string) $report->location_description), $term)
                    || str_contains(strtolower((string) $report->reporter_name), $term);
            });
        }

        $rows = $status === 'Pending'
            ? $rows->sortBy('date_submitted')->values()
            : $rows->sortByDesc('date_submitted')->values();

        $total = $rows->count();

        $reports = new LengthAwarePaginator(
            $rows->forPage($currentPage, $perPage)->values(),
            $total,
            $perPage,
            $currentPage,
            [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
                'query' => $request->query(),
            ]
        );

        $error = null;

    } catch (Throwable $e) {
        report($e);

        $reports = new LengthAwarePaginator(
            collect(),
            0,
            $perPage,
            $currentPage
        );

        $error = 'Accident reports cannot be loaded right now. Please try again.';
    }

    return view('police.reports.index', compact(
        'reports',
        'error',
        'status',
        'search'
    ));
}


    public function show(string $reportId, HubApiService $hub): View
    {
        try {
    $reportResponse = $hub->query('mssql', 'accident_report_detail', [
        'report_id' => $reportId,
    ]);

    $reportRow = $reportResponse['rows'][0] ?? null;
    $report = $reportRow ? (object) $reportRow : null;

} catch (Throwable $e) {
    report($e);
    abort(503, 'Accident report details are temporarily unavailable.');
}

abort_if(! $report, 404, "Report {$reportId} does not exist.");

        [$evidence, $evidenceError] = Databases::attempt('cases', fn ($db) => $db->table('CASE_EVIDENCE')
            ->where('report_id', $reportId)->where('evidence_stage', 'Report')->orderBy('upload_date')->get(), collect());

        [$case, $caseError] = $report->case_id
            ? Databases::attempt('cases', fn ($db) => $db->table('ACCIDENT_CASE as c')
                ->join('CASE_STATUS_LOOKUP as s', 's.case_status_id', '=', 'c.case_status_id')
                ->where('c.case_id', $report->case_id)->first(['c.*', 's.case_status_name']))
            : [null, null];

        // The reporter's account (User DB) for the IC number, which officers recognise more easily than an internal ID.
        [$reporterAccount] = Databases::attempt('users', fn ($db) => $db->table('USERS')
            ->where('user_id', $report->user_id)->first(['full_name', 'user_id']));

        return view('police.reports.show', compact('report', 'evidence', 'evidenceError', 'case', 'caseError', 'reporterAccount'));
    }

    /**
     * Verify a report and open its case. This writes to two servers:
     * the case and assignment in MySQL (Case DB), the verification in SQL Server (Report DB).
     * Both transactions stay open until every write has succeeded, then commit together.
     */
public function verify(Request $request, string $reportId, HubApiService $hub): RedirectResponse
{
    $data = $request->validate(['case_name' => ['required', 'string', 'max:200']]);

    try {
        $response = $hub->query('mssql', 'accident_report_detail', [
            'report_id' => $reportId,
        ]);
        
        $rows = $response['rows'] ?? [];

    if (count($rows) > 1) {
         return back()->with(
        'error',
        'This report has more than one location record. Ask the RoadSafe IT officer to check it.'
         );
    }

$report = $rows[0] ?? null;

        if (! $report || empty($report['location_id'])) {
            return back()->with('error', 'This report or its pinned location could not be found.');
        }

        if ($report['status'] === 'Verified' && ! empty($report['case_id'])
            && DB::connection('cases')->table('ACCIDENT_CASE')->where('case_id', $report['case_id'])->exists()) {
            return redirect()->route('police.cases.show', $report['case_id']);
        }

        if ($report['status'] !== 'Pending') {
            return back()->with('error', 'This report is no longer awaiting verification.');
        }

        $caseId = $this->prepareVerifiedCase(
            $reportId,
            $report['location_id'],
            $data['case_name'],
            $request->user()->user_id
        );

        $result = $hub->postAction('mssql', 'verify_public_report', [
            'report_id' => $reportId,
            'case_id' => $caseId,
            'location_id' => $report['location_id'],
        ]);

        if (! in_array($result['returned'] ?? null, ['verified', 'already_verified'], true)) {
            return back()->with('error', 'The report status or location changed. Contact the RoadSafe IT officer to check its case.');
        }
    } catch (\Illuminate\Database\QueryException $e) {
    report($e);

    $message = match ($e->errorInfo[2] ?? null) {
        'Report evidence must have a report ID.',
        'Investigation evidence must have a case ID.' =>
            'The case could not be prepared because an evidence record has a missing link. Ask the RoadSafe IT officer to check the report evidence.',

        'A closed case must have a closure date.',
        'Only a closed case can have a closure date.',
        'The case update date cannot be earlier than its creation date.',
        'The case closure date cannot be earlier than its creation date.' =>
            'The case could not be prepared because its status and dates are inconsistent. Ask the RoadSafe IT officer to check the case.',

        'Multiple cases already use this report location.',
        'Evidence from this report is already linked to a different case.' =>
            'This report has a conflicting case or evidence link. Ask the RoadSafe IT officer to check it before retrying.',

        default =>
            'Verification could not be confirmed. Reload the report and check its status before retrying.',
    };

    return back()->withInput()->with('error', $message);
    
    } catch (Throwable $e) {
        report($e);

        return back()->with('error', 'Verification could not be confirmed. Reload the report and retry if it is still Pending.');
    }

    if ($result['returned'] === 'verified') {
        Audit::log('Verify report', 'Accident Reporting', $reportId, "Opened case {$caseId}");
        Audit::log('Open case', 'Accident Case', $caseId, "Verified report {$reportId}");
    }

    return redirect()->route('police.cases.show', $caseId)
        ->with('success', "{$reportId} verified. Case {$caseId} is open.");
}

private function prepareVerifiedCase(
    string $reportId,
    string $locationId,
    string $caseName,
    string $officer
): string {
    $cases = DB::connection('cases');

    $proposedCaseId = NextId::for($cases, 'ACCIDENT_CASE', 'case_id', 'CAS');
    $proposedAssignmentId = NextId::for(
        $cases,
        'CASE_ASSIGNMENT',
        'case_assignment_id',
        'ASG'
    );

    $result = $cases->selectOne(
        'CALL sp_open_case_from_verified_report(?, ?, ?, ?, ?, ?)',
        [
            $reportId,
            $locationId,
            $proposedCaseId,
            $caseName,
            $proposedAssignmentId,
            $officer,
        ],
        false // Use the write connection because the procedure saves data.
    );

    $caseId = $result->case_id ?? null;

    if (! is_string($caseId) || $caseId === '') {
        throw new \RuntimeException('The procedure did not confirm the case ID.');
    }

    return $caseId;
}

    public function reject(Request $request, string $reportId): RedirectResponse
    {
        $reports = DB::connection('reports');
        abort_unless($reports->table('ACCIDENT_REPORT')->where('report_id', $reportId)->exists(), 404);

        try {
            $result = $reports->transaction(function ($db) use ($reportId) {
                $report = $db->table('ACCIDENT_REPORT')->where('report_id', $reportId)->lockForUpdate()->first();
                if ($report->status !== 'Pending') {
                    return $report->status;
                }

                $verifyId = NextId::for($db, 'ACCIDENT_VERIFY', 'verify_id', 'VER');
                $db->table('ACCIDENT_VERIFY')->insert([
                    'verify_id' => $verifyId,
                    'verification_status' => 'Rejected',
                    'verification_date' => now(),
                    'case_id' => null,
                ]);
                $db->table('ACCIDENT_REPORT')->where('report_id', $reportId)->update(['status' => 'Rejected', 'verify_id' => $verifyId]);

                return 'done';
            });
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'The report was not rejected because the Accident Report database did not respond. Try again.');
        }

        if ($result !== 'done') {
            return back()->with('error', "{$reportId} was already {$result} by another officer.");
        }

        Audit::log('Reject report', 'Accident Reporting', $reportId, 'No case opened');

        return redirect()->route('police.reports.index')->with('success', "{$reportId} rejected. No case was opened.");
    }

    /** Evidence files are kept outside the public folder; only signed-in police can open them. */
   public function evidence(string $evidenceId): StreamedResponse
{
    $db = DB::connection('cases');

    $item = $db->table('CASE_EVIDENCE')
        ->where('evidence_id', $evidenceId)
        ->first();

    abort_unless($item, 404);

    // Investigation and closure evidence require case access.
    if ($item->evidence_stage !== 'Report') {

        $assigned = $db->table('CASE_ASSIGNMENT')
            ->where('case_id', $item->case_id)
            ->where('officer_id', auth()->id())
            ->whereIn('assignment_status', [
                'Active',
                'Completed',
            ])
            ->exists();

        abort_unless(
            $assigned,
            403,
            'You are not assigned to this case.'
        );
    }

    abort_unless(
        Storage::disk('local')->exists($item->file_path),
        404,
        'This evidence file is not on this server.'
    );

    return Storage::disk('local')->response($item->file_path);
}
}
