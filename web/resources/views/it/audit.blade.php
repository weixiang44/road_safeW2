@php
    use Illuminate\Support\Carbon;
    $actionClass = fn ($action) => match (true) {
        str_contains($action, 'Failed') || str_contains($action, 'Delete') || str_contains($action, 'Reject') => 'badge-rejected',
        str_contains($action, 'Sign') => 'badge-progress',
        str_contains($action, 'backup') || str_contains($action, 'Restore') || str_contains($action, 'Verify') => 'badge-verified',
        default => 'badge-closed',
    };
@endphp

<x-layouts.portal title="System audit trail">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <nav aria-label="Breadcrumb" class="flex items-center gap-2 text-sm text-rs-muted">
            <a href="{{ route('it.dashboard') }}" class="hover:text-rs-ink">
                Admin Dashboard
            </a>
            <span aria-hidden="true">/</span>
            <span class="font-semibold text-rs-ink">Audit Trail</span>
        </nav>

        <a href="{{ route('it.dashboard') }}" class="btn btn-outline btn-sm">
            <x-lucide-arrow-left class="size-4" aria-hidden="true" />
            Back to Dashboard
        </a>
    </div>

    <header class="mb-4 flex flex-wrap items-end justify-between gap-3">

        <div>
            <h1 class="text-2xl font-bold">System audit trail</h1>
            <p class="mt-1 text-rs-muted">Monitoring: <strong class="text-rs-ink">{{ $filters['action'] ?: 'All activity' }}</strong></p>
            <div class="lane-line mt-3" aria-hidden="true"></div>
        </div>
        <a href="{{ url()->full() }}" class="btn btn-outline"><x-lucide-refresh-cw aria-hidden="true" />Refresh log</a>
    </header>

    <section class="card" aria-label="Audit log">
        <form method="GET" action="{{ route('it.audit') }}" class="flex flex-wrap items-end gap-2 p-2" role="search" data-autofilter>
            <div class="flex min-w-64 flex-1">
                <label for="q" class="sr-only">Search logs</label>
                <div class="relative flex-1">
                    <x-lucide-search class="pointer-events-none absolute left-2.5 top-1/2 size-4 -translate-y-1/2 text-rs-muted" aria-hidden="true" />
                    <input id="q" name="q" type="search" value="{{ $filters['q'] }}" class="input pl-9" placeholder="Search logs...">
                </div>
            </div>
            <div class="field min-w-48">
                <label for="action" class="text-sm">Monitoring</label>
                <select id="action" name="action" class="input">
                    <option value="">All activity</option>
                    @foreach ($data['actions'] ?? [] as $a)<option value="{{ $a }}" @selected($filters['action'] === $a)>{{ $a }}</option>@endforeach
                </select>
            </div>
            @if ($filters['q'] !== '' || $filters['action'] !== '')
                <a href="{{ route('it.audit') }}" class="btn btn-outline">Clear</a>
            @endif
        </form>

        @if ($error)
            <x-db-error :message="$error" />
        @else
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-rs-line px-4 py-3 sm:px-4">
                <p class="flex items-center gap-2 text-sm text-rs-muted"><x-lucide-info class="size-4" aria-hidden="true" />
                    Showing <strong class="text-rs-ink tabular-nums">{{ number_format($data['entries']->total()) }}</strong> log {{ Str::plural('entry', $data['entries']->total()) }}</p>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('it.audit.export', array_filter($filters)) }}" class="btn btn-outline btn-sm"><x-lucide-download aria-hidden="true" />Export</a>
                </div>
            </div>

            @if ($data['entries']->isEmpty())
                <p class="border-t border-rs-line p-4 text-center text-rs-muted">No log entries match.</p>
            @else
                <div class="table-wrap max-h-[calc(100dvh-20rem)] min-h-64 overflow-y-auto border-t border-rs-line">
                    <table class="data-table" id="audit-table">
                        <caption class="sr-only">Audit log, newest first</caption>
                        <thead class="sticky top-0 z-10">
                        <tr>
    <th scope="col">User ID</th>
    <th scope="col">Name</th>
    <th scope="col">Role</th>
    <th scope="col">Action</th>
    <th scope="col">Details</th>
    <th scope="col">When</th>
</tr>
                        </thead>
                        <tbody>
                        @foreach ($data['entries'] as $e)
                            <tr>
                                <td class="whitespace-nowrap font-mono text-[13px]">{{ $e->user_id ?? '-' }}</td>
                                <td class="min-w-36 font-semibold">{{ $e->full_name ?? '-' }}</td>
                                <td><span class="inline-flex whitespace-nowrap rounded-full bg-rs-canvas px-2.5 py-0.5 text-[13px] font-semibold text-rs-muted">{{ $e->role_name ?? '-' }}</span></td>
                                <td><span class="badge {{ $actionClass($e->action) }}">{{ $e->action }}</span></td>
                                <td class="min-w-56 [overflow-wrap:anywhere]">{{ $e->details }}@if ($e->record_id)<span class="block text-xs text-rs-muted">{{ $e->record_id }}</span>@endif</td>
                                <td class="whitespace-nowrap tabular-nums">{{ Carbon::parse($e->created_at)->format('j M Y') }}<span class="block text-xs text-rs-muted">{{ Carbon::parse($e->created_at)->format('g:i:s a') }}</span></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-rs-line px-4 py-3">{{ $data['entries']->links() }}</div>
            @endif
        @endif
    </section>
</x-layouts.portal>
