@php
    use Illuminate\Support\Carbon;
    use App\Http\Controllers\Police\ViolationController as V;
    $person = $offender['person'] ?? null;
    $case = $offender['case'] ?? null;
    $history = $outcomes->sortByDesc('outcome_date');
    $latest = $history->first();
    $outcomesOffline = in_array('outcomes', $unavailable, true);
@endphp
<x-layouts.portal :title="$violation->violation_id">
    <header class="mb-3">
        <h1 class="text-xl font-bold">{{ $violation->violation_name }}</h1>
        <span class="badge mt-1 {{ $latest ? 'bg-rs-amber text-rs-navy' : 'badge-closed' }}">
            {{ $latest->outcome_type ?? ($outcomesOffline ? 'Outcome unavailable' : 'No outcome yet') }}
        </span>
        <p class="mt-1 text-sm text-rs-muted">{{ $violation->violation_id }} · {{ Carbon::parse($violation->violation_date)->format('D j M Y, g:i a') }}</p>
    </header>

    <div class="grid gap-3 lg:grid-cols-[minmax(0,1.5fr)_minmax(300px,1fr)]">
        <div class="grid min-w-0 content-start gap-3">
            <section class="card" aria-labelledby="details-heading">
                <div class="card-head">
                    <h2 id="details-heading" class="flex items-center gap-2"><x-lucide-tag class="size-4" aria-hidden="true" />Details</h2>
                </div>
                @if ($offenderError)
                    <p class="px-3 pt-3 text-sm text-rs-red">{{ $offenderError }}</p>
                @endif
                <dl class="grid gap-3 p-3 text-sm [overflow-wrap:anywhere] sm:grid-cols-3">
                    <div>
                        <dt class="flex items-center gap-1 text-xs font-semibold uppercase text-rs-muted"><x-lucide-user class="size-4" aria-hidden="true" />Offender</dt>
                        <dd class="mt-1 font-semibold">{{ $person->full_name ?? $violation->offender_name ?? 'Unavailable' }}</dd>
                        @if ($person)
                            <dd class="text-rs-muted">{{ $person->role_name }}</dd>
                            @if ($person->contact_info)
                                <dd class="mt-2 flex items-center gap-1"><x-lucide-phone class="size-4" aria-hidden="true" />{{ $person->contact_info }}</dd>
                            @endif
                        @endif
                    </div>
                    <div>
                        <dt class="flex items-center gap-1 text-xs font-semibold uppercase text-rs-muted"><x-lucide-car class="size-4" aria-hidden="true" />Vehicle</dt>
                        <dd class="mt-1 font-semibold">{{ $person->vehicle_plate_number_id ?? $violation->vehicle_plate ?? ($offenderError ? 'Unavailable' : 'None recorded') }}</dd>
                        @if ($person?->vehicle_model)
                            <dd class="text-rs-muted">{{ $person->vehicle_model }}</dd>
                        @endif
                    </div>
                    <div>
                        <dt class="flex items-center gap-1 text-xs font-semibold uppercase text-rs-muted"><x-lucide-gauge class="size-4" aria-hidden="true" />Offence</dt>
                        <dd class="mt-1 font-semibold">{{ $violation->violation_name }}</dd>
                        @if ($violation->type_description)
                            <dd class="text-rs-muted">{{ $violation->type_description }}</dd>
                        @endif
                    </div>
                    <div class="sm:col-span-3">
                        <dt class="flex items-center gap-1 text-xs font-semibold uppercase text-rs-muted"><x-lucide-file-text class="size-4" aria-hidden="true" />{{ $violation->case_id ? 'Case description' : 'Violation description' }}</dt>
                        <dd class="mt-1 whitespace-pre-line">{{ $violation->description ?: 'No description recorded.' }}</dd>
                    </div>
                </dl>
            </section>

            <section class="card min-w-0" aria-labelledby="evidence-heading">
                <div class="card-head">
                    <h2 id="evidence-heading">Evidence</h2>
                    <button type="button" class="btn btn-outline btn-sm" data-dialog-open="evidence-dialog"><x-lucide-plus aria-hidden="true" />Upload</button>
                </div>
                @if (in_array('evidence', $unavailable, true))
                    <p class="p-3 text-sm text-rs-muted">Evidence unavailable.</p>
                @elseif ($evidence->isEmpty())
                    <p class="p-3 text-sm text-rs-muted">No evidence yet, such as a photo, speed camera reading or breathalyser result.</p>
                @else
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead><tr><th scope="col">Type</th><th scope="col">Description</th><th scope="col">Added</th><th scope="col" class="text-right">Action</th></tr></thead>
                            <tbody>
                            @foreach ($evidence as $e)
                                <tr>
                                    <td class="whitespace-nowrap font-semibold">{{ $e->evidence_type }}</td>
                                    <td class="min-w-40 [overflow-wrap:anywhere]">{{ $e->description ?: '-' }}</td>
                                    <td class="whitespace-nowrap tabular-nums">{{ Carbon::parse($e->uploaded_at)->format('j M Y') }}</td>
                                    <td class="text-right"><x-open-button :href="route('police.violations.evidence.file', [$violation->violation_id, $e->violation_evidence_id])" new-tab :label="$e->violation_evidence_id" /></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>

        <div class="grid min-w-0 content-start gap-3">
            @if ($violation->case_id)
                <section class="card" aria-labelledby="case-heading">
                    <div class="card-head"><h2 id="case-heading">Linked Accident Case</h2></div>
                    <div class="flex items-start gap-2 p-3 text-sm [overflow-wrap:anywhere]">
                        <x-lucide-briefcase class="mt-1 size-4 shrink-0" aria-hidden="true" />
                        <div>
                            <a href="{{ route('police.cases.show', $violation->case_id) }}" class="font-semibold text-rs-blue hover:underline">
                                {{ $violation->case_id }}@if ($case): {{ $case->case_name }}@endif
                            </a>
                            @if ($incident)
                                <p class="mt-1 text-rs-muted">Incident: {{ $incident }}</p>
                            @endif
                        </div>
                    </div>
                </section>
            @endif
            @if ($violation->activity_id)
                <section class="card" aria-labelledby="activity-heading">
                    <div class="card-head"><h2 id="activity-heading">Linked Enforcement Activity</h2></div>
                    <div class="p-3 text-sm [overflow-wrap:anywhere]">
                        <a href="{{ route('police.patrols.show', $violation->activity_id) }}" class="font-semibold text-rs-blue hover:underline">{{ $violation->activity_id }}: {{ $violation->activity_name }}</a>
                    </div>
                </section>
            @endif

            <section class="card border-rs-amber" aria-labelledby="outcome-heading">
                <div class="card-head">
                    <h2 id="outcome-heading">Outcome</h2>
                    <button type="button" class="btn btn-sm {{ $outcomes->isEmpty() ? 'btn-primary' : 'btn-outline' }}" data-dialog-open="outcome-dialog">
                        <x-lucide-plus aria-hidden="true" />{{ $outcomes->isEmpty() ? 'Record outcome' : 'Add another outcome' }}</button>
                </div>
                @if ($outcomesOffline)
                    <p class="p-3 text-sm text-rs-muted">Outcome history unavailable.</p>
                @elseif ($outcomes->isEmpty())
                    <p class="p-3 text-sm text-rs-muted">No outcome yet. Record whether a summons was issued, a warning given, the vehicle impounded or the case sent to court.</p>
                @else
                    <ul class="grid gap-2 p-3">
                        @foreach ($history as $o)
                            <li class="rounded-md border-l-4 border-rs-amber bg-rs-amber-100 px-3 py-2 [overflow-wrap:anywhere]">
                                <p class="font-semibold">{{ $o->outcome_type }}</p>
                                <p class="text-sm text-rs-muted">{{ Carbon::parse($o->outcome_date)->format('j M Y') }} · recorded by {{ $names[$o->recorded_by_traffic_police_id] ?? 'an officer' }}</p>
                                @if ($o->description)<p class="mt-1 text-sm">{{ $o->description }}</p>@endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    </div>

    <x-dialog id="outcome-dialog" title="Record the outcome of {{ $violation->violation_id }}" bag="outcome">
        <form method="POST" action="{{ route('police.violations.outcomes', $violation->violation_id) }}" class="grid gap-3 p-4" data-submitting="Saving...">
            @csrf
            <div class="grid gap-3 sm:grid-cols-2">
                <div class="field">
                    <label for="outcome_type">Outcome</label>
                    <select id="outcome_type" name="outcome_type" autofocus class="input">
                        @foreach (V::OUTCOME_TYPES as $t)<option value="{{ $t }}" @selected(old('outcome_type') === $t)>{{ $t }}</option>@endforeach
                    </select>
                </div>
            </div>
            <div class="field">
                <label for="outcome-description">Notes</label>
                <input id="outcome-description" name="description" type="text" maxlength="500" class="input" value="{{ old('description') }}" placeholder="e.g. Summons no. MLK123456, or Ayer Keroh Magistrate's Court, 12 Jan 2027">
            </div>
            <div class="flex flex-wrap justify-end gap-3">
                <button type="button" class="btn btn-outline" data-dialog-close>Cancel</button>
                <button type="submit" class="btn btn-primary"><span data-label>Save outcome</span></button>
            </div>
        </form>
    </x-dialog>

    <x-dialog id="evidence-dialog" title="Upload evidence for {{ $violation->violation_id }}" bag="evidence">
        <form method="POST" action="{{ route('police.violations.evidence', $violation->violation_id) }}" enctype="multipart/form-data" class="grid gap-3 p-4" data-submitting="Uploading...">
            @csrf
            <div class="field">
                <label for="v-evidence-file">File <span class="text-rs-red" aria-hidden="true">*</span></label>
                <input id="v-evidence-file" name="file" type="file" required autofocus accept=".jpg,.jpeg,.png,.webp,.pdf" class="input py-2"
                       aria-describedby="v-evidence-help @error('file', 'evidence') v-evidence-error @enderror" @error('file', 'evidence') aria-invalid="true" @enderror>
                <p id="v-evidence-help" class="field-help">A photo (JPG, PNG, WebP) or a PDF, up to 20 MB.</p>
                @error('file', 'evidence') <p id="v-evidence-error" class="field-error">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="v-evidence-type">Type</label>
                <select id="v-evidence-type" name="evidence_type" class="input">
                    @foreach (V::EVIDENCE_TYPES as $t)<option value="{{ $t }}" @selected(old('evidence_type') === $t)>{{ $t }}</option>@endforeach
                </select>
            </div>
            <div class="field">
                <label for="v-evidence-description">Description</label>
                <input id="v-evidence-description" name="description" type="text" maxlength="500" class="input" value="{{ old('description') }}">
            </div>
            <div class="flex flex-wrap justify-end gap-3">
                <button type="button" class="btn btn-outline" data-dialog-close>Cancel</button>
                <button type="submit" class="btn btn-primary"><span data-label>Upload</span></button>
            </div>
        </form>
    </x-dialog>
</x-layouts.portal>