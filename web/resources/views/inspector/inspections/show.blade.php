@php
    use Illuminate\Support\Carbon;
    use App\Http\Controllers\Inspector\InspectionController as I;
    $when = Carbon::parse($inspection->inspection_date);
    $canRecord = in_array($inspection->status, ['In Progress', 'Completed'], true);
    $requested = $inspection->status === 'Requested';
    $statusButtons = ['In Progress' => ['Start inspection', 'btn-primary', 'play'], 'Completed' => ['Mark completed', 'btn-primary', 'circle-check'], 'Cancelled' => ['Cancel inspection', 'btn-outline', 'ban']];
@endphp
<x-layouts.portal :title="$inspection->schedule_id" :heading="$inspection->location_area"
                  :subheading="$inspection->schedule_id.' · '.($requested ? 'requested '.$when->format('j M Y') : $when->format('D j M Y, g:i a').' · '.($names[$inspection->inspector_id] ?? ''))">
    <nav aria-label="Breadcrumb" class="-mt-1 mb-2 text-sm"><a href="{{ route('inspector.inspections.index') }}" class="font-semibold text-rs-blue underline">Inspections</a>
        <span class="text-rs-muted">/ {{ $inspection->schedule_id }}</span></nav>
    <style>
    .card-head { background: #f2b705; border-radius: inherit; border-bottom-left-radius: 0; border-bottom-right-radius: 0; }
h1, h2 { text-transform: capitalize; }
</style>
    <section class="card mb-4 flex flex-wrap items-center justify-between gap-3 p-4" aria-labelledby="status-heading">
        <div>
            <h2 id="status-heading" class="text-sm font-semibold text-rs-muted">1. Status</h2>
            <div class="mt-1.5 flex flex-wrap items-center gap-3">
                <x-status-badge :status="$inspection->status" class="text-sm" />
                <span class="text-sm text-rs-muted">{{ $hazards->count() }} {{ Str::plural('hazard', $hazards->count()) }} recorded</span>
            </div>
        </div>
        @if ($next || $requested)
            <div class="flex flex-wrap gap-3">
                @if ($requested)
                    <button type="button" class="btn btn-primary" data-dialog-open="accept-dialog"><x-lucide-calendar-check aria-hidden="true" />Take this request</button>
                @endif
                @foreach ($next as $status)
                    @php([$label, $class, $icon] = $statusButtons[$status])
                    @if ($status === 'Cancelled')
                        <button type="button" class="btn {{ $class }}" data-dialog-open="cancel-dialog"><x-dynamic-component :component="'lucide-'.$icon" aria-hidden="true" />{{ $label }}</button>
                    @else
                        <form method="POST" action="{{ route('inspector.inspections.status', $inspection->schedule_id) }}" data-submitting="Saving...">
                            @csrf
                            <input type="hidden" name="status" value="{{ $status }}">
                            <button type="submit" class="btn {{ $class }}"><x-dynamic-component :component="'lucide-'.$icon" aria-hidden="true" /><span data-label>{{ $label }}</span></button>
                        </form>
                    @endif
                @endforeach
            </div>
        @endif
    </section>

    @if ($inspection->request_note)
        <section class="card mb-4 border-l-4 border-l-rs-amber p-4" aria-labelledby="request-heading">
            <h2 id="request-heading" class="text-sm font-semibold text-rs-muted">Request from traffic police</h2>
            <p class="mt-1 [overflow-wrap:anywhere]">"{{ $inspection->request_note }}"</p>
            <p class="mt-1 text-sm text-rs-muted">{{ $names[$inspection->requested_by] ?? 'Traffic police' }}@if ($inspection->case_id), case {{ $inspection->case_id }}@endif</p>
        </section>
    @endif

        <div class="grid gap-3">
        <section class="card min-w-0 self-start" aria-labelledby="hazards-heading">
            <div class="card-head">
<h2 id="hazards-heading">3. Hazards found</h2>                @if ($canRecord)
                    <button type="button" class="btn btn-primary btn-sm" data-dialog-open="hazard-dialog"><x-lucide-triangle-alert aria-hidden="true" />Record a hazard</button>
                @endif
            </div>
            @if ($hazards->isEmpty())
                <p class="p-3 text-sm text-rs-muted">
                    @if ($requested) Take the request and book a date first.
                    @elseif ($inspection->status === 'Scheduled') Start the inspection on site to record hazards here.
                    @elseif ($inspection->status === 'Cancelled') This inspection was cancelled.
                    @else No hazards recorded. If the road is safe, mark the inspection completed.
                    @endif
                </p>
            @else
                <ul class="px-3 pb-1">
                    @foreach ($hazards as $h)
                        @php($hazardActions = $actions->get($h->hazard_id, collect()))
                        <li id="hazard-{{ $h->hazard_id }}" class="scroll-mt-20 border-t border-rs-line py-2 first:border-t-0">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="font-semibold">{{ $h->hazard_type }} <span class="font-normal text-rs-muted">· {{ $h->hazard_id }}</span></p>
                                    @if ($h->description)<p class="text-sm">{{ $h->description }}</p>@endif
                                    <p class="text-sm text-rs-muted">Found {{ Carbon::parse($h->reported_at)->format('j M Y, g:i a') }} ·
                                        <a href="https://www.google.com/maps?q={{ $h->latitude }},{{ $h->longitude }}" target="_blank" rel="noopener" class="inline-flex min-h-11 items-center font-semibold text-rs-blue underline">Open in Google Maps<span class="sr-only"> (opens in a new tab)</span></a></p>
                                    @if ($h->image_url)
                                        <a href="{{ route('inspector.hazards.photo', $h->hazard_id) }}" target="_blank" rel="noopener" class="inline-flex min-h-11 items-center text-sm font-semibold text-rs-blue underline">
                                            View photo<span class="sr-only"> of {{ $h->hazard_id }} (opens in a new tab)</span></a>
                                    @endif
                                </div>
                                <x-severity-badge :level="$h->severity_level" />
                            </div>

                            <div class="mt-2 rounded-md bg-rs-canvas p-3">
                                <p class="text-sm font-semibold">Maintenance requests</p>
                                @forelse ($hazardActions as $a)
                                    <div class="mt-2 flex flex-wrap items-start justify-between gap-2 text-sm">
                                        <div class="min-w-0">
                                            <p>{{ $a->action_details }}</p>
                                            <p class="text-rs-muted">{{ $a->assigned_to ? $a->assigned_to.', ' : '' }}{{ $a->assigned_agency }}</p>
                                            @if ($a->completed_at)<p class="text-rs-muted">Done {{ Carbon::parse($a->completed_at)->format('j M Y, g:i a') }}</p>@endif
                                        </div>
                                        <x-status-badge :status="$a->action_status" />
                                    </div>
                                @empty
                                    <p class="mt-1 text-sm text-rs-muted">None yet.@if ($h->severity_level === 'Critical') A critical hazard must be made safe within 24 hours.@elseif ($h->severity_level !== 'Low') A {{ strtolower($h->severity_level) }} hazard usually needs one.@endif</p>
                                @endforelse
                                <button type="button" class="btn btn-outline btn-sm mt-3" data-dialog-open="action-dialog-{{ $h->hazard_id }}">Send maintenance request<span class="sr-only"> for {{ $h->hazard_id }}</span></button>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

                <div class="grid content-start gap-3" style="order: -1;">
            <section class="card overflow-hidden" aria-labelledby="case-heading">
                <div class="card-head"><h2 id="case-heading">{{ $inspection->case_id ? '2. Accident case' : '2. Routine check' }}</h2></div>
                @if (! $inspection->case_id)
                    <p class="p-3 text-sm text-rs-muted">Not linked to an accident case.</p>
                @elseif ($caseError)
                    <x-db-error :message="$caseError" />
                @elseif ($case)
                    @if ($spot)
                        <div data-point-map data-lat="{{ $spot->latitude }}" data-lng="{{ $spot->longitude }}" class="h-52" role="region" aria-label="Accident spot at {{ $spot->location_description }}"></div>
                    @endif
                    <dl class="grid gap-2 p-4 text-sm">
                        <div class="flex justify-between gap-2"><dt class="text-rs-muted">Case</dt><dd class="font-semibold">{{ $case->case_id }}</dd></div>
                        <div class="flex justify-between gap-2"><dt class="text-rs-muted">Name</dt><dd class="text-right">{{ $case->case_name }}</dd></div>
                        <div class="flex justify-between gap-2"><dt class="text-rs-muted">Status</dt><dd><x-status-badge :status="$case->case_status_name" /></dd></div>
                        @if ($spot)<div class="flex justify-between gap-2"><dt class="text-rs-muted">Accident spot</dt><dd class="text-right">{{ $spot->location_description }}</dd></div>@endif
                    </dl>
                @endif
            </section>
        </div>
    </div>

    @if ($canRecord)
        <x-dialog id="hazard-dialog" title="Record a hazard at {{ $inspection->location_area }}" bag="hazard">
            <form method="POST" action="{{ route('inspector.inspections.hazards', $inspection->schedule_id) }}" enctype="multipart/form-data" class="grid gap-3 p-4" data-submitting="Saving...">
                @csrf
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="field">
                        <label for="hazard_type">Hazard</label>
                        <select id="hazard_type" name="hazard_type" autofocus class="input">
                            @foreach (I::HAZARD_TYPES as $t)<option value="{{ $t }}" @selected(old('hazard_type') === $t)>{{ $t }}</option>@endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="severity_level">Severity</label>
                        <select id="severity_level" name="severity_level" class="input">
                            @foreach (I::SEVERITIES as $s)<option value="{{ $s }}" @selected(old('severity_level', 'Medium') === $s)>{{ $s }}</option>@endforeach
                        </select>
                    </div>
                </div>
                <fieldset class="grid gap-3">
                    <legend class="text-sm font-semibold">Where exactly</legend>
                    <input id="hazard-lat" name="latitude" type="hidden" value="{{ old('latitude', $spot->latitude ?? '') }}">
                    <input id="hazard-lng" name="longitude" type="hidden" value="{{ old('longitude', $spot->longitude ?? '') }}">
                    <div data-pick-map data-lat-input="hazard-lat" data-lng-input="hazard-lng" data-status="hazard-geo-status"
                         class="h-64 rounded-md border border-rs-line" role="region" aria-label="Map: tap where the hazard is"></div>
                    @error('latitude', 'hazard') <p class="field-error">{{ $message }}</p> @enderror
                    <div class="flex flex-wrap items-center gap-3">
                        <button type="button" class="btn btn-outline btn-sm" data-geolocate data-lat-input="hazard-lat" data-lng-input="hazard-lng" data-status="hazard-geo-status">
                            <x-lucide-locate aria-hidden="true" />Use my current location</button>
                        <p id="hazard-geo-status" class="text-sm text-rs-muted" role="status" aria-live="polite">
                            {{ $spot ? 'The pin starts at the accident spot. Tap the map to move it.' : 'Tap the map where the hazard is.' }}</p>
                    </div>
                    <div class="field">
                        <label for="hazard-place">Description <span class="text-rs-red" aria-hidden="true">*</span></label>
                        <input id="hazard-place" name="description" type="text" required maxlength="500" class="input" value="{{ old('description') }}"
                               placeholder="e.g. Pothole in the left lane, 50 m before the Ayer Keroh traffic lights"
                               @error('description', 'hazard') aria-invalid="true" aria-describedby="hazard-place-error" @enderror>
                        @error('description', 'hazard') <p id="hazard-place-error" class="field-error">{{ $message }}</p> @enderror
                    </div>
                </fieldset>
                <div class="field">
                    <label for="hazard-photo">Photo <span class="font-normal text-rs-muted">(optional)</span></label>
                    <input id="hazard-photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp" class="input py-2"
                           aria-describedby="hazard-photo-help @error('photo', 'hazard') hazard-photo-error @enderror" @error('photo', 'hazard') aria-invalid="true" @enderror>
                    <p id="hazard-photo-help" class="field-help">JPG, PNG or WebP, up to 10 MB.</p>
                    @error('photo', 'hazard') <p id="hazard-photo-error" class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="flex flex-wrap justify-end gap-3">
                    <button type="button" class="btn btn-outline" data-dialog-close>Cancel</button>
                    <button type="submit" class="btn btn-primary"><span data-label>Save hazard</span></button>
                </div>
            </form>
        </x-dialog>
    @endif

    @foreach ($hazards as $h)
        <x-dialog id="action-dialog-{{ $h->hazard_id }}" title="Maintenance request: {{ $h->hazard_type }} ({{ $h->severity_level }})" :bag="'action-'.$h->hazard_id">
            <form method="POST" action="{{ route('inspector.hazards.actions', $h->hazard_id) }}" class="grid gap-3 p-4" data-submitting="Sending...">
                @csrf
                <div class="field">
                    <label for="details-{{ $h->hazard_id }}">Repair needed <span class="text-rs-red" aria-hidden="true">*</span></label>
                    <textarea id="details-{{ $h->hazard_id }}" name="action_details" rows="3" required maxlength="500" autofocus class="input"
                              placeholder="e.g. Patch and resurface the damaged section"
                              @error('action_details', 'action-'.$h->hazard_id) aria-invalid="true" aria-describedby="details-{{ $h->hazard_id }}-error" @enderror>{{ $errors->getBag('action-'.$h->hazard_id)->any() ? old('action_details') : '' }}</textarea>
                    @error('action_details', 'action-'.$h->hazard_id) <p id="details-{{ $h->hazard_id }}-error" class="field-error">{{ $message }}</p> @enderror
                </div>
                @php($bag = $errors->getBag('action-'.$h->hazard_id))
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="field sm:col-span-2">
                        <label for="agency-{{ $h->hazard_id }}">Agency responsible</label>
                        <select id="agency-{{ $h->hazard_id }}" name="assigned_agency" class="input">
                            @foreach (I::AGENCIES as $agency)<option value="{{ $agency }}" @selected($bag->any() && old('assigned_agency') === $agency)>{{ $agency }}</option>@endforeach
                        </select>
                    </div>
                    <div class="field sm:col-span-2">
                        <label for="team-{{ $h->hazard_id }}">Team or contractor <span class="text-rs-red" aria-hidden="true">*</span></label>
                        <input id="team-{{ $h->hazard_id }}" name="assigned_to" type="text" required maxlength="150" class="input" value="{{ $bag->any() ? old('assigned_to') : '' }}"
                               placeholder="e.g. JKR Melaka Tengah road crew B"
                               @error('assigned_to', 'action-'.$h->hazard_id) aria-invalid="true" aria-describedby="team-{{ $h->hazard_id }}-error" @enderror>
                        @error('assigned_to', 'action-'.$h->hazard_id) <p id="team-{{ $h->hazard_id }}-error" class="field-error">{{ $message }}</p> @enderror
                    </div>
                </div>
                <div class="flex flex-wrap justify-end gap-3">
                    <button type="button" class="btn btn-outline" data-dialog-close>Cancel</button>
                    <button type="submit" class="btn btn-primary"><span data-label>Send maintenance request</span></button>
                </div>
            </form>
        </x-dialog>
    @endforeach

    @if ($requested)
        <x-dialog id="accept-dialog" title="Take {{ $inspection->schedule_id }}" bag="accept">
            <form method="POST" action="{{ route('inspector.inspections.accept', $inspection->schedule_id) }}" class="grid gap-3 p-4" data-submitting="Saving...">
                @csrf
                <div class="field">
                    <label for="accept-date">When will you inspect?</label>
                    <input id="accept-date" name="inspection_date" type="datetime-local" autofocus class="input" min="{{ today()->format('Y-m-d\TH:i') }}"
                           value="{{ old('inspection_date', today()->addDay()->setTime(10, 0)->format('Y-m-d\TH:i')) }}"
                           @error('inspection_date', 'accept') aria-invalid="true" aria-describedby="accept-date-error" @enderror>
                    @error('inspection_date', 'accept') <p id="accept-date-error" class="field-error">{{ $message }}</p> @enderror
                </div>
                <p class="text-sm text-rs-muted">The inspection becomes yours. When you complete it, your findings are added to the case's investigation log for the police.</p>
                <div class="flex flex-wrap justify-end gap-3">
                    <button type="button" class="btn btn-outline" data-dialog-close>Cancel</button>
                    <button type="submit" class="btn btn-primary"><span data-label>Schedule it</span></button>
                </div>
            </form>
        </x-dialog>
    @endif

    @if (in_array('Cancelled', $next, true))
        <x-dialog id="cancel-dialog" title="Cancel {{ $inspection->schedule_id }}?">
            <form method="POST" action="{{ route('inspector.inspections.status', $inspection->schedule_id) }}" class="grid gap-3 p-4" data-submitting="Cancelling...">
                @csrf
                <input type="hidden" name="status" value="Cancelled">
                <p>A cancelled inspection cannot be restarted. Schedule a new one if the road still needs checking.</p>
                <div class="flex flex-wrap justify-end gap-3">
                    <button type="button" class="btn btn-outline" data-dialog-close autofocus>Keep it</button>
                    <button type="submit" class="btn btn-danger"><span data-label>Cancel inspection</span></button>
                </div>
            </form>
        </x-dialog>
    @endif
</x-layouts.portal>
