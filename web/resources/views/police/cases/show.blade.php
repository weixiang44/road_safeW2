@php
    use Illuminate\Support\Carbon;
    $closed = $case->case_status_id === \App\Http\Controllers\Police\CaseController::CLOSED;
    $date = fn ($value, $format = 'j M Y') => $value ? Carbon::parse($value)->format($format) : '';
    $person = fn ($id) => $names[$id] ?? 'Unknown officer';
    $openInspection = $inspections->first(fn ($i) => in_array($i->status, ['Requested', 'Scheduled', 'In Progress'], true));
    $lead = $assignments->where('assignment_status', '!=', 'Reassigned')->firstWhere('role_in_case', 'Lead Investigator');
    $isSenior = auth()->user()->isSeniorPolice();
    $mine = $assignments->where('assignment_status', $closed ? 'Completed' : 'Active')
        ->firstWhere('officer_id', auth()->id());
    $canInvestigate = ! $closed && $mine !== null;
    $canManageTeam = $canInvestigate && $isSenior;
    $isLead = $canInvestigate && $mine->role_in_case === 'Lead Investigator';
    $canUpdateStatus = ($isSenior && $mine !== null) || $isLead;
    $leadStatuses = \App\Http\Controllers\Police\CaseController::LEAD_STATUSES;
    $steps = [
        'officers' => ['shield-check', 'Assigned Officers', $assignments->where('assignment_status', 'Active')->count(), 'active officer'],
        'vehicles' => ['car', 'Vehicles', $vehicles->count(), 'vehicle'],
        'people' => ['users', 'People Involved', $people->count(), 'person'],
        'log' => ['notebook-pen', 'Investigation Log', $logs->count(), 'finding'],
        'evidence' => ['paperclip', 'Evidence', $evidence->count(), 'item'],
        'statements' => ['message-square', 'Statements', $statements->count(), 'statement'],
    ];
