<?php

namespace App\Http\Controllers\Inspector;

use App\Http\Controllers\Controller;
use App\Http\Controllers\HotspotController;
use Illuminate\Http\Request;
use Illuminate\View\View;
use App\Services\HubApiService;

/**
 * Road inspector home (DFD 4.0 Road Inspection): critical hazards, the inspector's own upcoming
 * inspections, open hazards by type and severity, and the hotspot map with scheduled inspections.
 */
class DashboardController extends Controller
{
    public const SEVERITIES = ['Critical', 'High', 'Medium', 'Low'];

    public function __invoke(Request $request, HubApiService $hub): View
    {
        $me = $request->user()->user_id;


try {
    // Get open hazards from the Inspection database through FastAPI Hub.
    $hazardResponse = $hub->query('pg2', 'dashboard_open_hazards');
    $open = collect($hazardResponse['rows'] ?? []);

    $byType = $open->groupBy('hazard_type')
        ->map(fn ($rows) => $rows->groupBy('severity_level')
            ->map(fn ($severityRows) => $severityRows->count())
            ->all())
        ->sortByDesc(fn ($bySeverity) => array_sum($bySeverity))
        ->all();

    // Count critical hazards.
    $critical = $open->where('severity_level', 'Critical')->count();

    // Get inspection schedules through FastAPI Hub.
   $scheduleResponse = $hub->query('pg2', 'dashboard_inspector_schedule_counts');
$schedules = collect($scheduleResponse['rows'] ?? []);

$upcoming = $schedules
    ->where('inspector_id', $me)
    ->sum('total');

    $data = [
        'critical' => $critical,
        'upcoming' => $upcoming,
        'byType' => $byType,
    ];

    $error = null;

} catch (\Throwable $e) {
    $data = [
        'critical' => 0,
        'upcoming' => 0,
        'byType' => [],
    ];

    $error = $e->getMessage();
}
        return view('inspector.dashboard', ['data' => $data, 'error' => $error, 'map' => HotspotController::staffMap('inspector', $hub)]);
    }
}
