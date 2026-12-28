@php use Illuminate\Support\Carbon; @endphp
<x-layouts.portal title="Police dashboard" heading="Dashboard" :subheading="'Melaka · '.now()->format('l, j F Y')">
    {{-- Summary row: one number each, and the whole tile opens the list behind it. --}}
    @php
        $highRisk = $map['zonesError'] ? null : $map['zones']->whereIn('risk_level', ['High', 'Critical'])->count();
        $tiles = [
                    [auth()->user()->isSeniorPolice()
                        ? 'Reports to verify'
                        : 'Pending reports',
                        'inbox',
                        'text-rs-amber-ink',
                        $reportsError ? null : $reports['pending'],
                        route('police.reports.index')
                    ],
            ['My open cases', 'folder-open', 'text-rs-blue', $casesError ? null : $cases['open'], route('police.cases.index')],
            ['Enforcement, next 14 days', 'calendar-clock', 'text-rs-green', $patrolsError ? null : $patrolCount, route('police.patrols.index')],
            ['High-risk zones', 'triangle-alert', 'text-rs-red', $highRisk, route('police.map')],
        ];
    @endphp
    <section aria-label="Summary" class="grid grid-cols-2 gap-2 xl:grid-cols-4 xl:gap-3">
        @foreach ($tiles as [$label, $icon, $colour, $value, $href])
            <a href="{{ $href }}" class="card flex items-center justify-between gap-2 px-3 py-2 hover:border-rs-navy">
                <span>
                    <span class="block text-[13px] font-semibold text-rs-muted">{{ $label }}</span>
                    @if ($value === null)
                        <span class="block text-sm font-semibold text-rs-red">Not available</span>
                    @else
                        <span class="block font-display text-2xl font-bold tabular-nums">{{ $value }}</span>
                    @endif
                </span>
                <x-dynamic-component :component="'lucide-'.$icon" class="size-5 shrink-0 {{ $colour }}" aria-hidden="true" />
            </a>
        @endforeach
    </section>

    <div class="mt-3 grid gap-3 xl:grid-cols-[minmax(0,1.7fr)_minmax(300px,1fr)]">
        @include('hotspots._staff-map', ['height' => 'h-[360px] xl:h-[calc(100dvh-16.5rem)] xl:min-h-[340px]', 'fullRoute' => 'police.map'])

        <div class="grid content-start gap-3">
            @if (auth()->user()->isSeniorPolice())
                <section class="card" aria-labelledby="types-heading">
                    <div class="card-head">
                        <h2 id="types-heading">Accidents by type</h2>

                         <span class="source-tag">
                            Verified, last 12 months
                         </span>
                        </div>

            @if ($reportsError)
                <x-db-error :message="$reportsError" />

            @elseif ($reports['byType']->isEmpty())
                <p class="p-3 text-sm text-rs-muted">
                    No verified accidents in the last 12 months.
                </p>
            @else
                <x-bar-chart
                    :rows="$reports['byType']->all()"
                    class="px-3 py-2"
                  />
             @endif
         </section>
    @endif

            <section class="card" aria-labelledby="patrol-heading">
                <div class="card-head"><h2 id="patrol-heading">Enforcement, next 14 days</h2><a href="{{ route('police.patrols.index') }}" class="text-sm font-semibold text-rs-blue underline">All</a></div>
                @if ($patrolsError)
                    <x-db-error :message="$patrolsError" />
                @elseif ($patrols->isEmpty())
                    <p class="p-3 text-sm text-rs-muted">Nothing planned for the next 14 days.</p>
                @else
                    @php($plannerNames = collect($planners))
                    <ul class="row-list">
                        @foreach ($patrols as $row)
                            @php($patrol = (object) $row)
                            <li>
                                <span class="min-w-0">
                                    <span class="block truncate font-semibold">{{ $patrol->activity_name }}</span>
                                    <span class="block text-xs text-rs-muted">{{ Carbon::parse($patrol->start_time)->format('D j M, g:i a') }}
                                        · {{ $plannerNames->get($patrol->assigned_by_traffic_police_id) ?? $patrol->assigned_by_traffic_police_id }}</span>
                                </span>
                                <span class="flex shrink-0 items-center gap-2">
                                    <x-status-badge :status="$patrol->status" />
                                    <x-open-button :href="route('police.patrols.show', $patrol->activity_id)" :label="$patrol->activity_name" />
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    </div>
</x-layouts.portal>
