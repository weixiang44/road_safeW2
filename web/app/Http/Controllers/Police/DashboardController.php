<?php

namespace App\Http\Controllers\Police;

use App\Http\Controllers\Controller;
use App\Support\Databases;
use App\Support\People;
use App\Http\Controllers\HotspotController;
use Illuminate\Http\Request;
use Illuminate\View\View;
use App\Services\HubApiService;

/**
 * Traffic police home: the hotspot map, accidents by type and upcoming enforcement. Each panel reads a different member's database,
 * so one database being offline only blanks its own panel.
 */
class DashboardController extends Controller
{
    public const CASE_CLOSED = 'CST0004';

    public function __invoke(Request $request, HubApiService $hub): View
    {
        $officer = $request->user()->user_id;

        try {
    $pendingResponse = $hub->query('mssql', 'dashboard_pending_reports');
    $verifiedResponse = $hub->query('mssql', 'dashboard_verified_by_type');

    $pendingRows = collect($pendingResponse['rows'] ?? []);
    $verifiedRows = collect($verifiedResponse['rows'] ?? []);

    $reports = [
        'pending' => (int) ($pendingRows->first()['total'] ?? 0),
        'byType' => $verifiedRows->pluck('total', 'report_type')
            ->map(fn ($total) => (int) $total),
    ];

    $reportsError = null;
} catch (\Throwable $e) {
    $reports = [
        'pending' => 0,
        'byType' => collect(),
    ];

    $reportsError = $e->getMessage();
}

        // Only the officer's own cases: other officers' cases are not open to them.
        [$cases, $casesError] = Databases::attempt('cases', function ($db) use ($officer) {
            $mine = fn () => $db->table('ACCIDENT_CASE')->whereIn('case_id', $db->table('CASE_ASSIGNMENT')
                ->where('officer_id', $officer)->where('assignment_status', 'Active')->select('case_id'));

            return ['open' => $mine()->where('case_status_id', '<>', self::CASE_CLOSED)->count()];
        });

        try {
    $patrolResponse = $hub->query('pg', 'dashboard_planned_patrols');

    $patrols = collect($patrolResponse['rows'] ?? []);
    $patrolsError = null;
} catch (\Throwable $e) {
    $patrols = collect();
    $patrolsError = $e->getMessage();
}

        $patrolCount = $patrols->count();
        $patrols = $patrols->take(4);
        $planners = People::names($patrols->pluck('assigned_by_traffic_police_id'));
        $map = HotspotController::staffMap('police', $hub);

        return view('police.dashboard', compact(
            'reports', 'reportsError', 'cases', 'casesError', 'patrols', 'patrolCount', 'patrolsError', 'planners', 'map',
        ));
    }
}
