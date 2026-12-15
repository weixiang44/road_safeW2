@php
    use Illuminate\Support\Carbon;
    // The automatic backup counts as running if one was made in the last 26 hours.
    $autoOn = $lastAuto && $lastAuto['created']->gt(now()->subHours(26));
    $size = fn ($bytes) => $bytes >= 1048576 ? number_format($bytes / 1048576, 2).' MB' : number_format($bytes / 1024, 2).' KB';
@endphp
<x-layouts.portal title="Database maintenance">
    <header class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <span class="grid size-11 place-items-center rounded-[10px] bg-rs-navy text-white" aria-hidden="true"><x-lucide-database-backup class="size-6" /></span>
            <h1 class="text-2xl font-bold">Database maintenance</h1>
        </div>
        @if ($autoOn)
            <p class="inline-flex items-center gap-2 rounded-full bg-rs-green px-3.5 py-1.5 text-sm font-semibold text-white">
                <x-lucide-clock class="size-4" aria-hidden="true" />Auto-schedule: Active (daily 12:00 AM)</p>
        @else
            <p class="inline-flex items-center gap-2 rounded-full bg-rs-amber-100 px-3.5 py-1.5 text-sm font-semibold text-rs-amber-ink">
                <x-lucide-clock class="size-4" aria-hidden="true" />Auto-schedule: daily 12:00 AM ·
                {{ $lastAuto ? 'last ran '.$lastAuto['created']->format('j M, g:i a') : 'has not run yet' }}</p>
        @endif
    </header>

    <div class="grid gap-3 md:grid-cols-2">
        <section class="card flex flex-col items-center p-4 text-center" aria-labelledby="manual-heading">
            <span class="grid size-14 place-items-center rounded-full bg-rs-blue-100 text-rs-blue" aria-hidden="true"><x-lucide-file-output class="size-7" /></span>
            <h2 id="manual-heading" class="mt-4 text-xl font-semibold">Manual backup</h2>
            <p class="mt-1 text-rs-muted">Save a copy of all RoadSafe records now.</p>
            <form method="POST" action="{{ route('it.backups.store') }}" class="mt-3 w-full" data-submitting="Backing up...">
                @csrf
                <button type="submit" class="btn btn-primary min-h-12 w-full text-base"><x-lucide-database-backup aria-hidden="true" /><span data-label>Run backup now</span></button>
            </form>
        </section>

        <section class="card flex flex-col items-center p-4 text-center" aria-labelledby="restore-heading">
            <span class="grid size-14 place-items-center rounded-full bg-rs-green-100 text-rs-green" aria-hidden="true"><x-lucide-rotate-ccw class="size-7" /></span>
            <h2 id="restore-heading" class="mt-4 text-xl font-semibold">Restore recovery</h2>
            @if ($files->isEmpty())
                <p class="mt-3 w-full rounded-md border border-rs-line bg-rs-canvas px-3 py-2 text-sm text-rs-muted">No backups yet. Run a backup first.</p>
            @else
                <p class="mt-3 w-full rounded-md border border-[#f5d77a] bg-rs-amber-100 px-3 py-2 text-left text-sm text-rs-amber-ink">
                    {{-- RoadSafe v2 — Warn IT before confirmation that PostgreSQL recovery is separate. --}}
                    <strong>Replaces eligible records</strong> with the copy you choose. The audit trail is kept. Traffic Enforcement requires separate recovery on the Ubuntu VM.</p>
                <form method="POST" action="{{ route('it.backups.restore') }}" id="restore-form" class="mt-4 grid w-full gap-3 text-left" data-submitting="Restoring...">
                    @csrf
                    <div class="field">
                        <label for="restore-file">Backup to restore</label>
                        <select id="restore-file" name="file" class="input" @error('file') aria-invalid="true" aria-describedby="restore-file-error" @enderror>
                            @foreach ($files as $f)<option value="{{ $f['name'] }}">{{ $f['created']->format('j M Y, g:i a') }} ({{ $f['type'] }})</option>@endforeach
                        </select>
                        @error('file') <p id="restore-file-error" class="field-error">{{ $message }}</p> @enderror
                        @error('confirm') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <button type="button" class="btn btn-outline min-h-12 w-full text-base" data-dialog-open="restore-dialog"><x-lucide-rotate-ccw aria-hidden="true" />Restore</button>
                </form>
            @endif
        </section>
    </div>

    <section class="card mt-4 min-w-0" aria-labelledby="history-heading">
        <div class="card-head">
            <h2 id="history-heading" class="flex items-center gap-2"><x-lucide-list class="size-5 text-rs-muted" aria-hidden="true" />Backup history</h2>
            <span class="text-sm text-rs-muted">{{ $files->count() }} {{ Str::plural('file', $files->count()) }} found</span>
        </div>
        @if ($files->isEmpty())
            <p class="p-3 text-center text-sm text-rs-muted">No backups yet. Run the first one above.</p>
        @else
            <div class="table-wrap">
                <table class="data-table">
                    <thead><tr><th scope="col">Filename</th><th scope="col">Type</th><th scope="col">Date created</th><th scope="col">Size</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                    @foreach ($files as $f)
                        <tr>
                            <td class="font-semibold [overflow-wrap:anywhere]">{{ $f['name'] }}</td>
                            <td><span @class(['inline-flex rounded-md px-2 py-0.5 text-[13px] font-semibold text-white', 'bg-rs-navy-600' => $f['type'] === 'Auto', 'bg-rs-blue' => $f['type'] === 'Manual'])>{{ $f['type'] }}</span></td>
                            <td class="whitespace-nowrap tabular-nums">{{ $f['created']->format('M j, Y | h:i A') }}</td>
                            <td class="whitespace-nowrap tabular-nums">{{ $size($f['size']) }}</td>
                            <td class="whitespace-nowrap text-right">
                                <a href="{{ route('it.backups.download', $f['name']) }}" class="btn btn-outline btn-sm"><x-lucide-download aria-hidden="true" />Download<span class="sr-only"> {{ $f['name'] }}</span></a>
                                <button type="button" class="btn btn-outline btn-sm" data-dialog-open="delete-{{ $loop->index }}"><x-lucide-trash-2 aria-hidden="true" /><span class="sr-only">Delete {{ $f['name'] }}</span></button>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    @if ($files->isNotEmpty())
        <x-dialog id="restore-dialog" title="Restore this backup?">
            <div class="grid gap-3 p-4">
                <p>Traffic Enforcement stays unchanged. Records in the other selected databases will be replaced. Anything added since that backup will be lost. Run a fresh backup first if you may need today's data.</p>
                <label for="restore-confirm" class="flex min-h-11 items-center gap-2.5 font-semibold">
                    <input id="restore-confirm" type="checkbox" name="confirm" value="1" form="restore-form" class="size-5 accent-rs-red">I understand eligible records will be replaced</label>
                <div class="flex flex-wrap justify-end gap-3">
                    <button type="button" class="btn btn-outline" data-dialog-close autofocus>Keep current records</button>
                    <button type="submit" form="restore-form" class="btn btn-danger">Restore</button>
                </div>
            </div>
        </x-dialog>
        @foreach ($files as $f)
            <x-dialog id="delete-{{ $loop->index }}" title="Delete this backup?">
                <form method="POST" action="{{ route('it.backups.destroy', $f['name']) }}" class="grid gap-3 p-4">
                    @csrf @method('DELETE')
                    <p><strong>{{ $f['name'] }}</strong> will be removed from this computer. This cannot be undone.</p>
                    <div class="flex flex-wrap justify-end gap-3">
                        <button type="button" class="btn btn-outline" data-dialog-close autofocus>Keep it</button>
                        <button type="submit" class="btn btn-danger">Delete backup</button>
                    </div>
                </form>
            </x-dialog>
        @endforeach
    @endif
</x-layouts.portal>
