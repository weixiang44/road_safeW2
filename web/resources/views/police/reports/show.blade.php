@php
    use Illuminate\Support\Carbon;
    $submitted = Carbon::parse($report->date_submitted);
@endphp
<x-layouts.portal :title="$report->report_id" :heading="'Report '.$report->report_id" :subheading="$report->report_type.' · sent '.$submitted->format('j M Y, g:i a')">
    <nav aria-label="Breadcrumb" class="-mt-1 mb-2 text-sm"><a href="{{ route('police.reports.index') }}" class="font-semibold text-rs-blue underline">Accident reports</a>
        <span class="text-rs-muted">/ {{ $report->report_id }}</span></nav>

    {{-- The report itself goes first and in the centre: it is what the officer is deciding on. --}}
    <section class="card mx-auto mb-4 max-w-4xl" aria-labelledby="details-heading">
        <div class="card-head">
            <h2 id="details-heading">What the reporter said</h2>
            <x-status-badge :status="$report->status" />
        </div>
        <div class="p-4">
            <p class="whitespace-pre-line text-lg [overflow-wrap:anywhere]">{{ $report->statement }}</p>
            <dl class="mt-3 grid gap-3 border-t border-rs-line pt-4 text-sm sm:grid-cols-3">
                <div><dt class="text-rs-muted">Reporter</dt><dd class="font-semibold">{{ $report->reporter_name }}</dd>
                    @if ($reporterAccount)<dd class="tabular-nums text-rs-muted">IC {{ $reporterAccount->user_id }}</dd>@endif</div>
                <div><dt class="text-rs-muted">Contact</dt><dd><a href="tel:{{ preg_replace('/[^0-9+]/', '', $report->reporter_contact) }}" class="inline-flex min-h-11 items-center font-semibold text-rs-blue underline">{{ $report->reporter_contact }}</a></dd></div>
                <div><dt class="text-rs-muted">Location</dt><dd>{{ $report->location_description }}</dd></div>
            </dl>
        </div>
    </section>

    <div class="grid gap-3 xl:grid-cols-[minmax(0,1.6fr)_minmax(300px,1fr)]">
        <div class="grid content-start gap-3">
            <section class="card overflow-hidden" aria-labelledby="map-heading">
                <div class="card-head"><h2 id="map-heading">Pinned location</h2>
                    <span class="source-tag tabular-nums">{{ number_format((float) $report->latitude, 5) }}, {{ number_format((float) $report->longitude, 5) }}</span></div>
                <div data-point-map data-lat="{{ $report->latitude }}" data-lng="{{ $report->longitude }}" class="h-72 xl:h-[calc(100dvh-24rem)] xl:min-h-64"
                     role="region" aria-label="Map pin at {{ $report->location_description }}"></div>
            </section>

        </div>

        <div class="grid content-start gap-3">
            @if ($report->status === 'Pending' && auth()->user()->isSeniorPolice()))
                <section class="card p-3" aria-labelledby="decision-heading">
                    <h2 id="decision-heading" class="font-semibold">Your decision</h2>
                    <p class="mt-1 text-sm text-rs-muted">Verifying opens a case and assigns it to you.
                        Rejecting closes the report with no case.</p>
                    <div class="mt-4 flex flex-wrap gap-3">
                        <button type="button" class="btn btn-primary" data-dialog-open="verify-dialog"><x-lucide-check aria-hidden="true" />Verify and open case</button>
                        <button type="button" class="btn btn-outline" data-dialog-open="reject-dialog"><x-lucide-x aria-hidden="true" />Reject</button>
                    </div>
                </section>
                @elseif ($report->status === 'Pending')
                <section class="card p-3" aria-labelledby="pending-heading">
                    <h2 id="pending-heading" class="font-semibold">Verification Status</h2>
                    <p class="mt-1 text-sm text-rs-muted">This report is awaiting verification by a Senior Traffic Officer.
                    </p>  
                </section>

            @else
                <section class="card p-3" aria-labelledby="outcome-heading">
                    <h2 id="outcome-heading" class="font-semibold">Outcome</h2>
                    <p class="mt-1 text-sm">{{ $report->status }} on {{ Carbon::parse($report->verification_date)->format('j M Y, g:i a') }}.</p>
                    @if ($report->case_id)
                        @if ($caseError)
                            <p class="mt-2 text-sm text-rs-red">Case {{ $report->case_id }}: {{ $caseError }}</p>
                        @elseif ($case)
                            <dl class="mt-3 grid gap-2 border-t border-rs-line pt-3 text-sm">
                                <div class="flex justify-between gap-2"><dt class="text-rs-muted">Case</dt><dd><a href="{{ route('police.cases.show', $case->case_id) }}" class="font-bold text-rs-blue underline">{{ $case->case_id }}</a></dd></div>
                                <div class="flex justify-between gap-2"><dt class="text-rs-muted">Name</dt><dd class="text-right">{{ $case->case_name }}</dd></div>
                                <div class="flex justify-between gap-2"><dt class="text-rs-muted">Status</dt><dd><x-status-badge :status="$case->case_status_name" /></dd></div>
                            </dl>
                        @endif
                    @endif
                </section>
            @endif
            <section class="card" aria-labelledby="photos-heading">
                <div class="card-head"><h2 id="photos-heading">Photos and videos from the reporter</h2></div>
                @if ($evidenceError)
                    <x-db-error :message="$evidenceError" />
                @elseif ($evidence->isEmpty())
                    <p class="p-3 text-sm text-rs-muted">The reporter did not attach a photo or video.</p>
                @else
                    <ul class="grid grid-cols-2 gap-2 p-2">
                        @foreach ($evidence as $item)
                            @php($isVideo = str_contains($item->file_path, '/video-') || preg_match('/\.(mp4|mov|webm)$/i', $item->file_path))
                            <li class="overflow-hidden rounded-inner border border-rs-line text-xs">
                                @if ($isVideo)
                                    <video controls preload="metadata" class="aspect-video w-full bg-rs-ink" src="{{ route('police.evidence', $item->evidence_id) }}">
                                        <a href="{{ route('police.evidence', $item->evidence_id) }}">Download the video</a>
                                    </video>
                                @else
                                    <a href="{{ route('police.evidence', $item->evidence_id) }}" target="_blank" rel="noopener">
                                        <img src="{{ route('police.evidence', $item->evidence_id) }}" alt="{{ $item->description ?: 'Photo from the reporter' }}"
                                             width="400" height="300" loading="lazy" class="aspect-[4/3] w-full bg-rs-canvas object-cover">
                                        <span class="sr-only">(opens full size in a new tab)</span>
                                    </a>
                                @endif
                                <p class="px-2 py-1 text-rs-muted">{{ $item->description }} · {{ Carbon::parse($item->upload_date)->format('j M Y, g:i a') }}</p>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    </div>

    @if ($report->status === 'Pending' && auth()->user()->isSeniorPolice())
        {{-- Dialogs for verifying or rejecting the report. --}}
        <dialog id="verify-dialog" aria-labelledby="verify-title" class="m-auto w-[min(32rem,calc(100%-2rem))] rounded-[14px] p-0 backdrop:bg-rs-ink/60">
            <form method="POST" action="{{ route('police.reports.verify', $report->report_id) }}" class="grid gap-3 p-4" data-submitting="Opening case...">
                @csrf
                <h2 id="verify-title" class="text-lg font-semibold">Verify {{ $report->report_id }} and open a case</h2>
                <div class="field">
                    <label for="case_name">Case name</label>
                    <input id="case_name" autofocus name="case_name" type="text" required maxlength="200" class="input"
                           value="{{ old('case_name', $report->report_type.' at '.\Illuminate\Support\Str::before($report->location_description, ',')) }}">
                    <p class="field-help">Shown to officers and to the reporter. You can edit it.</p>
                </div>
                <div class="flex flex-wrap justify-end gap-3">
                    <button type="button" class="btn btn-outline" data-dialog-close>Cancel</button>
                    <button type="submit" class="btn btn-primary"><span data-label>Verify and open case</span></button>
                </div>
            </form>
        </dialog>

        <dialog id="reject-dialog" aria-labelledby="reject-title" class="m-auto w-[min(32rem,calc(100%-2rem))] rounded-[14px] p-0 backdrop:bg-rs-ink/60">
            <form method="POST" action="{{ route('police.reports.reject', $report->report_id) }}" class="grid gap-3 p-4" data-submitting="Rejecting...">
                @csrf
                <h2 id="reject-title" class="text-lg font-semibold">Reject {{ $report->report_id }}?</h2>
                <p>Use this for duplicates, false reports, or accidents outside Melaka. The reporter will see "Rejected", and no case is opened.
                    This cannot be undone from RoadSafe.</p>
                <div class="flex flex-wrap justify-end gap-3">
                    <button type="button" class="btn btn-outline" data-dialog-close>Keep it pending</button>
                    <button type="submit" class="btn btn-danger"><span data-label>Reject report</span></button>
                </div>
            </form>
        </dialog>
    @endif
</x-layouts.portal>
