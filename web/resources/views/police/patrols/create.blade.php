<x-layouts.portal title="Enforcement Planning" heading="Enforcement Planning" subheading="Choose where and when, and who is on duty.">
    <style>
        header > div:has(> button[form="enforcement-plan"]) { margin-inline-start: auto; }
        #enforcement-plan {
            display: grid;
            grid-template-columns: minmax(0, 1fr);
            grid-template-rows: 32rem 21rem 28rem 22rem;
            gap: .875rem;
        }
        #enforcement-plan > section > header { min-height: 2.875rem; }
        #enforcement-plan h2 { display: flex; align-items: center; gap: .5rem; font-size: 1rem; }
        #enforcement-plan h2 svg { width: 1.125rem; height: 1.125rem; }
        #enforcement-plan .field { min-width: 0; gap: .125rem; }
        #enforcement-plan .input { min-width: 0; font-size: .875rem; }
        #enforcement-plan input[readonly] { background: #f8fafc; cursor: default; }
        #enforcement-plan #leader { padding-left: 2rem; }
        #enforcement-plan #member { padding-right: 2rem; }
        #enforcement-plan #report-map { height: 8.75rem; }
        #enforcement-plan #location-status { min-height: 1rem; margin-top: .25rem; font-size: .8125rem; }
        #enforcement-plan [data-spot] { font-size: .875rem; padding-block: .4rem; }
        #enforcement-plan [data-spot] .text-rs-muted { font-size: .8125rem; }
        #members, #member-options { min-height: 4rem; }
        @media (min-width: 40rem) {
            #enforcement-plan { grid-template-rows: 20rem 20rem 23rem 23rem; }
        }
        @media (min-width: 56rem) {
            #enforcement-plan {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                grid-template-rows: 20rem 23rem;
            }
        }
        @media (min-width: 64rem) {
            #enforcement-plan { grid-template-rows: 17rem 21.5rem; }
            #enforcement-plan .input { min-height: 2rem; }
            #enforcement-plan textarea { height: 2.5rem; }
        }
    </style>
    <x-slot:actions>
        <button type="submit" form="enforcement-plan" class="btn btn-primary"><x-lucide-calendar-plus aria-hidden="true" /><span data-label>Confirm plan</span></button>
    </x-slot:actions>

    <nav aria-label="Breadcrumb" class="-mt-1 mb-2 text-sm"><a href="{{ route('police.patrols.index') }}" class="font-semibold text-rs-blue underline">Enforcement</a>
        <span class="text-rs-muted">/ New activity</span></nav>

    @if ($errors->any())
        @php($fields = collect($errors->keys())->unique(fn ($f) => $errors->first($f)))
        <div class="notice notice-error mb-4" role="alert" tabindex="-1" id="error-summary">
            <x-lucide-circle-alert aria-hidden="true" />
            <div>
                <p class="font-semibold">Nothing was saved. Fix {{ $fields->count() === 1 ? 'this' : 'these '.$fields->count() }} first:</p>
                <ul class="mt-1 list-disc pl-5">
                    @foreach ($fields as $field)
                        <li><a href="#{{ $field === 'crew' ? 'leader' : $field }}" class="underline">{{ $errors->first($field) }}</a></li>
                    @endforeach
                </ul>
            </div>
        </div>
        <script>document.getElementById('error-summary').focus();</script>
    @endif

    <form id="enforcement-plan" method="POST" action="{{ route('police.patrols.store') }}" data-submitting="Saving..." novalidate>
        @csrf
        <section class="card flex min-w-0 flex-col overflow-hidden" aria-labelledby="details-heading">
            <header class="flex shrink-0 flex-col justify-center border-b border-rs-line bg-rs-amber px-4 py-2 text-rs-navy">
                <h2 id="details-heading" class="font-display font-semibold"><x-lucide-file-text aria-hidden="true" />Details</h2>
            </header>
            <div class="min-h-0 flex-1 overflow-y-auto grid content-start gap-2 px-4 py-3">
                <div class="grid gap-x-3 gap-y-2 sm:grid-cols-2">
                    <div class="field">
                        <label for="activity_type">Type <span class="text-rs-red" aria-hidden="true">*</span></label>
                        <select id="activity_type" name="activity_type" class="input">
                            @foreach ($types as $t)<option value="{{ $t }}" @selected(old('activity_type') === $t)>{{ $t }}</option>@endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="road">Road or area <span class="text-rs-red" aria-hidden="true">*</span></label>
                        <input id="road" name="road" type="text" maxlength="120" required class="input" value="{{ old('road') }}" placeholder="Jalan Ayer Keroh"
                               @error('road') aria-invalid="true" aria-describedby="road-error" @enderror>
                        @error('road') <p id="road-error" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="field">
                        <label for="start_time">Starts <span class="text-rs-red" aria-hidden="true">*</span></label>
                        <input id="start_time" name="start_time" type="datetime-local" required class="input"
                               value="{{ old('start_time', now()->addDay()->setTime(8, 0)->format('Y-m-d\TH:i')) }}"
                               @error('start_time') aria-invalid="true" aria-describedby="start_time-error" @enderror>
                        @error('start_time') <p id="start_time-error" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="field">
                        <label for="end_time">Ends <span class="text-rs-red" aria-hidden="true">*</span></label>
                        <input id="end_time" name="end_time" type="datetime-local" required class="input"
                               value="{{ old('end_time', now()->addDay()->setTime(12, 0)->format('Y-m-d\TH:i')) }}"
                               @error('end_time') aria-invalid="true" aria-describedby="end_time-error" @enderror>
                        @error('end_time') <p id="end_time-error" class="field-error">{{ $message }}</p> @enderror
                    </div>
                </div>
                <div class="field">
                    <label for="description">Descriptions</label>
                    <textarea id="description" name="description" rows="2" maxlength="500" class="input resize-none"
                              placeholder="What to watch for, e.g. speeding towards the toll in the evening rush">{{ old('description') }}</textarea>
                </div>
            </div>
        </section>

        <section class="card flex min-w-0 flex-col overflow-hidden" aria-labelledby="team-heading">
            <header class="flex shrink-0 flex-col justify-center border-b border-rs-line bg-rs-amber px-4 py-2 text-rs-navy">
                <h2 id="team-heading" class="font-display font-semibold"><x-lucide-users aria-hidden="true" />Team</h2>
            </header>
            <div class="min-h-0 flex-1 overflow-y-auto flex flex-col gap-2 px-4 py-3">
                @if ($officersError)
                    <x-db-error :message="$officersError" class="m-0" />
                @else
                    <div class="field">
                        <label for="leader">Team leader <span class="text-rs-red" aria-hidden="true">*</span></label>
                        <div class="relative">
                            <x-lucide-circle-user-round class="pointer-events-none absolute left-2 top-1/2 size-4 -translate-y-1/2 text-rs-muted" aria-hidden="true" />
                            <select id="leader" name="leader" class="input" @error('leader') aria-invalid="true" aria-describedby="leader-error" @enderror
                                @error('crew') aria-invalid="true" aria-describedby="leader-error" @enderror>
                                @foreach ($officers as $id => $name)
                                    <option value="{{ $id }}" @selected((string) old('leader', auth()->id()) === (string) $id)>{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                        @error('leader') <p id="leader-error" class="field-error">{{ $message }}</p> @enderror
                        @error('crew') <p id="leader-error" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="field">
                        <label for="member">Team members</label>
                        <div class="relative">
                            <input id="member" type="search" class="input" autocomplete="off" placeholder="Select an officer to add"
                                   aria-controls="member-options" aria-expanded="false" role="combobox" aria-autocomplete="list">
                            <x-lucide-search class="pointer-events-none absolute right-2 top-1/2 size-4 -translate-y-1/2 text-rs-muted" aria-hidden="true" />
                        </div>
                    </div>
                    <ul id="member-options" role="listbox" aria-label="Available officers" class="min-h-0 flex-1 overflow-y-auto" hidden></ul>
                    <p id="member-empty" class="text-sm text-rs-muted" role="status" hidden>No matching officers.</p>
                    <ul id="members" class="min-h-0 flex-1 overflow-y-auto" aria-label="Selected officers" aria-live="polite">
                        @foreach ($officers as $id => $name)
                            <li hidden>
                                <input type="hidden" value="{{ $id }}" @disabled(!in_array($id, (array) old('crew', [])))>
                                <div class="flex items-center justify-between gap-2 border-b border-rs-line py-1">
                                    <span>{{ $name }}</span>
                                    <button type="button" class="btn btn-sm btn-outline" aria-label="Remove {{ $name }}">Remove</button>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </section>

        <section class="card flex min-w-0 flex-col overflow-hidden" aria-labelledby="location-heading">
            <header class="flex shrink-0 flex-col justify-center border-b border-rs-line bg-rs-amber px-4 py-2 text-rs-navy">
                <h2 id="location-heading" class="font-display font-semibold"><x-lucide-map aria-hidden="true" />Location</h2>
            </header>
            <div class="min-h-0 flex-1 overflow-y-auto grid content-start gap-2 px-4 py-3">
                <div class="field">
                    <span class="label" id="map-label">Pin the location <span class="text-rs-red" aria-hidden="true">*</span></span>
                    <p class="field-help" id="map-help">Tap the map, or use one of the suggested roads.</p>
                    <div id="report-map" class="rounded-md border border-rs-line" role="application" aria-labelledby="map-label" aria-describedby="map-help"></div>
                    <p id="location-status" class="mt-2 text-sm text-rs-muted" role="status" aria-live="polite"></p>
                </div>
                <div class="grid gap-x-3 gap-y-2 sm:grid-cols-2">
                    <div class="field">
                        <label for="latitude">Latitude</label>
                        <input id="latitude" name="latitude" type="text" readonly class="input bg-rs-canvas text-rs-muted" value="{{ old('latitude') }}"
                               @error('latitude') aria-invalid="true" aria-describedby="latitude-error" @enderror>
                        @error('latitude') <p id="latitude-error" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="field">
                        <label for="longitude">Longitude</label>
                        <input id="longitude" name="longitude" type="text" readonly class="input bg-rs-canvas text-rs-muted" value="{{ old('longitude') }}">
                    </div>
                </div>
            </div>
        </section>

        <section class="card flex min-w-0 flex-col overflow-hidden" aria-labelledby="spots-heading">
            <header class="flex shrink-0 flex-col justify-center border-b border-rs-line bg-rs-amber px-4 py-2 text-rs-navy">
                <h2 id="spots-heading" class="font-display font-semibold"><x-lucide-brain aria-hidden="true" />{{ $predicted->isNotEmpty() ? 'AI Recommendation' : 'Most accidents, last 180 days' }}</h2>
                @if ($predicted->isNotEmpty())
                    <p class="text-xs">DBSCAN <span aria-hidden="true" class="mx-1">•</span> Random Forest Model</p>
                @endif
            </header>
            <div class="min-h-0 flex-1 overflow-y-auto">
                @php($spots = $predicted->isNotEmpty() ? $predicted : $busiest)
                @if ($busiestError && $spots->isEmpty())
                    <x-db-error :message="$busiestError" />
                @elseif ($spots->isEmpty())
                    <p class="p-3 text-sm text-rs-muted">No verified accidents in the last 180 days to suggest from.</p>
                @else
                    <ul class="p-2">
                        @foreach ($spots as $spot)
                            <li>
                                <button type="button" class="flex min-h-11 w-full items-center justify-between gap-3 rounded-md px-2 py-2 text-left hover:bg-rs-canvas"
                                        data-spot data-lat="{{ $spot->lat }}" data-lng="{{ $spot->lng }}" data-label="{{ \Illuminate\Support\Str::before($spot->label, ',') }}">
                                    <span class="min-w-0"><span class="block font-semibold">{{ $spot->label }}</span>
                                        <span class="block text-sm text-rs-muted">
                                            @isset($spot->accidents){{ $spot->accidents }} verified {{ \Illuminate\Support\Str::plural('accident', $spot->accidents) }}@else{{ $spot->risk_level }} risk, {{ round($spot->risk_score * 100) }}%@endisset
                                        </span></span>
                                    <span class="shrink-0 text-sm font-semibold text-rs-blue">Use</span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </section>

    </form>

    <dialog id="add-officer" class="m-auto w-[min(26rem,calc(100%-2rem))] rounded-outer p-4 backdrop:bg-rs-ink/60"
            aria-labelledby="add-title" aria-describedby="add-detail">
        <h2 id="add-title" class="text-base font-semibold">Are you sure?</h2>
        <p id="add-detail" class="mt-1 text-sm">Add <strong id="add-name"></strong> to this team?</p>
        <div class="mt-4 flex justify-end gap-2">
            <button type="button" class="btn btn-outline" data-dialog-close autofocus>Cancel</button>
            <button type="button" class="btn btn-primary" id="confirm-member">Confirm</button>
        </div>
    </dialog>

    <script>
        (() => {
            // The portal header sits outside the form, beyond the shared submit handler.
            const form = document.getElementById('enforcement-plan');
            const confirmPlan = document.querySelector('button[form="enforcement-plan"]');
            form.addEventListener('submit', () => {
                confirmPlan.disabled = true;
                confirmPlan.querySelector('[data-label]').textContent = form.dataset.submitting;
            });
            window.addEventListener('pageshow', () => {
                confirmPlan.disabled = false;
                confirmPlan.querySelector('[data-label]').textContent = 'Confirm plan';
            });

            const picker = document.getElementById('member');
            if (!picker) return;
            const leader = document.getElementById('leader');
            const list = document.getElementById('members');
            const rows = new Map([...list.querySelectorAll('input')].map(input => [input.value, input]));

            const options = document.getElementById('member-options');
            const empty = document.getElementById('member-empty');
            const dialog = document.getElementById('add-officer');
            const name = document.getElementById('add-name');
            let pending = null;
            let active = -1;

            function refresh() {
                for (const input of rows.values()) {
                    if (input.value === leader.value) input.disabled = true;
                    // Only selected officers belong to the shared crew submission.
                    if (input.disabled) input.removeAttribute('name');
                    else input.name = 'crew[]';
                    input.closest('li').hidden = input.disabled;
                }
            }

            function closeOptions() {
                picker.setAttribute('aria-expanded', 'false');
                picker.removeAttribute('aria-activedescendant');
                options.hidden = empty.hidden = true;
                list.hidden = false;
                active = -1;
            }

            function search() {
                const query = picker.value.trim().toLowerCase();
                options.replaceChildren();
                active = -1;
                picker.removeAttribute('aria-activedescendant');
                for (const officer of leader.options) {
                    if (officer.selected || !rows.get(officer.value).disabled ||
                        !officer.text.toLowerCase().includes(query)) continue;
                    const item = document.createElement('li');
                    item.id = 'officer-option-' + officer.index;
                    item.setAttribute('role', 'option');
                    item.className = 'cursor-pointer rounded-md px-2 py-2 text-sm hover:bg-rs-canvas';
                    item.textContent = officer.text;
                    item.addEventListener('mousedown', event => event.preventDefault());
                    item.addEventListener('click', () => {
                        pending = rows.get(officer.value);
                        name.textContent = officer.text;
                        closeOptions();
                        dialog.showModal();
                    });
                    options.append(item);
                }
                list.hidden = true;
                empty.hidden = options.childElementCount > 0;
                options.hidden = !empty.hidden;
                picker.setAttribute('aria-expanded', String(!options.hidden));
                options.scrollTop = 0;
            }

            picker.addEventListener('click', search);
            picker.addEventListener('input', search);
            picker.addEventListener('blur', closeOptions);
            picker.addEventListener('keydown', event => {
                const key = event.key;
                if (!['ArrowDown', 'ArrowUp', 'Escape', 'Enter'].includes(key)) return;
                event.preventDefault();
                if (key === 'Escape') {
                    picker.value = '';
                    closeOptions();
                    return;
                }
                if (options.hidden) search();
                const items = options.children;
                if (!items.length) return;
                if (key === 'Enter') {
                    items[Math.max(active, 0)].click();
                    return;
                }
                if (active >= 0) {
                    items[active].classList.remove('bg-rs-canvas');
                    items[active].setAttribute('aria-selected', 'false');
                }
                active = key === 'ArrowDown' ? (active + 1) % items.length : (active <= 0 ? items.length - 1 : active - 1);
                const item = items[active];
                item.classList.add('bg-rs-canvas');
                item.setAttribute('aria-selected', 'true');
                picker.setAttribute('aria-activedescendant', item.id);
                item.scrollIntoView({ block: 'nearest' });
            });

            document.getElementById('confirm-member').addEventListener('click', () => {
                if (!pending || pending.value === leader.value) return;
                pending.disabled = false;
                list.append(pending.closest('li'));
                refresh();
                list.scrollTop = list.scrollHeight;
                dialog.close();
            });
            dialog.addEventListener('close', () => {
                pending = null;
                picker.value = '';
                picker.focus();
            });
            list.addEventListener('click', event => {
                const button = event.target.closest('button');
                if (!button) return;
                button.closest('li').querySelector('input').disabled = true;
                refresh();
                picker.focus();
            });
            leader.addEventListener('change', refresh);
            refresh();
        })();
    </script>
</x-layouts.portal>