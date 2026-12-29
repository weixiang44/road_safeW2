{{-- The staff hotspot map card, shared by the police and inspector dashboards and the full-size page.
     Expects the array from HotspotController::staffMap() as $map, a height class as $height,
     and $fullRoute when the card should link to the full-size page. --}}
@php($singular = \Illuminate\Support\Str::singular(strtolower($map['plannedLabel'])))
<section class="card min-w-0 overflow-hidden" aria-labelledby="map-heading">
    <div class="card-head">
        <h2 id="map-heading">Hotspot Map</h2>
        @isset($fullRoute)
            <a href="{{ route($fullRoute) }}" class="text-sm font-semibold text-rs-blue underline">Full map</a>
        @endisset
    </div>
    @foreach ($map['layerErrors'] as $layer => $message)
        <p class="border-b border-rs-line bg-rs-red-100 px-3 py-1.5 text-xs text-rs-red-700" role="alert"><strong>{{ $layer }} not shown.</strong> {{ $message }}</p>
    @endforeach
    <div data-hotspot-map data-layers class="{{ $height }}" role="region"
         aria-label="Map of Melaka with risk zones, accidents, open hazards and {{ strtolower($map['plannedLabel']) }}. Use the layer menu at the top right to show or hide each one."></div>
    <x-hotspot-legend layers :planned="ucfirst($singular)" />
    @if ($map['unplotted'] > 0)
        <p class="border-t border-rs-line px-3 py-1.5 text-xs text-rs-muted">{{ $map['unplotted'] }} routine {{ \Illuminate\Support\Str::plural('inspection', $map['unplotted']) }}
            not on the map: only inspections for a case have an accident spot to pin.</p>
    @endif
</section>
<script type="application/json" id="hotspot-data">@json($map['mapData'])</script>
