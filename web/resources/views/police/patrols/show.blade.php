@php
    use Illuminate\Support\Carbon;
    $start = Carbon::parse($activity->start_time);
    $end = Carbon::parse($activity->end_time);
    $canRecord = in_array($activity->status, ['Ongoing', 'Completed'], true);
    $statusButtons = ['Ongoing' => ['Start activity', 'btn-primary', 'play'], 'Completed' => ['Mark completed', 'btn-primary', 'circle-check'], 'Cancelled' => ['Cancel activity', 'btn-outline', 'ban']];
@endphp
<x-layouts.portal :title="$activity->activity_id">
    <style>
        .activity-summary, .activity-lists { display: grid; gap: 1rem; grid-template-columns: minmax(0, 1fr); }
        .activity-lists > section { display: flex; flex-direction: column; min-width: 0; height: 14.5rem; overflow: hidden; }
        .activity-lists .card-head { flex: none; min-height: 3rem; }
        .activity-scroll { flex: 1 1 0%; min-height: 0; overflow-y: auto; overflow-wrap: anywhere; }
        .activity-scroll th { position: sticky; top: 0; background: var(--color-rs-canvas, #f4f6f9); }
        @media (min-width: 48rem) {
            .activity-summary { grid-template-columns: minmax(0, 5fr) minmax(0, 4fr); }
            .activity-lists { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
    </style>
    <nav aria-label="Breadcrumb" class="mb-2 text-sm">
        <a href="{{ route('police.patrols.index') }}" class="font-semibold text-rs-navy hover:underline">Enforcement</a>
        <span class="text-rs-muted" aria-current="page">/ {{ $activity->activity_id }}</span>
    </nav>

    <section class="card mb-4 overflow-hidden" aria-labelledby="activity-heading">
        <div class="card-head bg-rs-amber text-rs-navy">
            <div class="flex flex-wrap items-center gap-2">
                <h1 id="activity-heading" class="font-display text-lg font-semibold">Enforcement Activity Details</h1>
                <x-status-badge :status="$activity->status" />
            </div>
            @if ($next)
                <div class="ml-auto flex flex-wrap gap-2">
                    @foreach ($next as $status)
                        @php([$label, $class, $icon] = $statusButtons[$status])
                        @if ($status === 'Cancelled')
                            <button type="button" class="btn {{ $class }}" data-dialog-open="cancel-dialog"><x-dynamic-component :component="'lucide-'.$icon" aria-hidden="true" />{{ $label }}</button>
                        @else
                            <form method="POST" action="{{ route('police.patrols.status', $activity->activity_id) }}" data-submitting="Saving...">
                                @csrf
                                <input type="hidden" name="status" value="{{ $status }}">
                                <button type="submit" class="btn {{ $class }}"><x-dynamic-component :component="'lucide-'.$icon" aria-hidden="true" /><span data-label>{{ $label }}</span></button>
                            </form>
                        @endif
                    @endforeach
                </div>
            @endif
        </div>
        <div class="activity-summary p-4">
            <dl class="grid min-w-0 content-start grid-cols-2 gap-y-2.5 break-words">
                <div class="col-span-2 mb-2">
                    <dt class="text-sm font-medium text-rs-ink">Road</dt>
                    <dd class="mt-1 flex items-start gap-2 font-display text-lg font-semibold text-rs-navy">
                        <x-lucide-map-pin class="mt-1 size-5 shrink-0" aria-hidden="true" />
                        <span>{{ Str::after($activity->activity_name, $activity->activity_type.', ') }}</span>
                    </dd>
                </div>
                <div class="pr-2">
                    <dt class="text-sm font-medium text-rs-ink">Date</dt>
                    <dd>{{ $start->format('D j M Y') }}</dd>
                </div>
                <div>
                    <dt class="text-sm font-medium text-rs-ink">Type</dt>
                    <dd>{{ $activity->activity_type }}</dd>
                </div>
                <div>
                    <dt class="text-sm font-medium text-rs-ink">Time</dt>
                    <dd>{{ $start->format('g:i a') }} – {{ $end->format($start->isSameDay($end) ? 'g:i a' : 'j M Y, g:i a') }}</dd>
                </div>
                <div>
                    <dt class="text-sm font-medium text-rs-ink">Planned by</dt>
                    <dd>{{ $names[$activity->assigned_by_traffic_police_id] ?? 'Unknown officer' }}</dd>
                </div>
                <div class="col-span-2">
                    <dt class="text-sm font-medium text-rs-ink">Description</dt>
                    <dd class="mt-1 whitespace-pre-line rounded-md bg-rs-canvas px-3 py-2">{{ $activity->description ?: 'No briefing notes.' }}</dd>
                </div>
            </dl>
            <div class="min-w-0">
                <h2 id="location-heading" class="mb-1 text-sm font-medium text-rs-ink">Location</h2>
                <div data-point-map data-lat="{{ $activity->latitude }}" data-lng="{{ $activity->longitude }}"
                     class="h-56 overflow-hidden rounded-md" role="region" aria-labelledby="location-heading"></div>
            </div>
        </div>
    </section>

    <div class="activity-lists">
        <section class="card overflow-hidden" aria-labelledby="crew-heading">
            <div class="card-head bg-rs-amber text-rs-navy"><h2 id="crew-heading">Team</h2></div>
            <div class="activity-scroll" tabindex="0" role="region" aria-labelledby="crew-heading">
                <ul class="px-3">
                    @foreach ($crew as $member)
                        <li class="flex items-center justify-between gap-2 border-t border-rs-line py-2 first:border-t-0">
                            <div>
                                <p class="font-semibold">{{ $names[$member->traffic_police_id] ?? 'Unknown officer' }}</p>
                                <p class="text-sm text-rs-muted">{{ $member->role }}</p>
                            </div>
                            @if (in_array($activity->status, ['Planned', 'Ongoing'], true) && $crew->count() > 1)
                                <form method="POST" action="{{ route('police.patrols.crew.remove', [$activity->activity_id, $member->traffic_police_id]) }}">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-outline btn-sm">Remove<span class="sr-only"> {{ $names[$member->traffic_police_id] ?? 'Unknown officer' }}</span></button>
                                </form>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @if (in_array($activity->status, ['Planned', 'Ongoing'], true) && $available->isNotEmpty())
                    <form method="POST" action="{{ route('police.patrols.crew', $activity->activity_id) }}" class="grid gap-3 border-t border-rs-line p-4" data-submitting="Adding...">
                        @csrf
                        <div class="field">
                            <label for="traffic_police_id">Add an officer</label>
                            <select id="traffic_police_id" name="traffic_police_id" class="input" @error('traffic_police_id', 'crew') aria-invalid="true" aria-describedby="crew-error" @enderror>
                                @foreach ($available as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                            </select>
                            @error('traffic_police_id', 'crew') <p id="crew-error" class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <div class="field">
                            <label for="crew-role">Role</label>
                            <select id="crew-role" name="role" class="input">
                                <option value="Officer">Officer</option>
                                <option value="Team leader">Team leader (replaces the current leader)</option>
                            </select>
                        </div>
                        <div><button type="submit" class="btn btn-outline"><span data-label>Add to team</span></button></div>
                    </form>
                @endif
            </div>
        </section>

        <section class="card min-w-0 overflow-hidden" aria-labelledby="violations-heading">
            <div class="card-head bg-rs-amber text-rs-navy">
                <h2 id="violations-heading">Violations recorded</h2>
                @if ($canRecord)
                    <button type="button" class="btn btn-primary btn-sm" data-dialog-open="violation-dialog"><x-lucide-ticket aria-hidden="true" />Record a violation</button>
                @endif
            </div>
            @if (! $canRecord && $violations->isEmpty())
                <p class="p-3 text-sm text-rs-muted">
                    {{ $activity->status === 'Planned' ? 'Start the activity on the day to record violations here.' : 'This activity was cancelled.' }}
                </p>
            @elseif ($violations->isEmpty())
                <p class="p-3 text-sm text-rs-muted">No violations recorded yet.</p>
            @else
                <div class="activity-scroll" tabindex="0" role="region" aria-labelledby="violations-heading">
                    <table class="data-table table-fixed" aria-labelledby="violations-heading">
                        <thead>
                            <tr><th scope="col">Offender</th><th scope="col">Violation</th><th scope="col" style="width: 5.5rem"><span class="sr-only">Open</span></th></tr>
                        </thead>
                        <tbody>
                            @foreach ($violations as $v)
                                <tr>
                                    <td>{{ $v->offender_name }}</td>
                                    <td>{{ $v->violation_name }}</td>
                                    <td class="text-right">
                                        <a href="{{ route('police.violations.show', $v->violation_id) }}" class="btn btn-outline btn-sm">
                                            Open<span class="sr-only"> {{ $v->violation_name }} for {{ $v->offender_name }}</span></a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>

    @if ($canRecord)
        <x-dialog id="violation-dialog" title="Record a violation during {{ $activity->activity_id }}" bag="violation">
            <form method="POST" action="{{ route('police.patrols.violations', $activity->activity_id) }}" class="grid gap-3 p-4" data-submitting="Recording...">
                @csrf
                <fieldset class="grid min-w-0 items-start gap-3 sm:grid-cols-2" aria-label="Offender and vehicle details">
                    <div class="field sm:col-span-2">
                        <label for="offender_name">Full name <span class="text-rs-red" aria-hidden="true">*</span></label>
                        <input id="offender_name" name="offender_name" type="text" maxlength="150" required autofocus class="input" value="{{ old('offender_name') }}"
                               placeholder="As on their IC or licence, e.g. Muhammad Hakim bin Rosli"
                               @error('offender_name', 'violation') aria-invalid="true" aria-describedby="offender_name-error" @enderror>
                        @error('offender_name', 'violation') <p id="offender_name-error" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="field sm:col-span-2">
                        <label for="ic_number">IC number</label>
                        <input id="ic_number" name="ic_number" type="text" inputmode="numeric" maxlength="14" class="input tabular-nums" data-ic-input
                               value="{{ old('ic_number') }}" placeholder="900101-04-5123" autocomplete="off"
                               @error('ic_number', 'violation') aria-invalid="true" aria-describedby="ic_number-error" @enderror>
                        @error('ic_number', 'violation') <p id="ic_number-error" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="field">
                        <label for="person_role">Role</label>
                        <select id="person_role" name="person_role" class="input" @error('person_role', 'violation') aria-invalid="true" aria-describedby="person_role-error" @enderror>
                            @foreach (['Driver', 'Rider', 'Passenger', 'Pedestrian'] as $r)<option value="{{ $r }}" @selected(old('person_role') === $r)>{{ $r }}</option>@endforeach
                        </select>
                        @error('person_role', 'violation') <p id="person_role-error" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="field">
                        <label for="contact_info">Mobile number</label>
                        <input id="contact_info" name="contact_info" type="tel" inputmode="numeric" maxlength="12" class="input tabular-nums" placeholder="012-3456789" data-phone-input
                               value="{{ old('contact_info') }}" @error('contact_info', 'violation') aria-invalid="true" aria-describedby="contact_info-error" @enderror>
                        @error('contact_info', 'violation') <p id="contact_info-error" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="field">
                        <label for="vehicle_type_id">Vehicle type</label>
                        <select id="vehicle_type_id" name="vehicle_type_id" class="input" @error('vehicle_type_id', 'violation') aria-invalid="true" aria-describedby="vehicle_type_id-error" @enderror>
                            @foreach ($vehicleTypes as $id => $name)<option value="{{ $id }}" @selected(old('vehicle_type_id') === $id)>{{ $name }}</option>@endforeach
                            <option value="" @selected(old('vehicle_type_id', 'initial') === null)>None</option>
                        </select>
                        @error('vehicle_type_id', 'violation') <p id="vehicle_type_id-error" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="field">
                        <label for="vehicle_plate">Vehicle plate</label>
                        <input id="vehicle_plate" name="vehicle_plate" type="text" maxlength="20" class="input uppercase" placeholder="MCD 4821" autocapitalize="characters"
                               value="{{ old('vehicle_plate') }}" @error('vehicle_plate', 'violation') aria-invalid="true" aria-describedby="vehicle_plate-error" @enderror>
                        @error('vehicle_plate', 'violation') <p id="vehicle_plate-error" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="field">
                        <label for="vehicle_model">Vehicle model</label>
                        <input id="vehicle_model" name="vehicle_model" type="text" maxlength="100" class="input" placeholder="Perodua Myvi"
                               value="{{ old('vehicle_model') }}" @error('vehicle_model', 'violation') aria-invalid="true" aria-describedby="vehicle_model-error" @enderror>
                        @error('vehicle_model', 'violation') <p id="vehicle_model-error" class="field-error">{{ $message }}</p> @enderror
                    </div>
                </fieldset>
                <div class="field">
                    <label for="violation_type_id">Offence</label>
                    <select id="violation_type_id" name="violation_type_id" class="input">
                        @foreach ($types as $id => $name)<option value="{{ $id }}" @selected(old('violation_type_id') === $id)>{{ $name }}</option>@endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="violation_date">Time</label>
                    <input id="violation_date" name="violation_date" type="datetime-local" class="input"
                           value="{{ old('violation_date', ($activity->status === 'Ongoing' ? now() : $start->copy()->addHour())->format('Y-m-d\TH:i')) }}"
                           @error('violation_date', 'violation') aria-invalid="true" aria-describedby="violation_date-error" @enderror>
                    @error('violation_date', 'violation') <p id="violation_date-error" class="field-error">{{ $message }}</p> @enderror
                </div>
                <x-violation-description id="violation-description" bag="violation" placeholder="e.g. 92 km/h in a 60 zone, plate MCD 4821" />
                <div class="flex flex-wrap justify-end gap-3">
                    <button type="button" class="btn btn-outline" data-dialog-close>Cancel</button>
                    <button type="submit" class="btn btn-primary"><span data-label>Record violation</span></button>
                </div>
            </form>
        </x-dialog>
        <script>
            (() => {
                const role = document.getElementById('person_role');
                const type = document.getElementById('vehicle_type_id');
                const none = type.querySelector('option[value=""]');
                function syncVehicle() {
                    none.disabled = ['Driver', 'Rider'].includes(role.value);
                    if (none.disabled && !type.value) type.selectedIndex = 0;
                    for (const id of ['vehicle_plate', 'vehicle_model']) {
                        document.getElementById(id).disabled = !type.value;
                    }
                }
                role.addEventListener('change', () => {
                    if (role.value === 'Pedestrian') type.value = '';
                    syncVehicle();
                });
                type.addEventListener('change', syncVehicle);
                syncVehicle();
            })();
        </script>
    @endif

    @if (in_array('Cancelled', $next, true))
        <x-dialog id="cancel-dialog" title="Cancel {{ $activity->activity_id }}?">
            <form method="POST" action="{{ route('police.patrols.status', $activity->activity_id) }}" class="grid gap-3 p-4" data-submitting="Cancelling...">
                @csrf
                <input type="hidden" name="status" value="Cancelled">
                <p>The team will see it as cancelled. A cancelled activity cannot be restarted; plan a new one instead.</p>
                <div class="flex flex-wrap justify-end gap-3">
                    <button type="button" class="btn btn-outline" data-dialog-close autofocus>Keep it</button>
                    <button type="submit" class="btn btn-danger"><span data-label>Cancel activity</span></button>
                </div>
            </form>
        </x-dialog>
    @endif
</x-layouts.portal>