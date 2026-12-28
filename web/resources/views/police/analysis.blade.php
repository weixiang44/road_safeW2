<x-layouts.portal title="Case Analysis" heading="Case Analysis" subheading="Melaka · Accident Case Management">
    <x-slot:actions>
        <a class="btn btn-outline" href="{{ route('police.analysis.excel', compact('month', 'days')) }}">Download Excel</a>
        <button class="btn btn-primary" type="button" onclick="window.print()">Print / Save PDF</button>
    </x-slot:actions>

    <style>
        .report-box {padding:1rem; min-width:0}
        .report-box h3 {font-weight:700; margin-bottom:.65rem}
        .report-title {font-weight:700; font-size:1.1rem; color:#13294b}
        .report-note {font-size:.85rem; color:#51627a}
        .report-pair {display:grid; grid-template-columns:1.35fr 1fr; gap:.8rem}
        .report-kpis {display:grid; grid-template-columns:repeat(3,1fr); gap:.75rem}
        .report-kpis strong {display:block; font-size:1.65rem; line-height:1.2; color:#13294b}
        .monthly {display:grid; grid-template-columns:repeat(6,1fr); gap:.25rem; text-align:center; font-size:.75rem}
        .month-bars {display:flex; gap:4px; align-items:end; justify-content:center; height:130px;
            background:repeating-linear-gradient(to top,#e4eaf2 0 1px,transparent 1px 32px)}
        .month-bars > span {position:relative; width:35%; max-width:26px; border-radius:3px 3px 0 0}
        .month-bars b {position:absolute; bottom:100%; width:100%; left:0; font-weight:600}
        .report-work {width:100%; font-size:.88rem; text-align:right; font-variant-numeric:tabular-nums}
        .report-work th,.report-work td {padding:.4rem; border-bottom:1px solid #e2e7ee}
        .report-work th:first-child {text-align:left; overflow-wrap:anywhere}
        .report-work tr {break-inside:avoid}
        @media(max-width:760px) {
            .report-pair {grid-template-columns:1fr}
            .report-kpis {gap:.25rem}
            .report-kpis .report-box {padding:.6rem}
            .report-kpis strong {font-size:1.25rem}
            .report-work .bars {display:none}
        }
        @media print {
            @page {size:A4; margin:12mm}
            body {display:block!important; background:white!important; print-color-adjust:exact; -webkit-print-color-adjust:exact}
            body > aside, body > a, main > header .btn, .report-tools {display:none!important}
            #main {padding:0}
            .report-pair {grid-template-columns:1fr 1fr; break-inside:avoid}
            .report-box {padding:9px; box-shadow:none}
            .report-work .bars {display:table-cell}
            .report-work th,.report-work td {padding:3px}
            .report-title,h3 {break-after:avoid}
        }
    </style>

    <div class="grid gap-3">
        <form method="GET" action="{{ route('police.analysis.index') }}" class="report-tools card flex flex-wrap items-end gap-3 p-3">
            <div class="field">
                <label for="month">Six Months Ending</label>
                <input class="input" id="month" type="month" name="month" required
                       value="{{ $month }}" max="{{ $now->format('Y-m') }}">
            </div>
            <div class="field">
                <label for="days">Review Open Cases After</label>
                <select class="input" id="days" name="days">
                    @foreach ([14,30,60,90] as $n)
                        <option value="{{ $n }}" @selected($days === $n)>{{ $n }} days</option>
                    @endforeach
                </select>
            </div>
            <button class="btn btn-primary" type="submit">Apply</button>
            <a href="{{ route('police.analysis.index') }}" class="btn btn-outline">Reset</a>
            @if ($errors->any()) <p class="field-error">{{ $errors->first() }}</p> @endif
        </form>
        <p class="report-note">Prepared By {{ $author }} · {{ $now->format('j M Y, H:i T') }}</p>
        @if ($invalid)
            <p role="alert">{{ $invalid }} cases have date issues. Invalid dates are excluded from time calculations.</p>
        @endif

        <h2 class="report-title">Case Activity · {{ $period }}</h2>
        <div class="report-kpis">
            @foreach (['Opened' => $opened, 'Closed' => $closed, 'Average Days to Close' => $average ?? '—'] as $label => $value)
                <div class="card report-box">
                    <span class="report-note">{{ $label }}</span><strong>{{ $value }}</strong>
                </div>
            @endforeach
        </div>
        <div class="report-pair">
            <section class="card report-box">
                <h3>Monthly Activity</h3>
                <div class="flex gap-4 text-xs">
                    <span><span class="inline-block size-2 bg-rs-navy"></span> Opened</span>
                    <span><span class="inline-block size-2 bg-rs-amber"></span> Closed</span>
                </div>
                @php($peak = max(1, ...array_values(array_map('max', $trend))))
                <div class="monthly">
                    @foreach ($trend as $label => $pair)
                        <div>
                            <div class="month-bars">
                                @foreach ($pair as $kind => $count)
                                    <span class="{{ $kind === 'Opened' ? 'bg-rs-navy' : 'bg-rs-amber' }}"
                                          style="height:{{ 82 * $count / $peak }}%">
                                        <b><span class="sr-only">{{ $kind }} </span>{{ $count }}</b>
                                    </span>
                                @endforeach
                            </div>
                            {{ substr($label, 0, 3) }}
                        </div>
                    @endforeach
                </div>
            </section>
            <section class="card report-box">
                <h3>Time to Close</h3>
                @if ($closed)
                    <x-bar-chart :rows="$resolution" />
                @else
                    <p class="report-note">No recorded closures in these six months.</p>
                @endif
            </section>
        </div>
        <p class="report-note">Openings use creation dates. Closures use the latest recorded closure of cases still closed. Reopening a case can change earlier counts.</p>

        <h2 class="report-title">Current Caseload · {{ $now->format('j M Y') }}</h2>
        <p class="report-note">All {{ $active }} active cases, regardless of the selected period. <strong>{{ $review }} have been open for at least {{ $days }} days.</strong> {{ $unassigned }} have no active assignment.</p>
        <div class="report-pair">
            <section class="card report-box">
                <h3>All Cases By Current Status</h3>
                <x-bar-chart :rows="$status" />
            </section>
            <section class="card report-box">
                <h3>Age of Active Cases</h3>
                <x-bar-chart :rows="$age" />
            </section>
        </div>
        <section class="card report-box">
            <h3>Active Assignments By Officer</h3>
            <p class="report-note">Each case counts once per assigned officer. <span class="inline-block size-2 bg-rs-navy"></span> Lead · <span class="inline-block size-2 bg-rs-amber"></span> Other (supervisors and assistants)</p>
            @if ($work)
                @php($maxLoad = max(1, ...array_values(array_map('array_sum', $work))))
                <table class="report-work">
                    <thead><tr><th>Officer</th><th class="bars" aria-label="Relative workload"></th><th>Lead</th><th>Other</th><th>Total</th></tr></thead>
                    <tbody>
                    @foreach ($work as $name => $counts)
                        <tr>
                            <th scope="row">{{ $name }}</th>
                            <td class="bars" style="width:40%">
                                <div class="flex h-3 bg-rs-canvas rounded-nested overflow-hidden" aria-hidden="true">
                                    <span class="bg-rs-navy" style="width:{{ $counts['Lead'] * 100 / $maxLoad }}%"></span>
                                    <span class="bg-rs-amber" style="width:{{ $counts['Other'] * 100 / $maxLoad }}%"></span>
                                </div>
                            </td>
                            <td>{{ $counts['Lead'] }}</td><td>{{ $counts['Other'] }}</td>
                            <td><strong>{{ array_sum($counts) }}</strong></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @else
                <p class="report-note">No active officer assignments.</p>
            @endif
        </section>
    </div>
</x-layouts.portal>