@php use Illuminate\Support\Carbon; @endphp
<x-layouts.portal title="Hotspot map" heading="Hotspot map"
                  :subheading="'Predicted risk zones, accidents in the last 12 months, open road hazards and '.strtolower($plannedLabel).'.'">
    <nav aria-label="Breadcrumb" class="-mt-1 mb-2 text-sm"><a href="{{ route(auth()->user()->homeRoute()) }}" class="font-semibold text-rs-blue underline">Dashboard</a>
        <span class="text-rs-muted">/ Hotspot map</span></nav>

    <div class="grid gap-3 xl:grid-cols-[minmax(0,1.7fr)_minmax(300px,1fr)]">
        <div class="self-start">
            @include('hotspots._staff-map', ['height' => 'h-[360px] xl:h-[calc(100dvh-15rem)] xl:min-h-[380px]'])
        </div>

        <section aria-labelledby="list-heading">
            <div class="mb-2 flex items-center justify-between gap-2">
                <h2 id="list-heading" class="text-[15px] font-semibold">Predicted risk, next 30 days</h2>
                @if (auth()->user()->isPolice())
                    <a href="{{ route('police.patrols.create') }}" class="btn btn-outline btn-sm"><x-lucide-calendar-plus aria-hidden="true" />Plan an activity</a>
                @else
                    <a href="{{ route('inspector.inspections.create') }}" class="btn btn-outline btn-sm"><x-lucide-calendar-plus aria-hidden="true" />Schedule an inspection</a>
                @endif
            </div>
            @if ($zonesError)
                <div class="card"><x-db-error :message="$zonesError" /></div>
            @elseif ($zones->isEmpty())
                <div class="card p-3 text-sm text-rs-muted">
                    <p class="font-semibold text-rs-ink">The prediction model has not run yet.</p>
                    <p class="mt-1">Run <code class="rounded bg-rs-canvas px-1">ai/predict_hotspots.py</code> on the laptop that hosts the website. It reads verified
                        accidents, hazards and patrols, and saves the risk zones for this map.</p>
                </div>
            @else
                @include('hotspots._zones')
                <p class="mt-2 text-xs text-rs-muted">Last calculated {{ Carbon::parse($zones->first()->generated_at)->format('j M Y, g:i a') }}. A zone groups accidents within 400 m of each other; the percentage is the estimated chance of another accident there.</p>
            @endif
        </section>
    </div>
</x-layouts.portal>
