<x-layouts.portal title="Plan an activity" heading="Plan a patrol, roadblock or speed trap" subheading="Choose where and when, and who is on duty.">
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

    <form method="POST" action="{{ route('police.patrols.store') }}" class="grid gap-3 xl:grid-cols-[minmax(0,1.5fr)_minmax(300px,1fr)]" data-submitting="Saving..." novalidate>
        @csrf
        <div class="grid content-start gap-3">
            <fieldset class="card grid gap-3 p-4">
                <legend class="float-left mb-1 w-full font-display text-lg font-semibold">What and when</legend>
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
                    <label for="description">Briefing notes</label>
                    <textarea id="description" name="description" rows="3" maxlength="500" class="input"
                              placeholder="What to watch for, e.g. speeding towards the toll in the evening rush">{{ old('description') }}</textarea>
                </div>
            </fieldset>

            <fieldset class="card grid gap-3 p-4">
                <legend class="float-left mb-1 w-full font-display text-lg font-semibold">Where</legend>
                <div class="field">
                    <span class="label" id="map-label">Pin the location <span class="text-rs-red" aria-hidden="true">*</span></span>
                    <p class="field-help" id="map-help">Tap the map, or use one of the suggested roads.</p>
                    <div id="report-map" class="h-72 rounded-md border border-rs-line" role="application" aria-labelledby="map-label" aria-describedby="map-help"></div>
                    <p id="location-status" class="mt-2 text-sm text-rs-muted" role="status" aria-live="polite"></p>
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="field">
                        <label for="latitude">Latitude</label>
                        <input id="latitude" name="latitude" type="number" step="0.0000001" class="input" value="{{ old('latitude') }}"
                               @error('latitude') aria-invalid="true" aria-describedby="latitude-error" @enderror>
                        @error('latitude') <p id="latitude-error" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="field">
                        <label for="longitude">Longitude</label>
                        <input id="longitude" name="longitude" type="number" step="0.0000001" class="input" value="{{ old('longitude') }}">
                    </div>
                </div>
            </fieldset>
        </div>

        <div class="grid content-start gap-3">
            {{-- Hotspot data feeding the plan (DFD: Accident Hotspot Data, D3 to 5.0). --}}
            <section class="card" aria-labelledby="spots-heading">
                <div class="card-head">
                    <h2 id="spots-heading">{{ $predicted->isNotEmpty() ? 'Highest predicted risk' : 'Most accidents, last 180 days' }}</h2>

                </div>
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
            </section>

            <fieldset class="card grid gap-3 p-4">
                <legend class="float-left mb-1 w-full font-display text-lg font-semibold">Crew</legend>
                @if ($officersError)
                    <x-db-error :message="$officersError" class="m-0" />
                @else
                    <div class="field">
                        <label for="leader">Team leader <span class="text-rs-red" aria-hidden="true">*</span></label>
                        <select id="leader" name="leader" class="input" @error('leader') aria-invalid="true" aria-describedby="leader-error" @enderror
                                @error('crew') aria-invalid="true" aria-describedby="leader-error" @enderror>
                            @foreach ($officers as $id => $name)
                                <option value="{{ $id }}" @selected(old('leader', auth()->id()) === $id)>{{ $name }}</option>
                            @endforeach
                        </select>
                        @error('leader') <p id="leader-error" class="field-error">{{ $message }}</p> @enderror
                        @error('crew') <p id="leader-error" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <p class="text-sm font-semibold">Other officers</p>
                        <ul class="mt-1 grid gap-1">
                            @foreach ($officers as $id => $name)
                                <li>
                                    <label for="crew-{{ $id }}" class="flex min-h-11 items-center gap-2.5">
                                        <input id="crew-{{ $id }}" type="checkbox" name="crew[]" value="{{ $id }}" class="size-5 accent-rs-navy"
                                               @checked(in_array($id, old('crew', []), true))>
                                        {{ $name }}
                                    </label>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </fieldset>

            <button type="submit" class="btn btn-primary w-full"><x-lucide-calendar-plus aria-hidden="true" /><span data-label>Plan this activity</span></button>
        </div>
    </form>
</x-layouts.portal>
