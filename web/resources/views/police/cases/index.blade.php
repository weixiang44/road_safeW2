@php use Illuminate\Support\Carbon; @endphp
<x-layouts.portal title="Cases" heading="My Cases" subheading="Cases assigned to you.">
    <form method="GET" action="{{ route('police.cases.index') }}" class="card mb-3 flex flex-wrap items-end gap-2 p-2" role="search" data-autofilter>
        <div class="field min-w-48">
            <label for="status">Status</label>
            <select id="status" name="status" class="input">
                <option value="active" @selected($status === 'active')>Not closed</option>
                @foreach ($data['statuses'] ?? [] as $id => $name)
                    <option value="{{ $id }}" @selected($status === $id)>{{ $name }}</option>
                @endforeach
                <option value="all" @selected($status === 'all')>Any status</option>
            </select>
        </div>
        <div class="field min-w-56 flex-1">
            <label for="q">Search</label>
            <input id="q" name="q" type="search" value="{{ $search }}" class="input" placeholder="Case ID or case name">
        </div>
        @if ($search !== '' || $status !== 'active')
            <a href="{{ route('police.cases.index') }}" class="btn btn-outline">Clear</a>
        @endif
    </form>

    <section class="card" aria-label="Cases">
        @if ($error)
            <x-db-error :message="$error" />
        @elseif ($data['cases']->isEmpty())
            <div class="p-4 text-center">
                <p class="font-semibold">No cases match.</p>
                <p class="mt-1 text-rs-muted">
                    @if ($search === '' && $status === 'active')
                        You have no open cases. Cases are assigned to you when you verify a report, or when another officer adds you.
                    @else
                        Try another status or search.
                    @endif
                </p>
            </div>
        @else
            <div class="table-wrap">
                <table class="data-table">
                    <caption class="sr-only">{{ $data['cases']->total() }} cases, most recently updated first</caption>
                    <thead>
                    <tr>
                        <th scope="col">Case</th><th scope="col">Location</th><th scope="col">Lead Investigator</th>
                        <th scope="col">Last Update</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Open</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($data['cases'] as $case)
                        @php($lead = $data['leads'][$case->case_id] ?? null)
                        <tr>
                            <td>
                                <span class="id">{{ $case->case_id }}</span>
                                <span class="block min-w-44 font-semibold">{{ ucwords($case->case_name) }}</span>

                                <div class="mt-1 flex flex-wrap gap-2 text-sm text-rs-muted">
                                    <span class="inline-flex items-center gap-1"><x-lucide-shield-check width="15" height="15" aria-hidden="true" /> {{ $case->active_officer_count }} active {{ $case->active_officer_count == 1 ? 'officer' : 'officers' }}</span>
                                    <span class="inline-flex items-center gap-1"><x-lucide-paperclip width="15" height="15" aria-hidden="true" /> {{ $case->evidence_count }} evidence {{ $case->evidence_count == 1 ? 'item' : 'items' }}</span>
                                    <span class="inline-flex items-center gap-1"><x-lucide-notebook-pen width="15" height="15" aria-hidden="true" /> {{ $case->finding_count }} {{ $case->finding_count == 1 ? 'finding' : 'findings' }}</span>
                                </div>
                                @if ($case->case_status_id === 'CST0003')
                                    <p class="mt-1 text-sm text-rs-muted">
                                        Investigation evidence: {{ $case->investigation_evidence_count }} ·
                                        {{ $case->latest_evidence_upload ? 'Last upload: '.Carbon::parse($case->latest_evidence_upload)->format('j M Y, g:i a') : 'No evidence uploaded yet' }}
                                    </p>
                                @endif
                            </td>
                            <td class="min-w-44">{{ $locations[$case->location_id] ?? $case->location_id }}</td>
                            <td class="min-w-36">{{ $lead ? ($officers[$lead] ?? $lead) : 'None' }}</td>
                            <td class="whitespace-nowrap">{{ Carbon::parse($case->updated_date)->format('j M Y') }}</td>
                            <td><x-status-badge :status="$case->case_status_name" /></td>
                            <td class="text-right"><a href="{{ route('police.cases.show', $case->case_id) }}" class="btn btn-outline btn-sm">Open<span class="sr-only"> {{ $case->case_id }}</span></a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-rs-line px-4 py-3">{{ $data['cases']->links() }}</div>
        @endif
    </section>
</x-layouts.portal>
