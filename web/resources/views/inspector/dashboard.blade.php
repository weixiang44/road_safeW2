<x-layouts.portal title="Inspector dashboard" heading="Dashboard" :subheading="'Road Inspector checks road conditions (JKR / local council), not police · '.now()->format('l, j F Y')">
    <style>
    .card-head { background: #fff4d6; border-radius: inherit; border-bottom-left-radius: 0; border-bottom-right-radius: 0; }
</style>
    <div class="grid gap-3 xl:grid-cols-[minmax(0,1.7fr)_minmax(300px,1fr)]">
        @include('hotspots._staff-map', ['height' => 'h-[360px] xl:h-[calc(100dvh-12rem)] xl:min-h-[380px]', 'fullRoute' => 'inspector.map'])

        <div class="grid content-start gap-3">
            @if ($error)
                <div class="card"><x-db-error :message="$error" /></div>
            @else
                <section aria-label="Summary" class="grid grid-cols-2 gap-2">
                    <a href="{{ route('inspector.actions') }}" class="card flex items-center justify-between gap-2 px-3 py-2 hover:border-rs-navy">
                        <span><span class="block text-[13px] font-semibold text-rs-muted">Critical hazards</span>
                            <span class="block font-display text-2xl font-bold tabular-nums text-rs-red">{{ $data['critical'] }}</span></span>
                        <x-lucide-triangle-alert class="size-5 shrink-0 text-rs-red" aria-hidden="true" />
                    </a>
                    <a href="{{ route('inspector.inspections.index') }}" class="card flex items-center justify-between gap-2 px-3 py-2 hover:border-rs-navy">
                        <span><span class="block text-[13px] font-semibold text-rs-muted">Inspections coming up</span>
                            <span class="block font-display text-2xl font-bold tabular-nums">{{ $data['upcoming'] }}</span></span>
                        <x-lucide-calendar-clock class="size-5 shrink-0 text-rs-blue" aria-hidden="true" />
                    </a>
                </section>

                <section class="card" aria-labelledby="hazards-heading">
                    <div class="card-head"><h2 id="hazards-heading">Open hazards by type</h2><a href="{{ route('inspector.actions') }}" class="text-sm font-semibold text-rs-blue underline">Maintenance</a></div>
                    @if ($data['byType'] === [])
                        <p class="p-3 text-sm text-rs-muted">Every recorded hazard has been fixed.</p>
                    @else
                        <div class="grid gap-2 px-3 py-2">
                            <x-bar-chart :rows="$data['byType']"
                                         :series="['Critical' => 'bg-rs-red', 'High' => 'bg-rs-orange', 'Medium' => 'bg-rs-amber', 'Low' => 'bg-rs-green']" />
                        </div>
                        <p class="border-t border-rs-line px-3 py-1.5 text-xs text-rs-muted">A hazard stays open until its repair is marked done. Where they are: the diamonds on the map.</p>
                    @endif
                </section>
                
                <section class="card" aria-labelledby="severity-heading">
                    <div class="card-head"><h2 id="severity-heading">Open hazards by severity</h2></div>
                    <div class="grid grid-cols-2 gap-2 px-3 py-2">
                        @foreach (['Critical', 'High', 'Medium', 'Low'] as $level)
                            <div class="card px-3 py-2">
                                <span class="block text-[13px] font-semibold text-rs-muted">{{ $level }}</span>
                                <span class="block font-display text-2xl font-bold tabular-nums">{{ collect($data['byType'])->sum(fn ($counts) => $counts[$level] ?? 0) }}</span>
                            </div>
                        @endforeach
                    </div>
                </section>

                <section class="card" aria-labelledby="actions-heading">
                    <div class="card-head"><h2 id="actions-heading">Quick actions</h2></div>
                    <div class="grid gap-2 px-3 py-2">
                        <a href="{{ route('inspector.inspections.create') }}" class="btn btn-primary btn-sm">Schedule an inspection</a>
                        <a href="{{ route('inspector.inspections.index') }}" class="btn btn-outline btn-sm">View my inspections</a>
                        <a href="{{ route('inspector.actions') }}" class="btn btn-outline btn-sm">Update maintenance</a>
                    </div>
                </section>
            @endif
        </div>
    </div>
</x-layouts.portal>
