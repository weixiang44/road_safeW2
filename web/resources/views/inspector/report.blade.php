<x-layouts.portal title="Inspector report" heading="Road inspection report" subheading="Hazard summary and trend">
    <style>
    .card-head { background: #f2b705; border-radius: inherit; border-bottom-left-radius: 0; border-bottom-right-radius: 0; }
@property --sweep { syntax: '<angle>'; inherits: false; initial-value: 360deg; }
@keyframes sweep { from { --sweep: 0deg; } }
svg[aria-label="Hazards by severity"] {
    mask-image: conic-gradient(from 90deg, #000 var(--sweep), transparent 0);
    animation: sweep 1s ease-out;
}
h1, h2 { text-transform: capitalize; }
</style>
    @if ($error)
        <div class="card"><x-db-error :message="$error" /></div>
    @else
        @php
            $totals = collect($summary)->map(fn ($r) => (int) data_get($r, 'total'));
            $maxType = max(1, $totals->max() ?? 0);
            $maxTrend = max(1, collect($trend)->max(fn ($r) => (int) data_get($r, 'total')) ?? 0);
            $count = count($trend);
            $points = collect($trend)->values()->map(fn ($r, $i) => [
                'x' => $count > 1 ? 30 + $i * 540 / ($count - 1) : 300,
                'y' => 170 - (int) data_get($r, 'total') / $maxTrend * 140,
                'total' => data_get($r, 'total'),
                'label' => data_get($r, 'label'),
            ]);
        @endphp

        <div class="grid gap-3">
            <section class="card">
                <div class="card-head"><h2>Summary</h2></div>
                <p class="px-3 py-2 text-sm">Total hazards recorded: <strong>{{ $totals->sum() }}</strong> in {{ $totals->count() }} types.</p>
            </section>

            <section class="card grid gap-3 p-4 sm:grid-cols-2">
    <div class="field">
        <label for="report-pick">Select report</label>
        <select id="report-pick" class="input">
            <option value="line">Hazard reporting trends</option>
            <option value="bar">Hazards by type</option>
            <option value="pie">Hazards by severity</option>
        </select>
    </div>
    <div class="field">
        <label for="period-pick">Filter period</label>
        <select id="period-pick" class="input">
            @foreach (['day' => 'Day', 'week' => 'Week', 'month' => 'Month', 'year' => 'Year'] as $key => $text)
                <option value="{{ $key }}" @selected($period === $key)>{{ $text }}</option>
            @endforeach
        </select>
    </div>
</section>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const report = document.getElementById('report-pick');
    const period = document.getElementById('period-pick');
    const show = () => {
        document.querySelectorAll('.card-head h2').forEach((h) => {
            const type = h.textContent.match(/\((bar|pie|line) chart\)/)?.[1];
            if (!type) return;
            const card = h.closest('section');
            card.style.display = type === report.value ? '' : 'none';
            if (type === 'line') card.children[1].style.display = 'none'; // butang Day/Week lama
        });
        period.disabled = report.value !== 'line';
    };
    report.value = location.hash.slice(1);
    if (report.selectedIndex < 0) report.value = 'line';
    report.onchange = () => { history.replaceState(null, '', '#' + report.value); show(); };
    period.onchange = () => { location.search = 'period=' + period.value; };
    show();
});
</script>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 480px), 1fr)); gap: 0.75rem;">
            <section class="card">
                <div class="card-head"><h2>Hazards by type (bar chart)</h2></div>
                <div class="grid gap-2 px-3 py-2">
                    @foreach ($summary as $row)
                        <div data-tip="{{ data_get($row, 'category') }}: {{ data_get($row, 'total') }} hazards ({{ round(data_get($row, 'total') / max(1, $totals->sum()) * 100, 1) }}%)" class="items-center gap-2 text-sm" style="display: grid; grid-template-columns: 180px 1fr 40px;">
                            <span>{{ data_get($row, 'category') }}</span>
                            <span><span class="block h-3 bg-rs-amber" style="width: {{ (int) data_get($row, 'total') / $maxType * 100 }}%"></span></span>
                            <span class="text-right">{{ data_get($row, 'total') }}</span>
                        </div>
                    @endforeach
                </div>
            </section>

            
            <section class="card">
                <div class="card-head"><h2>Hazards by severity (pie chart)</h2></div>
                @php
                    $colors = ['Critical' => '#b3261e', 'High' => '#c2410c', 'Medium' => '#f2b705', 'Low' => '#15803d'];
                    $all = max(1, collect($severity)->sum(fn ($r) => (int) data_get($r, 'total')));
                    $start = 0;
                    $slices = [];
                    foreach ($severity as $r) {
                        $end = $start + (int) data_get($r, 'total') / $all * 100;
                        $slices[] = ($colors[data_get($r, 'category')] ?? '#64748b')." {$start}% {$end}%";
                        $start = $end;
                    }
                @endphp
                @if (count($slices) === 0)
                    <p class="px-3 py-2 text-sm text-rs-muted">No hazards recorded yet.</p>
                @else
                    <div class="px-3 py-2 text-sm" style="display: flex; flex-wrap: wrap; align-items: center; gap: 24px;">
