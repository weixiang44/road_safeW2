<?php

namespace App\Http\Controllers\Police;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\CaseWorkbook;
use App\Support\People;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CaseAnalysisController extends Controller
{
    public function index(Request $request)
    {
        return response()->view('police.analysis', $this->report($request))
            ->header('Cache-Control', 'private, no-store');
    }

    public function excel(Request $request)
    {
        $data = $this->report($request);
        $file = CaseWorkbook::make($data);
        Audit::log('Export case analysis', 'Accident Case', null, $data['period']);

        return response()->download($file, 'case-analysis-'.$data['month'].'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend(true);
    }

    private function report(Request $request): array
    {
        return DB::connection('cases')->transaction(fn () => $this->calculate($request));
    }

    private function calculate(Request $request): array
    {
        $now = CarbonImmutable::now();
        $input = $request->validate([
            'month' => ['sometimes', 'date_format:Y-m'],
            'days' => ['sometimes', 'integer', Rule::in([14, 30, 60, 90])],
        ]);
        $month = $input['month'] ?? $now->format('Y-m');
        abort_if($month > $now->format('Y-m') || $month < '1001-01', 422);
        $days = (int) ($input['days'] ?? 30);
        $end = CarbonImmutable::parse($month.'-01')->addMonth();
        $start = $end->subMonths(6);
        $period = $start->format('M Y').' – '.$end->subDay()->format('M Y');
        $author = $request->user()->full_name;
        $db = DB::connection('cases');

        // A case counts once per event. Never join team rows into these totals.
        $trend = [];
        for ($i = 0; $i < 6; $i++) {
            $trend[$start->addMonths($i)->format('M Y')] = ['Opened' => 0, 'Closed' => 0];
        }
        $statuses = $db->table('CASE_STATUS_LOOKUP')->orderBy('case_status_id')
            ->pluck('case_status_name', 'case_status_id');
        $status = array_fill_keys($statuses->values()->all(), 0);
        $age = $resolution = ['0–7 days' => 0, '8–14 days' => 0, '15–30 days' => 0,
            '31–60 days' => 0, '61+ days' => 0];
        $band = static fn ($n) => match (true) {
            $n < 8 => '0–7 days', $n < 15 => '8–14 days', $n < 31 => '15–30 days',
            $n < 61 => '31–60 days', default => '61+ days',
        };
        $review = $active = $seconds = $invalid = 0;

        foreach ($db->table('ACCIDENT_CASE')->select('created_date', 'closed_date', 'case_status_id')->cursor() as $row) {
            $created = CarbonImmutable::parse($row->created_date);
            if ($created > $now) {
                $invalid++;

                continue;
            }
            $label = $statuses->get($row->case_status_id, 'Unknown');
            $status[$label] = ($status[$label] ?? 0) + 1;
            if ($created >= $start && $created < $end) {
                $trend[$created->format('M Y')]['Opened']++;
            }

            if ($row->case_status_id !== CaseController::CLOSED) {
                $active++;
                $elapsed = (int) $created->diffInDays($now);
                $age[$band($elapsed)]++;
                if ($elapsed >= $days) {
                    $review++;
                }

                continue;
            }

            $finish = $row->closed_date ? CarbonImmutable::parse($row->closed_date) : null;
            if (! $finish || $finish < $created || $finish > $now) {
                $invalid++;

                continue;
            }
            if ($finish >= $start && $finish < $end) {
                $trend[$finish->format('M Y')]['Closed']++;
                $resolution[$band((int) $created->diffInDays($finish))]++;
                $seconds += $finish->getTimestamp() - $created->getTimestamp();
            }
        }
        $opened = array_sum(array_column($trend, 'Opened'));
        $closed = array_sum(array_column($trend, 'Closed'));
        $average = $closed ? round($seconds / 86400 / $closed, 1) : null;

        // Count one active assignment per officer and case. A lead wins over a duplicate assistant row.
        $pairs = $db->table('CASE_ASSIGNMENT as a')
            ->join('ACCIDENT_CASE as c', 'a.case_id', '=', 'c.case_id')
            ->where('a.assignment_status', 'Active')
            ->where('c.case_status_id', '<>', CaseController::CLOSED)
            ->where('c.created_date', '<=', $now)
            ->groupBy('a.officer_id', 'a.case_id')
            ->select('a.officer_id', 'a.case_id')
            ->selectRaw("MAX(CASE WHEN a.role_in_case = 'Lead Investigator' THEN 1 ELSE 0 END) AS is_lead")
            ->orderBy('a.officer_id')->get();

        $names = People::names($pairs->pluck('officer_id'));
        $work = [];
        foreach ($pairs->groupBy('officer_id') as $id => $rows) {
            $name = $names->get($id, 'Name unavailable');
            $label = $name;
            for ($i = 2; isset($work[$label]); $i++) {
                $label = $name.' ('.$i.')';
            }
            $leads = (int) $rows->sum('is_lead');
            $work[$label] = ['Lead' => $leads, 'Other' => $rows->count() - $leads];
        }
        uasort($work, fn ($a, $b) => array_sum($b) <=> array_sum($a));
        $unassigned = $active - $pairs->pluck('case_id')->uniqueStrict()->count();

        return compact('now', 'month', 'period', 'author', 'days', 'opened', 'closed', 'average',
            'trend', 'resolution', 'status', 'active', 'age', 'review', 'work', 'unassigned', 'invalid');
    }
}