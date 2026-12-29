<x-layouts.portal title="Enforcement Planning" heading="Enforcement Planning" subheading="Choose where and when, and who is on duty.">
    <style>header > div:has(> button[form="enforcement-plan"]) { margin-inline-start: auto; }</style>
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

    <form id="enforcement-plan" method="POST" action="{{ route('police.patrols.store') }}" class="grid gap-3 xl:grid-cols-[minmax(0,1.5fr)_minmax(340px,1fr)]" data-submitting="Saving..." novalidate>
        @csrf
        <section class="card flex min-w-0 flex-col overflow-hidden h-[34rem] sm:h-[25rem]" aria-labelledby="details-heading">
            <header class="flex min-h-16 shrink-0 flex-col justify-center border-b border-rs-navy bg-rs-amber px-4 py-2 text-rs-navy">
                <h2 id="details-heading" class="font-display text-lg font-semibold">Details</h2>
            </header>
            <div class="min-h-0 flex-1 overflow-y-auto grid content-start gap-3 p-4">
                <div class="grid gap-3 sm:grid-cols-2">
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
                    <textarea id="description" name="description" rows="3" maxlength="500" class="input resize-none"
                              placeholder="What to watch for, e.g. speeding towards the toll in the evening rush">{{ old('description') }}</textarea>
                </div>
            </div>
        </section>

        <section class="card flex min-w-0 flex-col overflow-hidden h-[25rem]" aria-labelledby="team-heading">
            <header class="flex min-h-16 shrink-0 flex-col justify-center border-b border-rs-navy bg-rs-amber px-4 py-2 text-rs-navy">
                <h2 id="team-heading" class="font-display text-lg font-semibold">Team</h2>
            </header>
            <div class="min-h-0 flex-1 overflow-y-auto flex flex-col gap-3 p-4">
                @if ($officersError)
                    <x-db-error :message="$officersError" class="m-0" />
                @else
                    <div class="field">
                        <label for="leader">Team leader <span class="text-rs-red" aria-hidden="true">*</span></label>
                        <select id="leader" name="leader" class="input" @error('leader') aria-invalid="true" aria-describedby="leader-error" @enderror
                                @error('crew') aria-invalid="true" aria-describedby="leader-error" @enderror>
                            @foreach ($officers as $id => $name)
                                <option value="{{ $id }}" @selected((string) old('leader', auth()->id()) === (string) $id)>{{ $name }}</option>
                            @endforeach
                        </select>
                        @error('leader') <p id="leader-error" class="field-error">{{ $message }}</p> @enderror
                        @error('crew') <p id="leader-error" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="field">
                        <label for="member">Team members</label>
                        <select id="member" class="input">
                            <option value="">Select an officer to add</option>
                            @foreach ($officers as $id => $name)
                                <option value="{{ $id }}">{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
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

        <section class="card flex min-w-0 flex-col overflow-hidden h-[41rem] sm:h-[34rem]" aria-labelledby="location-heading">
            <header class="flex min-h-16 shrink-0 flex-col justify-center border-b border-rs-navy bg-rs-amber px-4 py-2 text-rs-navy">
                <h2 id="location-heading" class="font-display text-lg font-semibold">Location</h2>
            </header>
            <div class="min-h-0 flex-1 overflow-y-auto grid content-start gap-3 p-4">
                <div class="field">
                    <span class="label" id="map-label">Pin the location <span class="text-rs-red" aria-hidden="true">*</span></span>
                    <p class="field-help" id="map-help">Tap the map, or use one of the suggested roads.</p>
                    <div id="report-map" class="h-72 rounded-md border border-rs-line" role="application" aria-labelledby="map-label" aria-describedby="map-help"></div>
                    <p id="location-status" class="mt-2 text-sm text-rs-muted" role="status" aria-live="polite"></p>
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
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

        <section class="card flex min-w-0 flex-col overflow-hidden h-[34rem]" aria-labelledby="spots-heading">
            <header class="flex min-h-16 shrink-0 flex-col justify-center border-b border-rs-navy bg-rs-amber px-4 py-2 text-rs-navy">
                <h2 id="spots-heading" class="font-display text-lg font-semibold">{{ $predicted->isNotEmpty() ? 'AI Recommendation' : 'Most accidents, last 180 days' }}</h2>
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

            function refresh() {
                for (const option of picker.options) {
                    if (!option.value) continue;
                    const input = rows.get(option.value);
                    const isLeader = option.value === leader.value;
                    if (isLeader) input.disabled = true;
                    // The shared checkbox handler targets named crew inputs. Leave unused rows unnamed.
                    if (input.disabled) input.removeAttribute('name');
                    else input.name = 'crew[]';
                    input.closest('li').hidden = input.disabled;
                    option.disabled = isLeader || !input.disabled;
                }
                picker.value = '';
            }

            picker.addEventListener('change', () => {
                const input = rows.get(picker.value);
                if (!input) return;
                input.disabled = false;
                list.append(input.closest('li'));
                refresh();
                list.scrollTop = list.scrollHeight;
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