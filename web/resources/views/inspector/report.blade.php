<x-layouts.portal title="Inspector report" heading="Road inspection report" subheading="Hazard summary and trend">
    <style>
        h1, h2 { text-transform: capitalize; }
        .card-head { background: #f2b705; border-radius: inherit; border-bottom-left-radius: 0; border-bottom-right-radius: 0; }
        .rg { display: grid; gap: .75rem; }
        .rg-4 { grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); }
    </style>

    @if ($error)
        <div class="card"><x-db-error :message="$error" /></div>
    @else
        @php
            $totals = collect($summary)->map(fn ($r) => (int) data_get($r, 'total'));
            $sev = collect($severity)->mapWithKeys(fn ($r) => [data_get($r, 'category') => (int) data_get($r, 'total')]);
            $colors = ['Critical' => '#b3261e', 'High' => '#c2410c', 'Medium' => '#f2b705', 'Low' => '#15803d'];
            $charts = [
                'line' => ['title' => 'Hazard Reporting Trends', 'labels' => collect($trend)->map(fn ($r) => data_get($r, 'label'))->values(), 'data' => collect($trend)->map(fn ($r) => (int) data_get($r, 'total'))->values()],
                'bar' => ['title' => 'Hazards by Type', 'labels' => collect($summary)->map(fn ($r) => data_get($r, 'category'))->values(), 'data' => $totals->values()],
                'doughnut' => ['title' => 'Hazards by Severity', 'labels' => $sev->keys(), 'data' => $sev->values(), 'colors' => $sev->keys()->map(fn ($k) => $colors[$k] ?? '#64748b')],
            ];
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

            <section class="card p-4">
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="field">
                        <label for="report-pick">Select Report</label>
                        <select id="report-pick" class="input">
                            <option value="line">Hazard Reporting Trends</option>
                            <option value="bar">Hazards by Type</option>
                            <option value="doughnut">Hazards by Severity</option>
                        </select>
                    </div>
                    <div class="field">
                        <label for="period-pick">Filter Period</label>
                        <select id="period-pick" class="input">
                            @foreach (['day' => 'Day', 'week' => 'Week', 'month' => 'Month', 'year' => 'Year'] as $key => $text)
                                <option value="{{ $key }}" @selected($period === $key)>{{ $text }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <h3 id="chart-title" class="mt-4 font-display text-lg font-bold"></h3>
                <p class="border-b border-rs-line pb-3 text-sm text-rs-muted">Visual breakdown of the selected report.</p>
                <div class="pt-3" style="position: relative; height: 540px;"><canvas id="report-chart" role="img"></canvas></div>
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

    @if (! $error)
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
        <script>
            const charts = @json($charts);
            const report = document.getElementById('report-pick');
            const period = document.getElementById('period-pick');
            let chart;
            const draw = () => {
                const type = report.value, c = charts[type];
                document.getElementById('chart-title').textContent = c.title;
                period.disabled = type !== 'line';
                chart?.destroy();
                const round = type === 'doughnut';
                chart = new Chart(document.getElementById('report-chart'), {
                    type,
                    data: { labels: c.labels, datasets: [{
                        label: 'Hazards', data: c.data,
                        backgroundColor: c.colors ?? '#3a84c8',
                        borderColor: round ? '#fff' : '#3a84c8',
                        borderWidth: 3, tension: 0.4, pointRadius: 5,
                    }] },
                    options: {
                        maintainAspectRatio: false,
                        plugins: { legend: { display: round, position: 'bottom', labels: { boxWidth: 56, padding: 16 } } },
                        scales: round ? {} : { y: { beginAtZero: true, ticks: { precision: 0 } } },
                    },
                });
            };
            report.value = location.hash.slice(1);
            if (report.selectedIndex < 0) report.value = 'line';
            report.onchange = () => { history.replaceState(null, '', '#' + report.value); draw(); };
            period.onchange = () => { location.search = 'period=' + period.value; };
            draw();
        </script>
    @endif
</x-layouts.portal>
