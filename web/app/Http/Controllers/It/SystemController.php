<?php

namespace App\Http\Controllers\It;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Services\HubApiService;
use App\Models\User;
use App\Support\Databases;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * System audit trail: every sign-in, change and backup, stored in AUDIT_LOG.
 */
class SystemController extends Controller
{
    public function dashboard(Request $request, HubApiService $hub): View
{
    $period = $request->query('period', 'month');

    if (!in_array($period, ['day', 'week', 'month', 'year'], true)) {
        $period = 'month';
    }

    $days = match ($period) {
        'day' => 1,
        'week' => 7,
        'month' => 30,
        'year' => 365,
    };

    // User distribution from the User Management database
    
[$users, $userError] = Databases::attempt('users', function ($db) use ($days) {
    return [
        'total' => $db->table('USERS')
            ->whereNull('deleted_at')
            ->count(),

        'new' => $db->table('USERS')
            ->whereNull('deleted_at')
            ->where('created_at', '>=', now()->subDays($days))
            ->count(),

        'active' => $db->table('USERS')
            ->whereNull('deleted_at')
            ->where('account_status', 'Active')
            ->count(),

        'inactive' => $db->table('USERS')
            ->whereNull('deleted_at')
            ->where('account_status', 'Suspended')
            ->count(),

        'roles' => $db->table('USERS as u')
            ->join('ROLE as r', 'r.role_id', '=', 'u.role_id')
            ->whereNull('u.deleted_at')
            ->select('r.role_name', DB::raw('COUNT(*) as total'))
            ->groupBy('r.role_name')
            ->get(),
    ];
}, [
    'total' => 0,
    'new' => 0,
    'active' => 0,
    'inactive' => 0,
    'roles' => collect(),
]);


    // Accident report statistics
    try {
        $reportStats = $hub->query('mssql', 'dashboard_public_stats', [
            'days' => $days,
        ])['rows'][0] ?? [];

        $reportSummary = $hub->query('mssql', 'report_summary')['rows'] ?? [];

        $reportError = null;
    } catch (\Throwable $e) {
        report($e);
        $reportStats = [];
        $reportSummary = [];
        $reportError = 'Accident report statistics are currently unavailable.';
    }

    // Inspection statistics
    try {
        $inspectionSummary = $hub->query('pg2', 'report_summary')['rows'] ?? [];

        $inspectionSeverity = $hub->query(
            'pg2',
            'inspector_severity_summary'
        )['rows'] ?? [];

        $inspectionTrend = array_reverse(
            $hub->query('pg2', 'inspector_report_trend', [
                'period' => $period,
            ])['rows'] ?? []
        );

        $inspectionError = null;
    } catch (\Throwable $e) {
        report($e);
        $inspectionSummary = [];
        $inspectionSeverity = [];
        $inspectionTrend = [];
        $inspectionError = 'Inspection statistics are currently unavailable.';
    }

    // Recent audit activity
    [$recent, $auditError] = Databases::attempt('users', fn ($db) =>
        $this->query($db, ['q' => '', 'action' => ''])->limit(5)->get()
    );

   
// Account registration trend
$trendStart = match ($period) {
    'day' => now()->startOfDay(),
    'week' => now()->startOfWeek(),
    'month' => now()->startOfMonth(),
    'year' => now()->startOfYear(),
};

$trendFormat = match ($period) {
    'day' => '%H:00',
    'week', 'month' => '%Y-%m-%d',
    'year' => '%Y-%m',
};

[$registrationTrend, $trendError] = Databases::attempt('users', function ($db) use ($trendStart, $trendFormat) {
    return $db->table('USERS')
        ->selectRaw("DATE_FORMAT(created_at, '{$trendFormat}') as label")
        ->selectRaw('COUNT(*) as total')
        ->whereNull('deleted_at')
        ->where('created_at', '>=', $trendStart)
        ->groupBy('label')
        ->orderBy('label')
        ->get();
}, collect());

$chartData = [
    'registrations' => [
        'type' => 'line',
        'label' => 'New Accounts',
        'labels' => collect($registrationTrend)->pluck('label')->values()->all(),
        'values' => collect($registrationTrend)->pluck('total')->map(fn ($value) => (int) $value)->values()->all(),
    ],

    'users' => [
        'type' => 'doughnut',
        'label' => 'Registered Users',
        'labels' => collect($users['roles'] ?? [])->pluck('role_name')->values()->all(),
        'values' => collect($users['roles'] ?? [])->pluck('total')->map(fn ($value) => (int) $value)->values()->all(),
    ],
];


    return view('it.dashboard', compact(
        'period',
        'days',
        'users',
        'userError',
        'chartData',
        'reportStats',
        'reportSummary',
        'reportError',
        'inspectionSummary',
        'inspectionSeverity',
        'inspectionTrend',
        'inspectionError',
        'recent',
        'auditError'
    ));
}

    public function audit(Request $request): View
    {
        $filters = $this->filters($request);

        [$data, $error] = Databases::attempt('users', fn ($db) => [
            'entries' => $this->query($db, $filters)->paginate(25)->withQueryString(),
            'actions' => $db->table('AUDIT_LOG')->distinct()->orderBy('action')->pluck('action'),
        ]);

        return view('it.audit', compact('data', 'error', 'filters'));
    }

    /** The same entries as on screen, as a CSV file for Excel. */
    public function export(Request $request): StreamedResponse
{
    $filters = $this->filters($request);
    $rows = $this->query(DB::connection('users'), $filters)
        ->limit(10000)
        ->get();

    Audit::log(
        'Export audit trail',
        'Database Maintenance',
        null,
        $rows->count().' entries'
    );

    return response()->streamDownload(function () use ($rows) {
        $out = fopen('php://output', 'w');

        fputcsv($out, [
            'When',
            'User ID',
            'Name',
            'Role',
            'Action',
            'Details',
            'Record',
            'IP address'
        ]);

        foreach ($rows as $r) {
            fputcsv($out, [
                $r->created_at,
                $r->user_id,
                $r->full_name,
                $r->role_name,
                $r->action,
                $r->details,
                $r->record_id,
                $r->ip_address
            ]);
        }

        fclose($out);
    }, 'roadsafe-audit-'.now()->format('Ymd-His').'.csv', [
        'Content-Type' => 'text/csv'
    ]);
}

    private function filters(Request $request): array
    {
        return [
            'q' => trim((string) $request->query('q', '')),
            'action' => (string) $request->query('action', ''),
        ];
    }

    private function query(ConnectionInterface $db, array $filters)
{
    $query = $db->table('AUDIT_LOG as a')
        ->leftJoin('USERS as u', 'u.user_id', '=', 'a.user_id')
        ->leftJoin('ROLE as r', 'r.role_id', '=', 'u.role_id')
        ->select([
            'a.audit_id',
            'a.user_id',
            'a.action',
            'a.module',
            'a.record_id',
            'a.details',
            'a.ip_address',
            'a.created_at',
            'u.full_name',
            'r.role_name'
        ])
        ->orderByDesc('a.created_at')
        ->orderByDesc('a.audit_id');

    if ($filters['action'] !== '') {
        $query->where('a.action', $filters['action']);
    }

    if (($q = $filters['q']) !== '') {
        $query->where(function ($w) use ($q) {
            $w->where('u.full_name', 'like', "%{$q}%")
                ->orWhere('a.user_id', 'like', "%{$q}%")
                ->orWhere('a.record_id', 'like', "%{$q}%")
                ->orWhere('a.details', 'like', "%{$q}%")
                ->orWhere('a.action', 'like', "%{$q}%");
        });
    }

    return $query;
}
}
