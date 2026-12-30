<x-layouts.portal title="Inspector report" heading="Road inspection report" subheading="Hazard summary and trend">
    <style>
        h1, h2 { text-transform: capitalize; }
        .card-head { background: #f2b705; border-radius: inherit; border-bottom-left-radius: 0; border-bottom-right-radius: 0; }
        .rg { display: grid; gap: .75rem; }
        .rg-4 { grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); }
        .rg-2 { grid-template-columns: repeat(auto-fit, minmax(min(100%, 420px), 1fr)); }
        .cols { display: flex; gap: 12px; height: 220px; padding: 12px; }
        .col { flex: 1; display: flex; flex-direction: column; align-items: center; gap: 4px; min-width: 0; font-size: 12px; text-align: center; }
        .track { flex: 1; width: 100%; display: flex; align-items: flex-end; justify-content: center; }
        .bar { width: 60%; max-width: 48px; background: #13294b; border-radius: 6px 6px 0 0; transform-origin: bottom; animation: grow 1s ease-out both; }
        @property --sweep { syntax: '<angle>'; inherits: false; initial-value: 360deg; }
        .donut { width: 180px; height: 180px; mask-image: conic-gradient(#000 var(--sweep), transparent 0); animation: sweep 1.2s ease-out; }
        .line { stroke-dasharray: 1; animation: draw 1.5s ease-out both; }
        .later { animation: fade .6s 1s both; }
        @keyframes grow { from { transform: scaleY(0); } }
        @keyframes sweep { from { --sweep: 0deg; } }
        @keyframes draw { from { stroke-dashoffset: 1; } to { stroke-dashoffset: 0; } }
        @keyframes fade { from { opacity: 0; } }
        @media (prefers-reduced-motion: reduce) { .bar, .donut, .line, .later { animation: none; } }
    </style>

    @if ($error)
        <div class="card"><x-db-error :message="$error" /></div>
    @else
        @php
            $totals = collect($summary)->map(fn ($r) => (int) data_get($r, 'total'));
            $maxType = max(1, $totals->max() ?? 0);
            $sev = collect($severity)->mapWithKeys(fn ($r) => [data_get($r, 'category') => (int) data_get($r, 'total')]);
            $all = max(1, $sev->sum());
            $colors = ['Critical' => '#b3261e', 'High' => '#c2410c', 'Medium' => '#f2b705', 'Low' => '#15803d'];
            $maxTrend = max(1, collect($trend)->max(fn ($r) => (int) data_get($r, 'total')) ?? 0);
            $count = count($trend);
            $points = collect($trend)->values()->map(fn ($r, $i) => [
                'x' => $count > 1 ? 30 + $i * 540 / ($count - 1) : 300,
                'y' => 170 - (int) data_get($r, 'total') / $maxTrend * 140,
                'total' => data_get($r, 'total'),
                'label' => data_get($r, 'label'),
            ]);
            $line = $points->map(fn ($p) => $p['x'].','.$p['y'])->implode(' ');
        @endphp

        <div class="rg">
            <div class="rg rg-4">
                @foreach (['Total hazards' => $totals->sum(), 'Critical hazards' => $sev->get('Critical', 0), 'High hazards' => $sev->get('High', 0), 'Hazard types' => $totals->count()] as $label => $value)
                    <div class="card px-3 py-2">
                        <span class="block text-sm font-semibold text-rs-muted">{{ $label }}</span>
                        <span class="block font-display text-2xl font-bold tabular-nums">{{ $value }}</span>
                    </div>
                @endforeach
            </div>

            <div class="rg rg-2">
                <section class="card">
                    <div class="card-head"><h2>Hazards by type</h2></div>
                    <div class="cols">
                        @foreach ($summary as $row)
                            <div class="col" data-tip="{{ data_get($row, 'category') }}: {{ data_get($row, 'total') }} hazards">
                                <strong>{{ data_get($row, 'total') }}</strong>
                                <div class="track"><div class="bar" style="height: {{ (int) data_get($row, 'total') / $maxType * 100 }}%"></div></div>
                                <span>{{ data_get($row, 'category') }}</span>
                            </div>
                        @endforeach
                    </div>
                </section>

                <section class="card">
                    <div class="card-head"><h2>Hazards by severity</h2></div>
                    <div class="px-3 py-2 text-sm" style="display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 24px;">
                        <svg class="donut" viewBox="0 0 100 100" role="img" aria-label="Hazards by severity">
                            @php $offset = 0; @endphp
                            @foreach ($severity as $r)
                                @php $share = (int) data_get($r, 'total') / $all * 100; @endphp
                                <circle cx="50" cy="50" r="38" fill="none" stroke-width="20" pathLength="100" transform="rotate(-90 50 50)"
                                    stroke="{{ $colors[data_get($r, 'category')] ?? '#64748b' }}"
                                    stroke-dasharray="{{ $share }} 100" stroke-dashoffset="-{{ $offset }}"
                                    data-tip="{{ data_get($r, 'category') }}: {{ data_get($r, 'total') }} hazards ({{ data_get($r, 'percent') }}%), {{ data_get($r, 'areas') }} areas" />
                                @php $offset += $share; @endphp
                            @endforeach
                            <text x="50" y="52" text-anchor="middle" font-size="18" font-weight="bold" fill="#13294b">{{ $sev->sum() }}</text>
                            <text x="50" y="64" text-anchor="middle" font-size="8" fill="#64748b">Total</text>
                        </svg>
                        <ul>
                            @foreach ($severity as $r)
                                <li><span style="display: inline-block; width: 12px; height: 12px; background: {{ $colors[data_get($r, 'category')] ?? '#64748b' }};"></span>
                                    <strong>{{ data_get($r, 'category') }}</strong>: {{ data_get($r, 'total') }} ({{ data_get($r, 'percent') }}%)</li>
                            @endforeach
                        </ul>
                    </div>
                </section>
            </div>

            <section class="card">
                <div class="card-head"><h2>Hazards reported over time</h2></div>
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
                        <polygon class="later" fill="currentColor" opacity="0.12" points="{{ $points->first()['x'] }},170 {{ $line }} {{ $points->last()['x'] }},170" />
                        <polyline class="line" pathLength="1" fill="none" stroke="currentColor" stroke-width="2" points="{{ $line }}" />
                        <g class="later">
                            @foreach ($points as $p)
                                <circle cx="{{ $p['x'] }}" cy="{{ $p['y'] }}" r="5" fill="currentColor" data-tip="{{ $p['label'] }}: {{ $p['total'] }} hazards" />
                                <text x="{{ $p['x'] }}" y="{{ $p['y'] - 8 }}" text-anchor="middle" font-size="10" fill="currentColor">{{ $p['total'] }}</text>
                            @endforeach
                        </g>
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
