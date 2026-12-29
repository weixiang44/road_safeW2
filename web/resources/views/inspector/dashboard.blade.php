<x-layouts.portal title="Inspector Dashboard" heading="Dashboard" :subheading="'Road Inspector checks road conditions (JKR / local council), not police · '.now()->format('l, j F Y')">
    <style>
        .card-head { background: #f2b705; border-radius: inherit; border-bottom-left-radius: 0; border-bottom-right-radius: 0; }
        .card-head a { color: #13294b; }
        h1, h2 { text-transform: capitalize; }
    </style>

    <div class="grid gap-3">
        @if ($error)
            <div class="card"><x-db-error :message="$error" /></div>
        @else
            @php
                $level = fn ($name) => collect($data['byType'])->sum(fn ($counts) => $counts[$name] ?? 0);
                $stats = [
                    ['Open hazards', $level('Critical') + $level('High') + $level('Medium') + $level('Low'), 'inspector.actions'],
                    ['Critical hazards', $data['critical'], 'inspector.actions'],
                    ['High hazards', $level('High'), 'inspector.actions'],
                    ['Inspections coming up', $data['upcoming'], 'inspector.inspections.index'],
                ];
            @endphp

            <section aria-label="Summary" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 0.75rem;">
                @foreach ($stats as [$label, $total, $link])
                    <a href="{{ route($link) }}" class="card px-3 py-2 hover:border-rs-navy">
                        <span class="block text-[13px] font-semibold text-rs-muted">{{ $label }}</span>
                        <span class="block font-display text-2xl font-bold tabular-nums">{{ $total }}</span>
                    </a>
                @endforeach
            </section>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 420px), 1fr)); gap: 0.75rem;">
                <section class="card">
                    <div class="card-head"><h2>Open hazards by type</h2><a href="{{ route('inspector.actions') }}" class="text-sm font-semibold underline">Maintenance</a></div>
                    @if ($data['byType'] === [])
                        <p class="p-3 text-sm text-rs-muted">Every recorded hazard has been fixed.</p>
                    @else
                        <div class="grid gap-2 px-3 py-2">
                            <x-bar-chart :rows="$data['byType']"
                                         :series="['Critical' => 'bg-rs-red', 'High' => 'bg-rs-orange', 'Medium' => 'bg-rs-amber', 'Low' => 'bg-rs-green']" />
                        </div>
                    @endif
                </section>

                <section class="card">
                    <div class="card-head"><h2>Quick actions</h2></div>
                    <div class="grid gap-2 px-3 py-2">
                        <a href="{{ route('inspector.inspections.create') }}" class="btn btn-primary btn-sm">Schedule an inspection</a>
                        <a href="{{ route('inspector.inspections.index') }}" class="btn btn-outline btn-sm">View my inspections</a>
                        <a href="{{ route('inspector.actions') }}" class="btn btn-outline btn-sm">Update maintenance</a>
                    </div>
                </section>
            </div>
        @endif

        @include('hotspots._staff-map', ['height' => 'h-[360px]', 'fullRoute' => 'inspector.map'])
    </div>
</x-layouts.portal>