<svg viewBox="0 0 100 100" role="img" aria-label="Hazards by severity" style="width: 180px; height: 180px; transform: rotate(-90deg);">
    @php $offset = 0; @endphp
    @foreach ($severity as $r)
        @php $share = (int) data_get($r, 'total') / $all * 100; @endphp
        <circle cx="50" cy="50" r="35" fill="none" stroke-width="30" pathLength="100"
            stroke="{{ $colors[data_get($r, 'category')] ?? '#64748b' }}"
            stroke-dasharray="{{ $share }} 100" stroke-dashoffset="-{{ $offset }}"
            data-tip="{{ data_get($r, 'category') }}: {{ data_get($r, 'total') }} hazards ({{ data_get($r, 'percent') }}%), {{ data_get($r, 'areas') }} areas" />
        @php $offset += $share; @endphp
    @endforeach
</svg>                        <ul>
                            @foreach ($severity as $r)
                                <li>
                                    <span style="display: inline-block; width: 12px; height: 12px; background: {{ $colors[data_get($r, 'category')] ?? '#64748b' }};"></span>
                                    <strong>{{ data_get($r, 'category') }}</strong>:
                                    {{ data_get($r, 'total') }} hazards ({{ data_get($r, 'percent') }}%), {{ data_get($r, 'areas') }} areas
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </section>

            </div>
            <section class="card">
                <div class="card-head"><h2>Hazards reported over time (line chart)</h2></div>
                <div class="flex flex-wrap gap-2 px-3 py-2">
                    @foreach (['day' => 'Day', 'week' => 'Week', 'month' => 'Month', 'year' => 'Year'] as $key => $text)
                        <a href="{{ route(request()->route()->getName(), ['period' => $key]) }}" class="btn btn-sm {{ $period === $key ? 'btn-primary' : 'btn-outline' }}">{{ $text }}</a>
                    @endforeach
                </div>
                @if ($count === 0)
                    <p class="px-3 py-2 text-sm text-rs-muted">No hazards recorded yet.</p>
                @else
                    <svg viewBox="0 0 600 200" class="w-full px-3 text-rs-blue" style="max-height: 280px" role="img" aria-label="Hazards over time">
                        <line x1="30" y1="170" x2="570" y2="170" stroke="currentColor" opacity="0.3" />
                        <polyline fill="none" stroke="currentColor" stroke-width="2" points="{{ $points->map(fn ($p) => $p['x'].','.$p['y'])->implode(' ') }}" />
                        @foreach ($points as $p)
<circle cx="{{ $p['x'] }}" cy="{{ $p['y'] }}" r="6" fill="currentColor" data-tip="{{ $p['label'] }}: {{ $p['total'] }} hazards" />                            <text x="{{ $p['x'] }}" y="{{ $p['y'] - 8 }}" text-anchor="middle" font-size="10" fill="currentColor">{{ $p['total'] }}</text>
                        @endforeach
                        <text x="30" y="188" font-size="10" fill="currentColor">{{ $points->first()['label'] }}</text>
                        <text x="570" y="188" text-anchor="end" font-size="10" fill="currentColor">{{ $points->last()['label'] }}</text>
                    </svg>
                @endif
            </section>
            
            <section class="card">
                <div class="card-head"><h2>Saved reports</h2></div>
                @if (request()->routeIs('inspector.*'))
                <form method="POST" action="{{ route('inspector.report.save') }}" class="flex flex-wrap gap-2 px-3 py-2">
                    @csrf
                    <input type="hidden" name="period" value="{{ $period }}">
                    <input type="text" name="title" class="input" placeholder="Report title" aria-label="Report title" maxlength="100" required>
                    <button type="submit" class="btn btn-primary btn-sm">Save report</button>
                </form>
                @endif

                @forelse ($saved as $report)
                    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-rs-line px-3 py-2 text-sm">
                        <div>
                            <strong>{{ data_get($report, 'title') }}</strong>
                            <span class="text-rs-muted">{{ data_get($report, 'created_at') }}</span>
                            <div>
                                @foreach (json_decode(data_get($report, 'content'), true) ?? [] as $type => $total)
                                    <span class="mr-3">{{ $type }}: {{ $total }}</span>
                                @endforeach
                            </div>
                        </div>
                        @if (request()->routeIs('inspector.*'))
                        <form method="POST" action="{{ route('inspector.report.delete', data_get($report, 'report_id')) }}" onsubmit="return confirm('Delete this report?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-outline btn-sm">Delete</button>
                        </form>
                        @endif
                    </div>
                @empty
                    <p class="border-t border-rs-line px-3 py-2 text-sm text-rs-muted">No saved reports yet.</p>
                @endforelse
            </section>
        </div>
    @endif
    <div id="tip" style="position:fixed; display:none; pointer-events:none; z-index:50; background:#13294b; color:#fff; padding:6px 10px; border-radius:6px; font-size:13px;"></div>
<script>
    const tip = document.getElementById('tip');
    document.addEventListener('mousemove', (e) => {
        const el = e.target.closest('[data-tip]');
        tip.style.display = el ? 'block' : 'none';
        if (!el) return;
        tip.textContent = el.dataset.tip;
        tip.style.left = e.clientX + 12 + 'px';
        tip.style.top = e.clientY + 12 + 'px';
    });
</script>
</x-layouts.portal>