@endphp
<x-layouts.portal :title="$case->case_id" :heading="ucwords($case->case_name)" :subheading="$case->case_id.' · opened '.$date($case->created_date, 'j M Y, g:i a')">
    <nav aria-label="Breadcrumb" class="-mt-1 mb-2 text-sm"><a href="{{ route('police.cases.index') }}" class="font-semibold text-rs-blue underline">My Cases</a>
        <span class="text-rs-muted">/ {{ $case->case_id }}</span>
    </nav>

    <div class="case-file">
        @include('police.cases._case-styles')
        <a class="case-link case-skip" href="#case-guide"><x-lucide-clipboard-list aria-hidden="true" /> Jump To Case Sections</a>
        <section class="card case-overview" aria-labelledby="origin-heading">
            <div class="card-head">
                <div class="case-meta">
                    <h2 id="origin-heading"><x-lucide-folder-open aria-hidden="true" /> Case Summary</h2>
                    <x-status-badge :status="$case->case_status_name" />
                    <span>Updated {{ Carbon::parse($case->updated_date)->diffForHumans() }}@if ($closed) · Closed {{ $date($case->closed_date) }}@endif</span>
                </div>
                    @if ($canUpdateStatus)
                    <form method="POST" action="{{ route('police.cases.status', $case->case_id) }}"
                          class="flex flex-wrap items-center gap-2" data-submitting="Saving..."
                          data-confirm="Change the case status?">
                        @csrf
                        <label for="case_status_id" class="text-[13px] font-semibold">Status</label>
                        <select id="case_status_id" name="case_status_id" class="input w-auto min-w-44" required>
                            @if (!$isSenior && !in_array($case->case_status_id, $leadStatuses, true))
                                <option value="" selected disabled>Choose investigation status</option>
                            @endif
                            @foreach ($lookups['statuses'] as $id => $name)
                                @continue(!$isSenior && !in_array($id, $leadStatuses, true))
                                <option value="{{ $id }}" @selected($case->case_status_id === $id)>{{ $name }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="btn btn-primary btn-sm"><span data-label>Save Status</span></button>
                    </form>
                @endif
            </div>
            @if ($originError)
                <x-db-error :message="$originError" />
            @elseif (! $origin)
                <p class="p-3 text-sm text-rs-muted">The original report for this case could not be found.</p>
            @else
                <div class="case-brief">
                    <div>
                        <h3><x-lucide-map-pin aria-hidden="true" /> {{ ucwords($origin->location_description) }}</h3>
                        <dl>
                            <div><dt>Incident</dt><dd>{{ $origin->report_type }}</dd></div>
                            <div><dt>Reported</dt><dd>{{ $date($origin->date_submitted, 'j M Y, g:i a') }}</dd></div>
                            <div><dt>Reported By</dt><dd>{{ $origin->reporter_name }}@if ($origin->reporter_contact) · {{ $origin->reporter_contact }}@endif</dd></div>
                            <div><dt>Lead Investigator</dt><dd>{{ $lead ? $person($lead->officer_id) : 'Unassigned' }}</dd></div>
                        </dl>
                        @if ($origin->statement)
                            <blockquote tabindex="0" aria-label="Reporter statement">{{ $origin->statement }}</blockquote>
                        @endif
                        <a href="{{ route('police.reports.show', $origin->report_id) }}" class="case-link">
                            Open Report {{ $origin->report_id }} And Attachments <x-lucide-arrow-up-right aria-hidden="true" />
                        </a>
                    </div>
                    <div data-point-map data-lat="{{ $origin->latitude }}" data-lng="{{ $origin->longitude }}"
                         role="region" aria-label="Map of the accident at {{ $origin->location_description }}"></div>
                </div>
            @endif
        </section>

        <nav id="case-guide" class="card case-guide" aria-labelledby="guide-heading" tabindex="-1">
            <div class="case-meta">
                <h2 id="guide-heading">Suggested Order</h2>
                <span>Choose any section. You can return to it at any time.</span>
                <a href="#activity" class="case-link"><x-lucide-history aria-hidden="true" /> Case Activity</a>
            </div>
            <ol>
                @foreach ($steps as $key => [$icon, $label, $total, $unit])
                    <li>
                        <a href="#case-{{ $key }}">
                            <span class="case-number">{{ $loop->iteration }}</span>
                            <x-dynamic-component :component="'lucide-'.$icon" aria-hidden="true" />
                            <strong>{{ $label }}</strong>
                            <span class="case-count">{{ $total }} {{ $total === 1 ? $unit : ($unit === 'person' ? 'people' : $unit.'s') }}</span>
                        </a>
                    </li>
                @endforeach
            </ol>
            @if ($case->case_status_id === \App\Http\Controllers\Police\CaseController::OPEN)
                <p>Adding details in any section changes this case to <strong>Under Investigation</strong>.</p>
            @endif
        </nav>

        <div class="case-sections">
            <section id="case-officers" tabindex="-1" class="card" aria-labelledby="officers-heading">
                <div class="card-head"><h2 id="officers-heading"><span class="case-number">1</span>
                        <x-dynamic-component :component="'lucide-'.$steps['officers'][0]" aria-hidden="true" />
                        {{ $steps['officers'][1] }}
                    </h2></div>
                <div tabindex="0" role="region" aria-labelledby="officers-heading" class="table-wrap">
                    <table class="data-table">
                        <thead><tr><th scope="col">Name</th><th scope="col">Role</th><th scope="col">Since</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Remove</span></th></tr></thead>
                        <tbody>
                        @foreach ($assignments as $a)
                            <tr>
                                <td @class(['font-semibold', 'text-rs-muted line-through' => $a->assignment_status === 'Reassigned'])>{{ $person($a->officer_id) }}</td>
                                    @php($account = $teamUsers->get($a->officer_id))
                                    <td class="whitespace-nowrap">
                                        @if ($a->role_in_case === 'Lead Investigator')
                                            <strong>Lead Investigator</strong>
                                        @elseif ($account?->role_id === \App\Models\User::ROLE_SENIOR_POLICE)
                                            <strong>Case Supervisor</strong>
                                        @else
                                            <strong>Assisting Officer</strong>
                                        @endif
                                </td>
                                <td class="whitespace-nowrap tabular-nums">{{ $date($a->assigned_date) }}</td>
                                <td>{{ $a->assignment_status }}</td>
                                    <td class="text-right">
                                    @if ($canManageTeam && $a->assignment_status === 'Active'
                                        && $a->officer_id !== auth()->id()
                                        && $a->role_in_case === 'Assisting Officer'
                                        && $account?->role_id === \App\Models\User::ROLE_POLICE)
                                        <div class="flex flex-wrap justify-end gap-2">
                                            @if ($account->account_status === 'Active')
                                                <form method="POST"
                                                      action="{{ route('police.cases.officers.lead', [$case->case_id, $a->case_assignment_id]) }}"
                                                      data-confirm="Make {{ $person($a->officer_id) }} lead? The current lead stays on the team.">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit" class="btn btn-primary btn-sm">
                                                        Make Lead<span class="sr-only"> {{ $person($a->officer_id) }}</span>
                                                    </button>
                                                </form>
                                            @endif
                                            <form method="POST"
                                                  action="{{ route('police.cases.officers.remove', [$case->case_id, $a->case_assignment_id]) }}"
                                                  data-confirm="Remove {{ $person($a->officer_id) }} from this case?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-outline btn-sm">
                                                    Remove<span class="sr-only"> {{ $person($a->officer_id) }}</span>
                                                </button>
                                            </form>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                 @if ($canManageTeam && $availableOfficers->isNotEmpty())
                    {{-- One officer at a time: a plain dropdown works with a keyboard and on phones. --}}
                    <form method="POST" action="{{ route('police.cases.officers', $case->case_id) }}" class="flex flex-wrap items-end gap-2 border-t border-rs-line px-3 py-2"
                          data-submitting="Adding..." data-confirm="Add this officer to the case?">
                        @csrf
                        <div class="field min-w-48 flex-1">
                            <label for="add-officer">Add An Officer</label>
                            <select id="add-officer" name="officer_ids[]" class="input" @error('officer_ids', 'officer') aria-invalid="true" aria-describedby="add-officer-error" @enderror>
                                <option value="">Choose an officer</option>
                                @foreach ($availableOfficers as $id => $name)
                                @php($openCases = (int) ($officerWorkloads[$id] ?? 0))
                                     <option value="{{ $id }}">
                                    {{ $name }}@if ($officerWorkloads !== null) · {{ $openCases }} {{ $openCases === 1 ? 'open case' : 'open cases' }}@endif
                                </option>
                            @endforeach
                            </select>
                        </div>
                        <button type="submit" class="btn btn-outline"><span data-label>Add</span></button>
                        @error('officer_ids', 'officer') <p id="add-officer-error" class="field-error w-full">{{ $message }}</p> @enderror
                    </form>
                @endif
            </section>

            <section id="case-vehicles" tabindex="-1" class="card" aria-labelledby="vehicles-heading">
                <div class="card-head">
                    <h2 id="vehicles-heading"><span class="case-number">2</span>
                        <x-dynamic-component :component="'lucide-'.$steps['vehicles'][0]" aria-hidden="true" />
                        {{ $steps['vehicles'][1] }}
                    </h2>
                    @if ($canInvestigate)
                <button type="button" class="btn btn-outline btn-sm"
                        data-dialog-open="vehicle-dialog">
                    Add Vehicle
                </button>
            @endif
                </div>
                @if ($vehicles->isEmpty())
                    <p class="p-3 text-sm text-rs-muted">No vehicles recorded yet. Add them before linking a driver or rider.</p>
                @else
                    <div tabindex="0" role="region" aria-labelledby="vehicles-heading" class="table-wrap">
                        <table class="data-table">
                            <thead><tr><th scope="col">Plate</th><th scope="col">Vehicle</th><th scope="col">Type</th><th scope="col">Damage</th></tr></thead>
                            <tbody>
                            @foreach ($vehicles as $v)
                                <tr><td class="id">{{ $v->vehicle_plate_number_id }}</td><td>{{ $v->vehicle_model }}</td><td>{{ $v->vehicle_type_name }}</td><td>{{ $v->damage_status }}</td></tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section id="case-people" tabindex="-1" class="card case-wide" aria-labelledby="people-heading">
                <div class="card-head">
                    <h2 id="people-heading"><span class="case-number">3</span>
                        <x-dynamic-component :component="'lucide-'.$steps['people'][0]" aria-hidden="true" />
                        {{ $steps['people'][1] }}
                    </h2>
                   @if ($canInvestigate)
                    <button type="button" class="btn btn-outline btn-sm"
                         data-dialog-open="person-dialog">
                        Add Person
                    </button>
                    @endif
                </div>
                @if ($people->isEmpty())
                    <p class="p-3 text-sm text-rs-muted">No people recorded yet. You can add a witness or pedestrian without a vehicle.</p>
                @else
                    <div tabindex="0" role="region" aria-labelledby="people-heading" class="table-wrap">
                        <table class="data-table">
                            <thead><tr><th scope="col">Name</th><th scope="col">IC Number</th><th scope="col">Role</th><th scope="col">Vehicle</th><th scope="col">Injury</th><th scope="col">Legal Status</th><th scope="col"><span class="sr-only">Edit</span></th></tr></thead>
                            <tbody>
                            @foreach ($people as $p)
                                <tr>
                                    <td class="min-w-36 font-semibold">{{ $p->full_name }}
                                        @if ($p->contact_info)<span class="block text-xs font-normal text-rs-muted">{{ $p->contact_info }}</span>@endif</td>
                                    <td class="whitespace-nowrap tabular-nums">{{ $p->ic_number ?: '-' }}</td>
                                    <td>{{ $p->role_name }}</td>
                                    <td class="whitespace-nowrap">{{ $p->vehicle_plate_number_id ?: '-' }}</td>
                                    <td>{{ $p->injury_status_name }}</td>
                                    <td>{{ $p->legal_status_name }}</td>
                                    <td class="text-right">
                                        @if ($canInvestigate)
                                            <button type="button"
                                              class="btn btn-outline btn-sm"
                                              data-dialog-open="edit-person-{{ $p->identity_id }}">
                                            Edit
                                            <span class="sr-only">
                                                {{ $p->full_name }}
                                            </span>
                                        </button>
                                    @endif
                                </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section id="case-log" tabindex="-1" class="card case-wide" aria-labelledby="log-heading">
                <div class="card-head">
                    <h2 id="log-heading"><span class="case-number">4</span>
                        <x-dynamic-component :component="'lucide-'.$steps['log'][0]" aria-hidden="true" />
                        {{ $steps['log'][1] }}
                    </h2>
                    @if ($canInvestigate)
                        <button type="button" class="btn btn-outline btn-sm"
                                 data-dialog-open="log-dialog">
                        Add Finding
                     </button>
                @endif
                </div>
                @if ($logs->isEmpty())
                    <p class="p-3 text-sm text-rs-muted">No findings yet. Add observations or record an investigation update.</p>
                @else
                    <div tabindex="0" role="region" aria-labelledby="log-heading" class="table-wrap max-h-72 overflow-y-auto">
                        <table class="data-table">
                            <thead><tr><th scope="col">Date</th><th scope="col">Finding</th><th scope="col">By</th></tr></thead>
                            <tbody>
                            @foreach ($logs as $log)
                                <tr>
                                    <td class="whitespace-nowrap align-top tabular-nums">{{ $date($log->log_date, 'j M Y, g:i a') }}</td>
                                    <td class="min-w-56 whitespace-pre-line [overflow-wrap:anywhere]">{{ $log->findings }}</td>
                                    <td class="whitespace-nowrap align-top">{{ $person($log->officer_id) }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section id="case-evidence" tabindex="-1" class="card case-wide" aria-labelledby="evidence-heading">
                <div class="card-head">
                    <h2 id="evidence-heading"><span class="case-number">5</span>
                        <x-dynamic-component :component="'lucide-'.$steps['evidence'][0]" aria-hidden="true" />
                        {{ $steps['evidence'][1] }}
                    </h2>
                    @if ($canInvestigate)
                        <button type="button" class="btn btn-outline btn-sm" 
                            data-dialog-open="evidence-dialog">Upload Evidence</button>
                    @endif
                </div>
                @if ($evidence->isEmpty())
                    <p class="p-3 text-sm text-rs-muted">No evidence yet.</p>
                @else
                    <div tabindex="0" role="region" aria-labelledby="evidence-heading" class="table-wrap">
                        <table class="data-table">
                            <thead><tr><th scope="col">Type</th><th scope="col">Description</th><th scope="col">Added</th><th scope="col">By</th><th scope="col"><span class="sr-only">File</span></th></tr></thead>
                            <tbody>
                            @foreach ($evidence as $e)
                                <tr>
                                    <td class="whitespace-nowrap font-semibold">{{ $e->type_name }}</td>
                                    <td class="min-w-40 [overflow-wrap:anywhere]">{{ $e->description ?: '-' }}</td>
                                    <td class="whitespace-nowrap tabular-nums">{{ $date($e->upload_date) }}</td>
                                    <td class="whitespace-nowrap">{{ $e->officer_id ? $person($e->officer_id) : 'Reporter' }}</td>
                                    <td class="text-right"><x-open-button :href="route('police.evidence', $e->evidence_id)" new-tab :label="$e->type_name" /></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section id="case-statements" tabindex="-1" class="card case-wide" aria-labelledby="statements-heading">
                <div class="card-head">
                    <h2 id="statements-heading"><span class="case-number">6</span>
                        <x-dynamic-component :component="'lucide-'.$steps['statements'][0]" aria-hidden="true" />
                        {{ $steps['statements'][1] }}
                    </h2>
                  @if ($canInvestigate)
                    <button type="button"
                         class="btn btn-outline btn-sm"
                        data-dialog-open="statement-dialog"
                         @disabled($people->isEmpty())
                        @if ($people->isEmpty())
                        title="Add a person first"
                     @endif>
                Record Statement
                </button>
            @endif
                </div>
                @if ($statements->isEmpty())
                    <p class="p-3 text-sm text-rs-muted">@if ($people->isEmpty())
                        <a href="#case-people" class="case-link">Add A Person</a> to link a statement to its author.
                    @else
                        No statements recorded yet.
                    @endif</p>
                @else
                    <div tabindex="0" role="region" aria-labelledby="statements-heading" class="table-wrap">
                        <table class="data-table">
                            <thead><tr><th scope="col">From</th><th scope="col">Type</th><th scope="col">Recorded</th><th scope="col">By</th><th scope="col"><span class="sr-only">File</span></th></tr></thead>
                            <tbody>
                            @foreach ($statements as $s)
                                <tr>
                                    <td class="font-semibold">{{ $s->full_name }}</td>
                                    <td class="whitespace-nowrap">{{ $s->statement_type }}</td>
                                    <td class="whitespace-nowrap tabular-nums">{{ $date($s->recorded_date) }}</td>
                                    <td class="whitespace-nowrap">{{ $person($s->officer_id) }}</td>
                                    <td class="text-right"><x-open-button :href="route('police.cases.statements.file', [$case->case_id, $s->case_statement_id])" new-tab
                                                                          :label="'statement from '.$s->full_name" /></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section id="case-inspections" tabindex="-1" class="card" aria-labelledby="inspections-heading">
                <div class="card-head">
                    <h2 id="inspections-heading"><x-lucide-traffic-cone aria-hidden="true" /> Road Inspection</h2>
                    @if ($canInvestigate && ! $inspectionsError && ! $openInspection)
                     <button type="button" class="btn btn-outline btn-sm"
                        data-dialog-open="referral-dialog">
                     Refer To Inspectors
                    </button>
                @endif
                </div>
                @if ($inspectionsError)
                    <x-db-error :message="$inspectionsError" />
                @elseif ($inspections->isEmpty())
                    <p class="p-3 text-sm text-rs-muted">If the road itself may have caused the accident (potholes, faded lines, missing signs, poor lighting), refer the case to road inspectors.</p>
                @else
                    <div tabindex="0" role="region" aria-labelledby="inspections-heading" class="table-wrap">
                        <table class="data-table">
                            <thead><tr><th scope="col">Road</th><th scope="col">Date</th><th scope="col">Inspector</th><th scope="col">Hazards</th><th scope="col">Status</th></tr></thead>
                            <tbody>
                            @foreach ($inspections as $i)
                                <tr>
                                    <td class="min-w-28 font-semibold">{{ $i->location_area }}
                                        @if ($i->request_note)<span class="block text-xs font-normal text-rs-muted">"{{ $i->request_note }}"</span>@endif</td>
                                    <td class="whitespace-nowrap tabular-nums">{{ $date($i->inspection_date) }}</td>
                                    <td>{{ $i->inspector_id ? $person($i->inspector_id) : 'Not taken yet' }}</td>
                                    <td class="tabular-nums">{{ $i->status === 'Completed' ? $i->hazards : '-' }}</td>
                                    <td><x-status-badge :status="$i->status" /></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section id="case-violations" tabindex="-1" class="card" aria-labelledby="violations-heading">
                <div class="card-head">
                    <h2 id="violations-heading"><x-lucide-ticket aria-hidden="true" /> Traffic Violations</h2>
                   @if ($canInvestigate && ! $violationsError && $people->isNotEmpty() && $violationTypes->isNotEmpty())
                        <button type="button" class="btn btn-outline btn-sm" data-dialog-open="case-violation-dialog">Record Violation</button>
                    @endif
                </div>
                @if ($violationsError)
                    <x-db-error :message="$violationsError" />
                @elseif ($violations->isEmpty())
                    <p class="p-3 text-sm text-rs-muted">{{ $people->isEmpty() ? 'Add the people involved first, then record a violation against the driver or rider at fault.' : 'No violations are recorded against this case.' }}</p>
                @else
                    <div tabindex="0" role="region" aria-labelledby="violations-heading" class="table-wrap">
                        <table class="data-table">
                            <thead><tr><th scope="col">Offence</th><th scope="col">Offender</th><th scope="col">Date</th><th scope="col">Outcome</th><th scope="col"><span class="sr-only">Open</span></th></tr></thead>
                            <tbody>
                            @foreach ($violations as $v)
                                <tr>
                                    <td class="min-w-32 font-semibold">{{ $v->violation_name }}</td>
                                    <td class="whitespace-nowrap">{{ $v->identity_id ? ($personNames[$v->identity_id] ?? '-') : '-' }}</td>
                                    <td class="whitespace-nowrap tabular-nums">{{ $date($v->violation_date) }}</td>
                                    <td class="whitespace-nowrap">{{ $v->outcome_type ?: 'None yet' }}</td>
                                    <td class="text-right"><x-open-button :href="route('police.violations.show', $v->violation_id)" :label="$v->violation_id" /></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section id="activity" class="card case-wide" aria-labelledby="case-activity-heading" tabindex="-1">
                <div class="card-head">
                    <h2 id="case-activity-heading"><x-lucide-history aria-hidden="true" /> Case Activity</h2>
                    <a class="case-link" href="#case-guide">Back To Sections <x-lucide-arrow-up aria-hidden="true" /></a>
                </div>
                @if ($timelineError)
                    <p class="p-3 text-sm text-rs-muted" role="alert">Case activity could not be loaded right now.</p>
                @else
                    <div class="table-wrap" tabindex="0" role="region" aria-labelledby="case-activity-heading">
                        <table class="data-table">
                            <caption class="sr-only">Latest 20 case activities, newest first</caption>
                            <thead>
                                <tr>
                                    <th scope="col" aria-sort="descending">Date &amp; Time</th>
                                    <th scope="col">Activity Type</th>
                                    <th scope="col">Details</th>
                                    <th scope="col">Officer</th>
                                    <th scope="col" class="text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($timeline as $event)
                                    <tr>
                                        <td class="whitespace-nowrap tabular-nums">{{ $date($event->event_at, 'j M Y, g:i a') }}</td>
                                        <td class="font-semibold">{{ $event->event_type }}</td>
                                        <td class="min-w-40 [overflow-wrap:anywhere]">{{ $event->event_details ?? '—' }}</td>
                                        <td>{{ $event->officer_id ? $person($event->officer_id) : '—' }}</td>
                                        <td class="text-right">
                                            <button type="button" class="btn btn-outline btn-sm whitespace-nowrap"
                                                    data-dialog-open="activity-detail-{{ $loop->index }}" aria-haspopup="dialog">
                                                View Details<span class="sr-only"> for {{ $event->event_type }} at {{ $date($event->event_at, 'j M Y, g:i a') }}</span>
                                            </button>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="text-rs-muted">No activity recorded yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>
    </div>

    @unless ($timelineError)
        @foreach ($timeline as $event)
            <?php
                $ref = $event->event_id ?? null;
                $kind = strtolower($event->event_type);
                $assigned = str_contains($kind, 'assign');
                $assignment = $assigned && $ref ? $assignments->firstWhere('case_assignment_id', $ref) : null;
                $file = $ref && str_contains($kind, 'evidence') ? $evidence->firstWhere('evidence_id', $ref) : null;
                $finding = $ref && (str_contains($kind, 'finding') || str_contains($kind, 'log')) ? $logs->firstWhere('log_id', $ref) : null;
                $statement = $ref && str_contains($kind, 'statement') ? $statements->firstWhere('case_statement_id', $ref) : null;
                $actor = $assigned ? ($assignment->assigned_by ?? null) : $event->officer_id;
                $facts = [
                    'Case ID' => $case->case_id,
                    'Date & Time' => $date($event->event_at, 'j M Y, g:i:s a'),
                    'Activity Type' => $event->event_type,
                    'Performed By' => $actor ? $person($actor) : 'Not recorded',
                    'Assigned Officer' => $assigned ? ($event->officer_id ? $person($event->officer_id) : 'Unknown') : null,
                    'Details' => $event->event_details,
                    'Description' => $file->description ?? null,
                    'Finding' => $finding->findings ?? null,
                    'Statement From' => $statement->full_name ?? null,
                    'Record ID' => $ref,
                ];
            ?>
            <x-dialog id="activity-detail-{{ $loop->index }}" title="Activity Details">
                <dl class="p-4">
                    @foreach ($facts as $label => $value)
                        @if ($value !== null && $value !== '')
                            <div class="flex flex-wrap gap-2 border-b border-rs-line py-2">
                                <dt class="min-w-36 text-sm text-rs-muted">{{ $label }}</dt>
                                <dd class="min-w-0 flex-1 whitespace-pre-line [overflow-wrap:anywhere]">{{ $value }}</dd>
                            </div>
                        @endif
                    @endforeach
                </dl>
            </x-dialog>
        @endforeach
    @endunless

    @if ($canInvestigate)

    <x-dialog id="log-dialog" title="Add A Finding To {{ $case->case_id }}" bag="log">
        <form method="POST" action="{{ route('police.cases.logs', $case->case_id) }}" class="grid gap-3 p-4" data-submitting="Adding..."
              data-confirm="Add this finding to the log?" data-confirm-detail="Log entries cannot be edited or removed later.">
            @csrf
            <div class="field">
                <label for="findings">Finding</label>
                <textarea id="findings" name="findings" rows="4" maxlength="1000" class="input" autofocus
                          placeholder="e.g. Site visited, skid marks measured, CCTV requested from the petrol station."
                          @error('findings', 'log') aria-invalid="true" aria-describedby="findings-error" @enderror>{{ old('findings') }}</textarea>
                @error('findings', 'log') <p id="findings-error" class="field-error">{{ $message }}</p> @enderror
            </div>
            <div class="flex flex-wrap justify-end gap-2">
                <button type="button" class="btn btn-outline" data-dialog-close>Cancel</button>
                <button type="submit" class="btn btn-primary"><span data-label>Add To Log</span></button>
            </div>
        </form>
    </x-dialog>

    {{-- Dialogs --}}
    @unless ($openInspection)
        <x-dialog id="referral-dialog" title="Refer {{ $case->case_id }} To Road Inspectors" bag="referral">
            <form method="POST" action="{{ route('police.cases.referral', $case->case_id) }}" class="grid gap-3 p-4" data-submitting="Sending...">
                @csrf
                <div class="field">
                    <label for="ref-location">Stretch Of Road To Check</label>
                    <input id="ref-location" name="location_area" type="text" maxlength="200" class="input" autofocus
                           value="{{ old('location_area', $origin ? \Illuminate\Support\Str::beforeLast($origin->location_description, ',') : '') }}"
                           @error('location_area', 'referral') aria-invalid="true" aria-describedby="ref-location-error" @enderror>
                    @error('location_area', 'referral') <p id="ref-location-error" class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="ref-note">What Should They Look At?</label>
                    <textarea id="ref-note" name="request_note" rows="3" maxlength="500" class="input"
                              placeholder="e.g. Deep pothole in the left lane where the motorcycle skidded; the street light there is not working."
                              @error('request_note', 'referral') aria-invalid="true" aria-describedby="ref-note-error" @enderror>{{ old('request_note') }}</textarea>
                    @error('request_note', 'referral') <p id="ref-note-error" class="field-error">{{ $message }}</p> @enderror
                </div>
                <p class="text-sm text-rs-muted">This sends a request to the road inspectors' queue and adds a note to the investigation log.
                    When they finish, their findings are added to the log too.</p>
                <div class="flex flex-wrap justify-end gap-3">
                    <button type="button" class="btn btn-outline" data-dialog-close>Cancel</button>
                    <button type="submit" class="btn btn-primary"><span data-label>Send To Road Inspectors</span></button>
                </div>
            </form>
        </x-dialog>
    @endunless

    @if ($people->isNotEmpty() && $violationTypes->isNotEmpty())
        {{-- Writes to the Enforcement database; the offender is a person from this case (Case database). --}}
        <x-dialog id="case-violation-dialog" title="Record A Violation For {{ $case->case_id }}" bag="caseViolation">
            <form method="POST" action="{{ route('police.cases.violations', $case->case_id) }}" class="grid gap-3 p-4" data-submitting="Recording...">
                @csrf
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="field">
                        <label for="cv-person">Offender</label>
                        <select id="cv-person" name="identity_id" autofocus class="input" @error('identity_id', 'caseViolation') aria-invalid="true" aria-describedby="cv-person-error" @enderror>
                            @foreach ($people as $p)<option value="{{ $p->identity_id }}" @selected(old('identity_id') === $p->identity_id)>{{ $p->full_name }} ({{ $p->role_name }}{{ $p->vehicle_plate_number_id ? ', '.$p->vehicle_plate_number_id : '' }})</option>@endforeach
                        </select>
                        @error('identity_id', 'caseViolation') <p id="cv-person-error" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="field">
                        <label for="cv-type">Offence</label>
                        <select id="cv-type" name="violation_type_id" class="input">
                            @foreach ($violationTypes as $id => $name)<option value="{{ $id }}" @selected(old('violation_type_id') === $id)>{{ $name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="cv-date">When The Offence Happened</label>
                        <input id="cv-date" name="violation_date" type="datetime-local" class="input"
                               value="{{ old('violation_date', Carbon::parse($origin->date_submitted ?? $case->created_date)->format('Y-m-d\TH:i')) }}"
                               @error('violation_date', 'caseViolation') aria-invalid="true" aria-describedby="cv-date-error" @enderror>
                        @error('violation_date', 'caseViolation') <p id="cv-date-error" class="field-error">{{ $message }}</p> @enderror
                    </div>
                </div>
                <p class="text-sm text-rs-muted">The offender's name and plate number are taken from the person and vehicle recorded in this case.</p>
                <x-violation-description id="cv-description" bag="caseViolation" placeholder="e.g. Skid marks show about 90 km/h in a 60 zone" />
                <div class="flex flex-wrap justify-end gap-3">
                    <button type="button" class="btn btn-outline" data-dialog-close>Cancel</button>
                    <button type="submit" class="btn btn-primary"><span data-label>Record Violation</span></button>
                </div>
            </form>
        </x-dialog>
    @endif

    <x-dialog id="person-dialog" title="Add A Person To {{ $case->case_id }}" bag="person">
        <form method="POST" action="{{ route('police.cases.people', $case->case_id) }}" class="grid gap-3 p-4" data-submitting="Adding...">
            @csrf
            <div class="field">
                <label for="person-full_name">Full Name <span class="text-rs-red" aria-hidden="true">*</span></label>
                <input id="person-full_name" autofocus name="full_name" type="text" maxlength="150" required class="input" value="{{ old('full_name') }}" placeholder="As on their IC"
                       @error('full_name', 'person') aria-invalid="true" aria-describedby="person-full_name-error" @enderror>
                @error('full_name', 'person') <p id="person-full_name-error" class="field-error">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="person-ic">IC Number</label>
                <input id="person-ic" name="ic_number" type="text" inputmode="numeric" maxlength="14" class="input tabular-nums" data-ic-input
                       value="{{ old('ic_number') }}" placeholder="900101-04-5123" aria-describedby="person-ic-help @error('ic_number', 'person') person-ic-error @enderror"
                       @error('ic_number', 'person') aria-invalid="true" @enderror>
                <p id="person-ic-help" class="field-help">Leave empty if the person has no Malaysian IC.</p>
                @error('ic_number', 'person') <p id="person-ic-error" class="field-error">{{ $message }}</p> @enderror
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <div class="field">
                    <label for="person-person_role_id">Role <span class="text-rs-red" aria-hidden="true">*</span></label>
                    <select id="person-person_role_id" name="person_role_id" class="input">
                        @foreach ($lookups['personRoles'] as $id => $name)<option value="{{ $id }}" @selected(old('person_role_id') === $id)>{{ $name }}</option>@endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="person-vehicle">Vehicle</label>
                    <select id="person-vehicle" name="vehicle_plate_number_id" class="input"
                            @error('vehicle_plate_number_id', 'person') aria-invalid="true" aria-describedby="person-vehicle-error" @enderror>
                        <option value="">None (pedestrian or witness)</option>
                        @foreach ($vehicles as $v)<option value="{{ $v->vehicle_plate_number_id }}" @selected(old('vehicle_plate_number_id') === $v->vehicle_plate_number_id)>{{ $v->vehicle_plate_number_id }}, {{ $v->vehicle_model }}</option>@endforeach
                    </select>
                    @error('vehicle_plate_number_id', 'person') <p id="person-vehicle-error" class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="person-injury">Injury</label>
                    <select id="person-injury" name="injury_status_id" class="input">
                        @foreach ($lookups['injuryStatuses'] as $id => $name)<option value="{{ $id }}" @selected(old('injury_status_id') === $id)>{{ $name }}</option>@endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="person-legal">Legal Status</label>
                    <select id="person-legal" name="legal_status_id" class="input">
                        @foreach ($lookups['legalStatuses'] as $id => $name)<option value="{{ $id }}" @selected(old('legal_status_id') === $id)>{{ $name }}</option>@endforeach
                    </select>
                </div>
            </div>
            <div class="field">
                <label for="person-contact">Phone Or Other Contact</label>
                <input id="person-contact" name="contact_info" type="text" maxlength="50" class="input" value="{{ old('contact_info') }}" placeholder="012-345 6789">
            </div>
            <div class="field">
                <label for="person-description">Notes</label>
                <input id="person-description" name="description" type="text" maxlength="500" class="input" value="{{ old('description') }}"
                       placeholder="e.g. Rider of the motorcycle, taken to Hospital Melaka">
            </div>
            <div class="flex flex-wrap justify-end gap-3">
                <button type="button" class="btn btn-outline" data-dialog-close>Cancel</button>
                <button type="submit" class="btn btn-primary"><span data-label>Add Person</span></button>
            </div>
        </form>
    </x-dialog>

    <x-dialog id="vehicle-dialog" title="Add A Vehicle To {{ $case->case_id }}" bag="vehicle">
        <form method="POST" action="{{ route('police.cases.vehicles', $case->case_id) }}" class="grid gap-3 p-4" data-submitting="Adding...">
            @csrf
            <div class="grid gap-3 sm:grid-cols-2">
                <div class="field">
                    <label for="vehicle-plate">Plate Number <span class="text-rs-red" aria-hidden="true">*</span></label>
                    <input id="vehicle-plate" autofocus name="vehicle_plate_number_id" type="text" maxlength="20" required class="input uppercase" value="{{ old('vehicle_plate_number_id') }}"
                           placeholder="MCD 4821" autocapitalize="characters"
                           @error('vehicle_plate_number_id', 'vehicle') aria-invalid="true" aria-describedby="vehicle-plate-error" @enderror>
                    @error('vehicle_plate_number_id', 'vehicle') <p id="vehicle-plate-error" class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="vehicle-type">Type <span class="text-rs-red" aria-hidden="true">*</span></label>
                    <select id="vehicle-type" name="vehicle_type_id" class="input">
                        @foreach ($lookups['vehicleTypes'] as $id => $name)<option value="{{ $id }}" @selected(old('vehicle_type_id') === $id)>{{ $name }}</option>@endforeach
                    </select>
                </div>
            </div>
            <div class="field">
                <label for="vehicle-model">Make And Model <span class="text-rs-red" aria-hidden="true">*</span></label>
                <input id="vehicle-model" name="vehicle_model" type="text" maxlength="100" required class="input" value="{{ old('vehicle_model') }}" placeholder="Perodua Myvi"
                       @error('vehicle_model', 'vehicle') aria-invalid="true" aria-describedby="vehicle-model-error" @enderror>
                @error('vehicle_model', 'vehicle') <p id="vehicle-model-error" class="field-error">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="vehicle-damage">Damage</label>
                <select id="vehicle-damage" name="damage_status" class="input">
                    @foreach (\App\Http\Controllers\Police\CaseController::DAMAGE as $d)<option value="{{ $d }}" @selected(old('damage_status', 'Minor') === $d)>{{ $d }}</option>@endforeach
                </select>
            </div>
            <div class="flex flex-wrap justify-end gap-3">
                <button type="button" class="btn btn-outline" data-dialog-close>Cancel</button>
                <button type="submit" class="btn btn-primary"><span data-label>Add Vehicle</span></button>
            </div>
        </form>
    </x-dialog>

    <x-dialog id="evidence-dialog" title="Upload Evidence To {{ $case->case_id }}" bag="evidence">
        <form method="POST" action="{{ route('police.cases.evidence', $case->case_id) }}" enctype="multipart/form-data" class="grid gap-3 p-4" data-submitting="Uploading...">
            @csrf
            <div class="field">
                <label for="evidence-file">File <span class="text-rs-red" aria-hidden="true">*</span></label>
                <input id="evidence-file" autofocus name="file" type="file" required accept=".jpg,.jpeg,.png,.webp,.pdf" class="input py-2"
                       aria-describedby="evidence-file-help @error('file', 'evidence') evidence-file-error @enderror" @error('file', 'evidence') aria-invalid="true" @enderror>
                <p id="evidence-file-help" class="field-help">A photo (JPG, PNG, WebP) or a PDF, up to 20 MB.</p>
                @error('file', 'evidence') <p id="evidence-file-error" class="field-error">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="evidence-type">Type</label>
                <select id="evidence-type" name="evidence_type_id" class="input">
                    @foreach ($lookups['evidenceTypes'] as $id => $name)<option value="{{ $id }}" @selected(old('evidence_type_id') === $id)>{{ $name }}</option>@endforeach
                </select>
            </div>
            <div class="field">
                <label for="evidence-description">Description</label>
                <input id="evidence-description" name="description" type="text" maxlength="500" class="input" value="{{ old('description') }}" placeholder="e.g. Sketch plan of the junction">
            </div>
            <div class="flex flex-wrap justify-end gap-3">
                <button type="button" class="btn btn-outline" data-dialog-close>Cancel</button>
                <button type="submit" class="btn btn-primary"><span data-label>Upload</span></button>
            </div>
        </form>
    </x-dialog>

    @if ($people->isNotEmpty())
        <x-dialog id="statement-dialog" title="Record A Statement For {{ $case->case_id }}" bag="statement">
            <form method="POST" action="{{ route('police.cases.statements', $case->case_id) }}" enctype="multipart/form-data" class="grid gap-3 p-4" data-submitting="Saving...">
                @csrf
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="field">
                        <label for="statement-person">Statement From</label>
                        <select id="statement-person" autofocus name="identity_id" class="input">
                            @foreach ($people as $p)<option value="{{ $p->identity_id }}" @selected(old('identity_id') === $p->identity_id)>{{ $p->full_name }} ({{ $p->role_name }})</option>@endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="statement-type">Type</label>
                        <select id="statement-type" name="statement_type" class="input">
                            @foreach (\App\Http\Controllers\Police\CaseController::STATEMENT_TYPES as $t)<option value="{{ $t }}" @selected(old('statement_type') === $t)>{{ $t }}</option>@endforeach
                        </select>
                    </div>
                </div>
                <div class="field">
                    <label for="statement-file">Signed Statement <span class="text-rs-red" aria-hidden="true">*</span></label>
                    <input id="statement-file" name="file" type="file" required accept=".pdf,.jpg,.jpeg,.png,.webp" class="input py-2"
                           aria-describedby="statement-file-help @error('file', 'statement') statement-file-error @enderror" @error('file', 'statement') aria-invalid="true" @enderror>
                    <p id="statement-file-help" class="field-help">A scan or photo of the signed statement (PDF or image), up to 20 MB.</p>
                    @error('file', 'statement') <p id="statement-file-error" class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="flex flex-wrap justify-end gap-3">
                    <button type="button" class="btn btn-outline" data-dialog-close>Cancel</button>
                    <button type="submit" class="btn btn-primary"><span data-label>Save Statement</span></button>
                </div>
            </form>
        </x-dialog>
    @endif
    {{-- One edit dialog per person. Only the one that failed validation reopens with its errors. --}}
    @foreach ($people as $p)
        @php($failed = old('edited_id') === $p->identity_id)
        <x-dialog id="edit-person-{{ $p->identity_id }}" title="Edit {{ $p->full_name }}" :bag="$failed ? 'editPerson' : null">
            <form method="POST" action="{{ route('police.cases.people.update', [$case->case_id, $p->identity_id]) }}" class="grid gap-3 p-4" data-submitting="Saving..."
                  data-confirm="Save changes to {{ $p->full_name }}?">
                @csrf @method('PATCH')
                <input type="hidden" name="edited_id" value="{{ $p->identity_id }}">
                <p class="text-sm text-rs-muted">{{ $p->role_name }}@if ($p->vehicle_plate_number_id) of {{ $p->vehicle_plate_number_id }}@endif. Name and role are fixed once recorded.</p>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="field">
                        <label for="edit-ic-{{ $p->identity_id }}">IC Number</label>
                        <input id="edit-ic-{{ $p->identity_id }}" name="ic_number" type="text" inputmode="numeric" maxlength="14" class="input tabular-nums" data-ic-input
                               value="{{ $failed ? old('ic_number') : $p->ic_number }}" placeholder="900101-04-5123"
                               @if ($failed && $errors->editPerson->has('ic_number')) aria-invalid="true" aria-describedby="edit-ic-{{ $p->identity_id }}-error" @endif>
                        @if ($failed) @error('ic_number', 'editPerson') <p id="edit-ic-{{ $p->identity_id }}-error" class="field-error">{{ $message }}</p> @enderror @endif
                    </div>
                    <div class="field">
                        <label for="edit-contact-{{ $p->identity_id }}">Phone Or Other Contact</label>
                        <input id="edit-contact-{{ $p->identity_id }}" name="contact_info" type="text" maxlength="50" class="input"
                               value="{{ $failed ? old('contact_info') : $p->contact_info }}" placeholder="012-3456789">
                    </div>
                    <div class="field">
                        <label for="edit-injury-{{ $p->identity_id }}">Injury</label>
                        <select id="edit-injury-{{ $p->identity_id }}" name="injury_status_id" class="input">
                            @foreach ($lookups['injuryStatuses'] as $id => $name)<option value="{{ $id }}" @selected(($failed ? old('injury_status_id') : $p->injury_status_id) === $id)>{{ $name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="edit-legal-{{ $p->identity_id }}">Legal Status</label>
                        <select id="edit-legal-{{ $p->identity_id }}" name="legal_status_id" class="input">
                            @foreach ($lookups['legalStatuses'] as $id => $name)<option value="{{ $id }}" @selected(($failed ? old('legal_status_id') : $p->legal_status_id) === $id)>{{ $name }}</option>@endforeach
                        </select>
                    </div>
                </div>
                <div class="field">
                    <label for="edit-notes-{{ $p->identity_id }}">Notes</label>
                    <input id="edit-notes-{{ $p->identity_id }}" name="description" type="text" maxlength="500" class="input"
                           value="{{ $failed ? old('description') : $p->description }}" placeholder="e.g. Taken to Hospital Melaka">
                </div>
                <div class="flex flex-wrap justify-end gap-2">
                    <button type="button" class="btn btn-outline" data-dialog-close>Cancel</button>
                    <button type="submit" class="btn btn-primary"><span data-label>Save Changes</span></button>
                </div>
            </form>
        </x-dialog>
    @endforeach

    @endif
    
</x-layouts.portal>
