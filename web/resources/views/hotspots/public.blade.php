@php use Illuminate\Support\Carbon; @endphp
{{-- Guests only: a signed-in public user sees the same map on their dashboard. --}}
<x-layouts.public title="Accident hotspots">
    <div class="mx-auto w-full min-w-0 max-w-6xl px-4 py-4">
        <h1 class="text-xl font-bold">Accident Hotspots in Melaka</h1>
        <p class="text-sm text-rs-muted">Roads where accidents keep happening, ranked by the chance of another in the next 30 days.</p>
        <div class="lane-line mb-3 mt-2" aria-hidden="true"></div>

        @if ($zonesError)
            <div class="card"><x-db-error :message="$zonesError" /></div>
        @elseif ($zones->isEmpty())
            <div class="card p-5 text-center">
                <p class="font-semibold">No hotspots have been calculated yet.</p>
                <p class="mt-1 text-sm text-rs-muted">The map appears once RoadSafe's prediction model has run on verified reports.</p>
            </div>
        @else
            <div class="grid gap-3 lg:grid-cols-[minmax(0,1.5fr)_minmax(280px,1fr)]">
                <section class="card min-w-0 self-start overflow-hidden" aria-labelledby="map-heading">
                    <h2 id="map-heading" class="sr-only">Map of hotspot zones</h2>
                    <div data-hotspot-map class="h-[360px] lg:h-[calc(100dvh-14rem)] lg:min-h-[380px]" role="region"
                         aria-label="Map of Melaka with {{ $zones->count() }} hotspot zones. The ranked list beside the map gives the same information."></div>
                    <x-hotspot-legend />
                </section>
                <section aria-labelledby="list-heading">
                    <h2 id="list-heading" class="mb-2 text-[15px] font-semibold">Ranked by risk</h2>
                    @include('hotspots._zones')
                    <p class="mt-2 text-xs text-rs-muted">Calculated {{ Carbon::parse($zones->first()->generated_at)->format('j M Y, g:i a') }} from verified reports.
                        An estimate from past accidents, not a guarantee: a low score can still be a dangerous road.</p>
                </section>
            </div>
        @endif
        <script type="application/json" id="hotspot-data">@json($mapData)</script>
    </div>
</x-layouts.public>
