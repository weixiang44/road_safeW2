
<x-layouts.portal title="Admin Dashboard">

    {{-- Dashboard Header --}}
    <header class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-rs-ink">Admin Dashboard</h1>
            <p class="mt-1 text-sm text-rs-muted">
                Overview of RoadSafe system activities and reports.
            </p>
            <div class="lane-line mt-3" aria-hidden="true"></div>
        </div>
        <span class="rounded-full bg-rs-canvas px-3 py-1.5 text-xs font-semibold text-rs-muted">
            IT Administration
        </span>
    </header>

    
{{-- User Overview --}}
<section class="mb-7">
    <div class="mb-3 flex items-center justify-between">
        <div>
            <h2 class="font-bold text-rs-ink">User Overview</h2>
            <p class="mt-1 text-xs text-rs-muted">
                Overview of registered user accounts.
            </p>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">

        {{-- Total Users --}}
        <article class="card p-4">
            <div class="flex items-center justify-between">
                <span class="text-sm text-rs-muted">Total Users</span>
                <x-lucide-users class="size-5 text-rs-muted" />
            </div>
            <p class="mt-3 text-3xl font-bold tabular-nums text-rs-ink">
                {{ $users['total'] ?? 0 }}
            </p>
            <p class="mt-1 text-xs text-rs-muted">
                Registered accounts
            </p>
        </article>

        {{-- New Accounts --}}
        <article class="card p-4">
            <div class="flex items-center justify-between">
                <span class="text-sm text-rs-muted">New Accounts</span>
                <x-lucide-user-plus class="size-5 text-rs-muted" />
            </div>
            <p class="mt-3 text-3xl font-bold tabular-nums text-rs-ink">
                {{ $users['new'] ?? 0 }}
            </p>
            <p class="mt-1 text-xs text-rs-muted">
                Created in selected period
            </p>
        </article>

        {{-- Active Accounts --}}
        <article class="card p-4">
            <div class="flex items-center justify-between">
                <span class="text-sm text-rs-muted">Active Accounts</span>
                <x-lucide-user-check class="size-5 text-rs-muted" />
            </div>
            <p class="mt-3 text-3xl font-bold tabular-nums text-rs-ink">
                {{ $users['active'] ?? 0 }}
            </p>
            <p class="mt-1 text-xs text-rs-muted">
                Currently enabled accounts
            </p>
        </article>

        {{-- Inactive Accounts --}}
        <article class="card p-4">
            <div class="flex items-center justify-between">
                <span class="text-sm text-rs-muted">Inactive Accounts</span>
                <x-lucide-user-x class="size-5 text-rs-muted" />
            </div>
            <p class="mt-3 text-3xl font-bold tabular-nums text-rs-ink">
                {{ $users['inactive'] ?? 0 }}
            </p>
            <p class="mt-1 text-xs text-rs-muted">
                Currently disabled accounts
            </p>
        </article>

    </div>
</section>


  
{{-- Report Analytics --}}
<section class="mb-8">
    <div class="mb-4">
        <h2 class="text-lg font-bold text-rs-ink">Report Analytics</h2>
        <p class="mt-1 text-sm text-rs-muted">
            Select a report to view its statistics and visual analysis.
        </p>
    </div>

    <div class="card p-4 sm:p-5">

        {{-- Report Selection --}}
        <div class="grid gap-3 sm:grid-cols-2 sm:items-end">
            <div class="field">
                <label for="report-type" class="text-sm font-semibold">
                    Select Report
                </label>
                <select
    id="report-type"
    class="input"
>
    <option value="registrations">Account Registration Trends</option>
    <option value="users">User Distribution by Role</option>
</select>
            </div>

            <div class="field">
    <label for="period" class="text-sm font-semibold">
        Filter Period
    </label>

    <form method="GET" action="{{ route('it.dashboard') }}">
        <select
            id="period"
            name="period"
            class="input"
            onchange="this.form.submit()"
        >
            <option value="day" {{ $period === 'day' ? 'selected' : '' }}>
                Day
            </option>

            <option value="week" {{ $period === 'week' ? 'selected' : '' }}>
                Week
            </option>

            <option value="month" {{ $period === 'month' ? 'selected' : '' }}>
                Month
            </option>

            <option value="year" {{ $period === 'year' ? 'selected' : '' }}>
                Year
            </option>
        </select>
    </form>
</div>
        </div>

        {{-- Chart Heading --}}
        <div class="mt-5 border-b border-rs-line pb-3">
            <h3 id="chart-heading" class="font-bold text-rs-ink">
                Accident Reports by Category
            </h3>
            <p class="mt-1 text-xs text-rs-muted">
                Visual breakdown of the selected report.
            </p>
        </div>

        {{-- Chart --}}
        <div class="relative mt-4 h-[320px] w-full sm:h-[380px]">
            <canvas id="report-chart"></canvas>
        </div>

        {{-- Data passed to Chart.js --}}
        <script type="application/json" id="dashboard-chart-data">
    @json($chartData)
</script>

        {{-- Error messages --}}
        <p id="chart-empty" class="hidden py-5 text-center text-sm text-rs-muted">
            No data is currently available for this report.
        </p>

    </div>
</section>


    {{-- Recent Audit Trail --}}
    <section class="card mb-8 mt-10 overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-rs-line p-4">
            <div>
                <h2 class="font-bold text-rs-ink">Recent Audit Trail</h2>
                <p class="mt-1 text-xs text-rs-muted">Latest 8 system activities</p>
            </div>

            <a href="{{ route('it.audit') }}" class="btn btn-outline btn-sm">
                View All Audit Logs
                <x-lucide-arrow-right class="size-4" />
            </a>
        </div>

        @if ($auditError)
            <p class="p-4 text-sm text-red-600">Audit records are currently unavailable.</p>
        @elseif (($recent ?? collect())->isEmpty())
            <p class="p-4 text-sm text-rs-muted">No recent audit activities found.</p>
        @else
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>User ID</th>
                            <th>Name</th>
                            <th>Role</th>
                            <th>Action</th>
                            <th>Details</th>
                            <th>When</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($recent as $entry)
                            <tr>
                                <td class="whitespace-nowrap font-mono text-xs">
                                    {{ $entry->user_id ?? '-' }}
                                </td>
                                <td class="font-semibold">
                                    {{ $entry->full_name ?? '-' }}
                                </td>
                                <td>{{ $entry->role_name ?? '-' }}</td>
                                <td>
                                    <span class="badge badge-progress">
                                        {{ $entry->action }}
                                    </span>
                                </td>
                                <td class="min-w-40">
                                    {{ $entry->details ?? '-' }}
                                </td>
                                <td class="whitespace-nowrap text-xs">
                                    {{ \Illuminate\Support\Carbon::parse($entry->created_at)->format('d M Y, g:i a') }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

</x-layouts.portal>
