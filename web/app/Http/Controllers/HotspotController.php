<?php

namespace App\Http\Controllers;

use App\Support\Databases;
use Illuminate\Http\Request;
use App\Services\HubApiService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * The Melaka hotspot map. Risk zones come from the AI model's output (HOTSPOT_PREDICTION, Case DB);
 * staff also see accidents (SQL Server) and open hazards (Inspection DB), plus their own planned work:
 * police see patrols (Enforcement DB), road inspectors see scheduled inspections (Inspection DB).
 * The same map sits on each portal's dashboard; the full-size page is linked from there.
 */
class HotspotController extends Controller
{
    /** The model predicts the chance of another accident within this many days. */
    public const WINDOW_DAYS = 30;

    /** Guest page: risk zones only. Individual reports are not shown to the public. */
    public function public(): View
    {
        return view('hotspots.public', self::publicMap());
    }

    /** Full-size staff map for police and road inspectors, with switchable layers. */
    public function portal(Request $request, HubApiService $hub): View
    {
        $map = self::staffMap($request->user()->roleKey(), $hub);

        return view('hotspots.portal', $map + ['map' => $map]);
    }

    /** Zones and their markers, for the guest page and the public dashboard. */
    public static function publicMap(): array
    {
        [$zones, $zonesError] = self::zones();

        return ['zones' => $zones, 'zonesError' => $zonesError, 'mapData' => ['zones' => self::zoneMarkers($zones)]];
    }

    /** Zones plus the staff layers. $role is 'police' or 'inspector'. */
    public static function staffMap(string $role, HubApiService $hub): array
    {
        [$zones, $zonesError] = self::zones();

        try {
    $accidentResponse = $hub->query('mssql', 'dashboard_verified_accidents');

    $accidents = collect($accidentResponse['rows'] ?? [])
        ->map(fn ($row) => (object) $row);

    $accidentsError = null;
} catch (\Throwable $e) {
    $accidents = collect();
    $accidentsError = $e->getMessage();
}
        // Hazards with a repair still open (PostgreSQL: lowercase table names).
        try {
    $hazardResponse = $hub->query('pg2', 'dashboard_open_hazards');

    $hazards = collect($hazardResponse['rows'] ?? [])
        ->map(fn ($row) => (object) $row);

    $hazardsError = null;
} catch (\Throwable $e) {
    $hazards = collect();
    $hazardsError = $e->getMessage();
}
        if ($role === 'inspector') {
    [$planned, $plannedError, $unplotted] = self::scheduledInspections($hub);
} else {
    [$planned, $plannedError] = self::plannedPatrols($hub);
    $unplotted = 0;
}
        $plannedLabel = $role === 'inspector' ? 'Scheduled inspections' : 'Planned patrols';

        return [
            'zones' => $zones,
            'zonesError' => $zonesError,
            'plannedLabel' => $plannedLabel,
            'unplotted' => $unplotted,
            'layerErrors' => array_filter([
                'Accidents' => $accidentsError,
                'Open hazards' => $hazardsError,
                $plannedLabel => $plannedError,
            ]),
            'mapData' => [
                'zones' => self::zoneMarkers($zones),
                'plannedLabel' => $plannedLabel,
                'accidents' => $accidents->map(fn ($a) => [
                    'lat' => (float) $a->latitude, 'lng' => (float) $a->longitude,
                    'title' => "{$a->report_id}: {$a->report_type}",
                    'detail' => $a->location_description.', '.Carbon::parse($a->date_submitted)->format('j M Y'),
                ])->values(),
                'hazards' => $hazards->map(fn ($h) => [
                    'lat' => (float) $h->latitude, 'lng' => (float) $h->longitude,
                    'title' => "{$h->hazard_id}: {$h->hazard_type}",
                    'detail' => "{$h->severity_level} severity, repair not finished",
                ])->values(),
                'planned' => $planned->values(),
            ],
        ];
    }

    private static function plannedPatrols(HubApiService $hub): array
    {
        try {
    $patrolResponse = $hub->query('pg', 'dashboard_planned_patrols');

    $patrols = collect($patrolResponse['rows'] ?? [])
        ->map(fn ($row) => (object) $row);

    $error = null;
} catch (\Throwable $e) {
    $patrols = collect();
    $error = $e->getMessage();
}
        return [$patrols->map(fn ($p) => [
            'lat' => (float) $p->latitude, 'lng' => (float) $p->longitude,
            'title' => "{$p->activity_id}: {$p->activity_name}",
            'detail' => $p->status.', '.Carbon::parse($p->start_time)->format('D j M, g:i a'),
        ]), $error];
    }

    /**
     * Scheduled and in-progress inspections. A schedule stores only a road name, so the pin comes from the
     * accident behind its case (Case DB, then the report's coordinates in SQL Server). Routine inspections
     * have no case and so no point; the count of those is returned so the page can say so.
     */
    private static function scheduledInspections(HubApiService $hub): array
    {
        try {
    $scheduleResponse = $hub->query('pg2', 'dashboard_scheduled_inspections');

    $schedules = collect($scheduleResponse['rows'] ?? [])
        ->map(fn ($row) => (object) $row);

    $error = null;
} catch (\Throwable $e) {
    $schedules = collect();
    $error = $e->getMessage();
}

        $caseIds = $schedules->pluck('case_id')->filter()->unique();
        [$locations] = $caseIds->isEmpty() ? [collect()] : Databases::attempt('cases', fn ($db) => $db->table('ACCIDENT_CASE')
            ->whereIn('case_id', $caseIds)->pluck('location_id', 'case_id'), collect());
        if ($locations->isEmpty()) {
    $points = collect();
} else {
    try {
        $locationResponse = $hub->query('mssql', 'dashboard_accident_locations');

        $points = collect($locationResponse['rows'] ?? [])
            ->map(fn ($row) => (object) $row)
            ->keyBy('location_id')
            ->only($locations->values()->all());
    } catch (\Throwable $e) {
        $points = collect();
    }
}

        $plotted = $schedules->map(function ($s) use ($locations, $points) {
            $point = $points[$locations[$s->case_id] ?? ''] ?? null;

            return $point ? [
                'lat' => (float) $point->latitude, 'lng' => (float) $point->longitude,
                'title' => "{$s->schedule_id}: {$s->location_area}",
                'detail' => $s->status.', '.Carbon::parse($s->inspection_date)->format('D j M, g:i a').", for case {$s->case_id}",
            ] : null;
        })->filter();

        return [$plotted, $error, $schedules->count() - $plotted->count()];
    }

    /** The latest model run, highest risk first. */
    private static function zones(): array
    {
        return Databases::attempt('cases', fn ($db) => $db->table('HOTSPOT_PREDICTION')
            ->where('window_days', self::WINDOW_DAYS)
            ->where('generated_at', $db->table('HOTSPOT_PREDICTION')->where('window_days', self::WINDOW_DAYS)->max('generated_at'))
            ->orderByDesc('risk_score')
            ->get(), collect());
    }

    private static function zoneMarkers(Collection $zones): Collection
    {
        return $zones->map(fn ($z) => [
            'lat' => (float) $z->centre_latitude, 'lng' => (float) $z->centre_longitude,
            'radius' => (int) $z->radius_m, 'level' => $z->risk_level,
            'title' => $z->zone_label,
            'detail' => round($z->risk_score * 100).'% chance of another accident within '.$z->window_days.' days ('.$z->risk_level.')',
        ])->values();
    }
}
