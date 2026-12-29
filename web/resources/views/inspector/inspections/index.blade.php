@php use Illuminate\Support\Carbon; @endphp
<x-layouts.portal title="Inspections" heading="Road Inspections" subheading="Your inspections, and police requests waiting for an inspector.">
    <section class="card" aria-label="Inspections">
        {{-- Choosing an option updates the list straight away. --}}
        <form method="GET" action="{{ route('inspector.inspections.index') }}" class="flex flex-wrap items-end gap-2 border-b border-rs-line p-2" data-autofilter>
            <div class="field min-w-48">
                <label for="status">Status</label>
                <select id="status" name="status" class="input">
                    <option value="">All statuses</option>
                    @foreach (['Requested' => 'Requested by police'.($requestCount ? " ({$requestCount} waiting)" : ''), 'Scheduled' => 'Scheduled', 'In Progress' => 'In progress', 'Completed' => 'Completed', 'Cancelled' => 'Cancelled'] as $value => $label)
                        <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <a href="{{ route('inspector.inspections.create') }}" class="btn btn-primary ml-auto"><x-lucide-calendar-plus aria-hidden="true" />Schedule an inspection</a>
        </form>
        @if ($view === 'requests')
            <p class="border-b border-rs-line px-3 py-1.5 text-[13px] text-rs-muted">Traffic police refer cases where the road itself may be to blame. Open one to read the request and book a date; it then becomes yours.</p>
        @endif
        @if ($error)
            <x-db-error :message="$error" />
        @elseif ($items->isEmpty())
            <div class="p-4 text-center">
                <p class="font-semibold">{{ match ($status) { 'Requested' => 'No requests are waiting.', 'Scheduled' => 'Nothing is scheduled.', default => 'No inspections match.' } }}</p>
                <p class="mt-1 text-rs-muted">{{ $view === 'requests' ? 'New referrals from traffic police appear here.' : 'Schedule one for an open accident case, or a routine check of a road.' }}</p>
            </div>
        @else
            <div class="table-wrap">
                <table class="data-table">
                    <caption class="sr-only">{{ $items->total() }} inspections</caption>
                    <thead><tr>
                        <th scope="col">Inspection</th><th scope="col">Road or area</th><th scope="col">{{ $view === 'requests' ? 'Requested' : 'When' }}</th><th scope="col">For</th>
                        @if ($view === 'requests')<th scope="col">Referred by</th>@endif
                        <th scope="col">Hazards</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Open</span></th>
                    </tr></thead>
                    <tbody>
                    @foreach ($items as $i)
                        <tr>
                            <td class="id">{{ $i->schedule_id }}</td>
                            <td class="min-w-44 font-semibold">{{ $i->location_area }}</td>
                            <td class="whitespace-nowrap">{{ Carbon::parse($i->inspection_date)->format('D j M Y') }}<span class="block text-xs text-rs-muted">{{ Carbon::parse($i->inspection_date)->format('g:i a') }}</span></td>
                            <td class="min-w-40">@if ($i->case_id)Case {{ $i->case_id }}<span class="block text-xs text-rs-muted">{{ $cases[$i->case_id] ?? '' }}</span>@else<span class="text-rs-muted">Routine check</span>@endif</td>
                            @if ($view === 'requests')
                                <td class="min-w-32">{{ $inspectors[$i->requested_by] ?? 'Traffic police' }}</td>
                            @endif
                            <td class="tabular-nums">{{ $i->hazards }}</td>
                            <td><x-status-badge :status="$i->status" /></td>
                            <td class="text-right"><x-open-button :href="route('inspector.inspections.show', $i->schedule_id)" :label="$i->schedule_id" /></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-rs-line px-4 py-3">{{ $items->links() }}</div>
        @endif
    </section>
</x-layouts.portal>
