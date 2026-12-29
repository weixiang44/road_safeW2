@php use Illuminate\Support\Carbon; @endphp
<x-layouts.portal title="Schedule an inspection" heading="Schedule a road inspection" subheading="Pick a road, a date and who carries it out.">
    <nav aria-label="Breadcrumb" class="-mt-1 mb-2 text-sm"><a href="{{ route('inspector.inspections.index') }}" class="font-semibold text-rs-blue underline">Inspections</a>
        <span class="text-rs-muted">/ New Inspection</span></nav>

    @if ($errors->any())
        <div class="notice notice-error mb-4" role="alert" tabindex="-1" id="error-summary">
            <x-lucide-circle-alert aria-hidden="true" />
            <div>
                <p class="font-semibold">Nothing was saved. Fix {{ $errors->count() === 1 ? 'this' : 'these '.$errors->count() }} first:</p>
                <ul class="mt-1 list-disc pl-5">
                    @foreach ($errors->keys() as $field)<li><a href="#{{ $field }}" class="underline">{{ $errors->first($field) }}</a></li>@endforeach
                </ul>
            </div>
        </div>
        <script>document.getElementById('error-summary').focus();</script>
    @endif

    <div class="grid gap-3 xl:grid-cols-[minmax(0,1.3fr)_minmax(300px,1fr)]">
        <form method="POST" action="{{ route('inspector.inspections.store') }}" class="card grid content-start gap-3 p-4" data-submitting="Scheduling...">
            @csrf
            <div class="field">
                <label for="case_id">1. Accident case</label>
                <select id="case_id" name="case_id" class="input" data-fills="location_area" @error('case_id') aria-invalid="true" aria-describedby="case_id-error" @enderror>
                    <option value="" data-location="">None, this is a routine check</option>
                    @foreach ($allOpen as $c)
                        @php($place = $locations[$c->location_id] ?? '')
                        <option value="{{ $c->case_id }}" data-location="{{ \Illuminate\Support\Str::beforeLast($place, ',') }}"
                                @selected(old('case_id', $selectedCase) === $c->case_id)>{{ $c->case_id }}: {{ $c->case_name }}</option>
                    @endforeach
                </select>
                <p class="field-help">Open cases only. Choosing one fills in the area below.</p>
                @error('case_id') <p id="case_id-error" class="field-error">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="location_area">2. Road or area <span class="text-rs-red" aria-hidden="true">*</span></label>
                <input id="location_area" name="location_area" type="text" maxlength="200" required class="input" value="{{ old('location_area') }}"
                       placeholder="Jalan Ayer Keroh, near MITC" @error('location_area') aria-invalid="true" aria-describedby="location_area-error" @enderror>
                @error('location_area') <p id="location_area-error" class="field-error">{{ $message }}</p> @enderror
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <div class="field">
                    <label for="inspection_date">Date and time <span class="text-rs-red" aria-hidden="true">*</span></label>
                    <input id="inspection_date" name="inspection_date" type="datetime-local" required class="input"
                           value="{{ old('inspection_date', now()->addDay()->setTime(10, 0)->format('Y-m-d\TH:i')) }}"
                           @error('inspection_date') aria-invalid="true" aria-describedby="inspection_date-error" @enderror>
                    @error('inspection_date') <p id="inspection_date-error" class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="inspector_id">4. Inspector</label>
                    @if ($inspectorsError)
                        <p class="field-error">{{ $inspectorsError }}</p>
                    @else
                        <select id="inspector_id" name="inspector_id" class="input" @error('inspector_id') aria-invalid="true" aria-describedby="inspector_id-error" @enderror>
                            @foreach ($inspectors as $id => $name)<option value="{{ $id }}" @selected(old('inspector_id', auth()->id()) === $id)>{{ $name }}</option>@endforeach
                        </select>
                    @endif
                    @error('inspector_id') <p id="inspector_id-error" class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>
            <div><button type="submit" class="btn btn-primary"><x-lucide-calendar-plus aria-hidden="true" /><span data-label>Schedule inspection</span></button></div>
        </form>

        {{-- Cases still waiting for an inspection: the work the DFD sends from case management to road inspection. --}}
        <section class="card self-start" aria-labelledby="waiting-heading">
            <div class="card-head"><h2 id="waiting-heading">Open cases with no inspection</h2></div>
            @if ($casesError)
                <x-db-error :message="$casesError" />
            @elseif ($uncovered->isEmpty())
                <p class="p-3 text-sm text-rs-muted">Every open accident case already has an inspection.</p>
            @else
                <ul class="px-3 pb-1">
                    @foreach ($uncovered as $c)
                        <li class="flex items-center justify-between gap-3 border-t border-rs-line py-2 first:border-t-0">
                            <div class="min-w-0">
                                <p class="font-semibold">{{ $c->case_name }}</p>
                                <p class="text-sm text-rs-muted">{{ $c->case_id }} · opened {{ Carbon::parse($c->created_date)->format('j M') }}@if (isset($locations[$c->location_id])) · {{ $locations[$c->location_id] }}@endif</p>
                            </div>
                            <a href="{{ route('inspector.inspections.create', ['case' => $c->case_id]) }}" class="btn btn-outline btn-sm shrink-0">Choose<span class="sr-only"> {{ $c->case_id }}</span></a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</x-layouts.portal>
