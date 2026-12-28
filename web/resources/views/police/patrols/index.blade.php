@php use Illuminate\Support\Carbon; use App\Http\Controllers\Police\PatrolController; @endphp
<x-layouts.portal title="Enforcement" heading="Enforcement" subheading="Patrols, roadblocks, speed traps and awareness campaigns.">
    <section class="card" aria-label="Activities">
        {{-- Choosing an option updates the list straight away. --}}
        <form method="GET" action="{{ route('police.patrols.index') }}" class="flex flex-wrap items-end gap-2 p-2" data-autofilter>
            <div class="field min-w-40">
                <label for="status">Status</label>
                <select id="status" name="status" class="input">
                    <option value="">All statuses</option>
                    @foreach (PatrolController::STATUSES as $s)<option value="{{ $s }}" @selected($status === $s)>{{ $s }}</option>@endforeach
                </select>
            </div>
            <div class="field min-w-44">
                <label for="type">Type</label>
                <select id="type" name="type" class="input">
                    <option value="">All types</option>
                    @foreach (PatrolController::TYPES as $t)<option value="{{ $t }}" @selected($type === $t)>{{ $t }}</option>@endforeach
                </select>
            </div>
            @if ($status || $type)
                <a href="{{ route('police.patrols.index') }}" class="btn btn-outline">Clear</a>
            @endif
            <a href="{{ route('police.patrols.create') }}" class="btn btn-primary ml-auto"><x-lucide-calendar-plus aria-hidden="true" />Plan an activity</a>
        </form>

        @if ($error)
            <x-db-error :message="$error" />
        @elseif ($patrols->isEmpty())
            <div class="border-t border-rs-line p-5 text-center">
                <p class="font-semibold">No {{ $status ? Str::lower($status) : '' }} activities{{ $type ? ' of type '.$type : '' }}.</p>
                <p class="mt-1 text-sm text-rs-muted">Plan a patrol, roadblock or speed trap where accidents keep happening.</p>
            </div>
        @else
            <div class="table-wrap border-t border-rs-line">
                <table class="data-table">
                    <caption class="sr-only">{{ $patrols->total() }} activities</caption>
                    <thead><tr><th scope="col">Road</th><th scope="col">Planned by</th><th scope="col">Type</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Open</span></th></tr></thead>
                    <tbody>
                    @foreach ($patrols as $p)
                        @php($start = Carbon::parse($p->start_time))
                        <tr>
                            <td class="min-w-48">
                                <span class="block font-semibold">{{ Str::after($p->activity_name, $p->activity_type.', ') }}</span>
                                <span class="mt-1 flex items-center gap-1 text-xs text-rs-muted">
                                    <x-lucide-calendar class="size-4" aria-hidden="true" />{{ $start->format('j M Y') }}
                                </span>
                                <span class="mt-1 flex items-center gap-1 text-xs text-rs-muted">
                                    <x-lucide-clock class="size-4" aria-hidden="true" />{{ $start->format('g:i a') }} – {{ Carbon::parse($p->end_time)->format('g:i a') }}
                                </span>
                            </td>
                            <td class="min-w-36">{{ $planners[$p->assigned_by_traffic_police_id] ?? 'Unknown officer' }}</td>
                            <td class="whitespace-nowrap">{{ $p->activity_type }}</td>
                            <td><x-status-badge :status="$p->status" /></td>
                            <td class="text-right"><x-open-button :href="route('police.patrols.show', $p->activity_id)" :label="$p->activity_name" /></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if ($patrols->hasPages())<div class="border-t border-rs-line px-3 py-2">{{ $patrols->links() }}</div>@endif
        @endif
    </section>
</x-layouts.portal>