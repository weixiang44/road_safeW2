@props(['title', 'heading' => null, 'subheading' => null])

@php
    $user = auth()->user();
    // Only pages that exist are listed. Each role sees its own menu inside the same frame.
    $menu = match ($user->roleKey()) {
        'police', 'senior_police' => [
            // The hotspot map lives on the dashboard; its full-size page counts as part of it.
            ['Dashboard', 'police.dashboard', 'layout-dashboard', 'police.dashboard|police.map'],
            ['Accident reports', 'police.reports.index', 'file-warning', 'police.reports.*'],
            ['Cases', 'police.cases.index', 'folder-open', 'police.cases.*'],
            ...($user->isSeniorPolice() ? [
            ['Case analysis', 'police.analysis.index', 'chart-column', 'police.analysis.*'],] : []),
            ['Enforcement', 'police.patrols.index', 'calendar-clock', 'police.patrols.*'],
            ['Violations', 'police.violations.index', 'ticket', 'police.violations.*'],
        ],
        'inspector' => [
            ['Dashboard', 'inspector.dashboard', 'layout-dashboard', 'inspector.dashboard|inspector.map'],
            ['Inspections', 'inspector.inspections.index', 'clipboard-check', 'inspector.inspections.*'],
            ['Maintenance', 'inspector.actions', 'traffic-cone', 'inspector.actions'],
            ['Report', 'inspector.report', 'file-text', 'inspector.report'],
        ],
        
        'it' => [
    ['Audit trail', 'it.audit', 'scroll-text', 'it.audit*'],
    ['User management', 'it.users.index', 'users', 'it.users.*'],
    ['Database maintenance', 'it.backups', 'database-backup', 'it.backups*'],
    ['Inspection report', 'it.report', 'file-text', 'it.report'],
],
        default => [
            ['Dashboard', 'reports.dashboard', 'layout-dashboard', 'reports.dashboard'],
            ['My reports', 'reports.mine', 'file-text', 'reports.mine|reports.show|reports.create'],
        ],
    };
@endphp
<!doctype html>
<html lang="en">
<head>
    <x-head :title="$title" />
</head>
<body class="min-h-dvh lg:grid lg:grid-cols-[220px_1fr]">
<a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-md focus:bg-white focus:px-4 focus:py-2 focus:font-semibold">Skip to content</a>

<aside class="bg-rs-navy text-[#d5deeb] lg:sticky lg:top-0 lg:flex lg:h-dvh lg:flex-col">
    <div class="flex items-center justify-between gap-3 px-3 py-2.5 lg:px-4 lg:pt-4">
        <a href="{{ route($user->homeRoute()) }}">
            <img src="{{ asset('images/logo-dark.svg') }}" alt="RoadSafe Melaka, portal home" width="162" height="40" class="h-9 w-auto">
        </a>
        <button type="button" class="btn btn-sm border-white/20 bg-transparent text-white hover:bg-white/10 lg:hidden"
                data-nav-toggle aria-controls="portal-nav" aria-expanded="false">
            <x-lucide-menu aria-hidden="true" /> Menu
        </button>
    </div>

    <div id="portal-nav" class="hidden px-2 pb-3 lg:flex lg:flex-1 lg:flex-col">
        <p class="mt-3 px-2 text-xs font-semibold text-rs-navy-200">{{ $user->roleLabel() }}</p>
        <nav aria-label="Portal" class="mt-1">
            <ul class="grid gap-0.5">
                @foreach ($menu as [$label, $route, $icon, $pattern])
                    @php($active = request()->routeIs(...explode('|', $pattern)))
                    <li>
                        <a href="{{ route($route) }}" @if ($active) aria-current="page" @endif
                           @class([
                               'flex min-h-11 items-center gap-2.5 rounded-control px-2.5 text-[15px] font-semibold transition-colors lg:min-h-9',
                               'bg-rs-amber text-rs-ink' => $active,
                               'hover:bg-white/10 hover:text-white' => ! $active,
                           ])>
                            <x-dynamic-component :component="'lucide-'.$icon" class="size-[18px]" aria-hidden="true" />
                            {{ $label }}
                        </a>
                    </li>
                @endforeach
            </ul>
        </nav>

        <div class="mt-4 border-t border-white/10 pt-3 lg:mt-auto">
            <div class="flex items-center gap-2.5 px-2">
                <span class="grid size-8 shrink-0 place-items-center rounded-full bg-rs-amber font-display text-sm font-bold text-rs-ink" aria-hidden="true">{{ $user->initials() }}</span>
                <span class="min-w-0">
                    <span class="block truncate font-semibold text-white" title="{{ $user->full_name }}">{{ $user->full_name }}</span>
                    <span class="block text-xs text-rs-navy-200">{{ $user->roleLabel() }}</span>
                </span>
            </div>
            <form method="POST" action="{{ route('logout') }}" class="mt-2" data-no-confirm>
                @csrf
                <button type="submit" class="flex min-h-11 w-full items-center gap-2.5 rounded-control px-2.5 text-[15px] font-semibold hover:bg-white/10 hover:text-white lg:min-h-9">
                    <x-lucide-log-out class="size-[18px]" aria-hidden="true" /> Sign out
                </button>
            </form>
        </div>
    </div>
</aside>

<main id="main" class="min-w-0 px-4 py-3 lg:px-6">
    @if ($heading)
        <header class="mb-3 flex flex-wrap items-end justify-between gap-2">
            <div>
                <h1 class="text-xl font-bold">{{ $heading }}</h1>
                @if ($subheading)
                    <p class="text-sm text-rs-muted">{{ $subheading }}</p>
                @endif
                <div class="lane-line mt-2" aria-hidden="true"></div>
            </div>
            {{-- A page's main action, beside its title. --}}
            @isset($actions)<div class="flex flex-wrap gap-2">{{ $actions }}</div>@endisset
        </header>
    @endif
    <x-flash />
    {{ $slot }}
</main>
<x-confirm />
</body>
</html>
