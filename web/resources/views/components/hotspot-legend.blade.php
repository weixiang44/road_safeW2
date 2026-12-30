@props(['layers' => false, 'planned' => 'Planned patrol'])

{{-- Legend in words and shapes, so the map does not rely on colour alone. --}}
<div class="flex flex-wrap gap-x-4 gap-y-1 border-t border-rs-line px-3 py-2 text-xs">
    <span class="font-semibold">Risk zones:</span>
    @foreach (['Critical' => '#b3261e', 'High' => '#c2410c', 'Medium' => '#dca604', 'Low' => '#15803d'] as $level => $colour)
        <span class="inline-flex items-center gap-1.5"><span class="size-3.5 rounded-full border-2" style="border-color: {{ $colour }}; background: {{ $colour }}40" aria-hidden="true"></span>{{ $level }}</span>
    @endforeach
    @if ($layers)
        <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-rs-navy" aria-hidden="true"></span>Accident</span>
        <span class="inline-flex items-center gap-1.5"><span class="size-3 rotate-45 border-2 border-white bg-rs-orange outline outline-1 outline-rs-orange" aria-hidden="true"></span>Open hazard</span>
        <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded-sm border-2 border-rs-navy bg-rs-amber" aria-hidden="true"></span>{{ $planned }}</span>
    @endif
</div>

<details class="border-t border-rs-line px-3 py-2 text-sm">
    <summary class="font-semibold text-rs-blue">
        How Does The AI Prediction Work?
    </summary>

    <div class="mt-3 space-y-3">

        <p>
            RoadSafe uses Artificial Intelligence (AI) through
            two machine learning algorithms, DBSCAN and Random
            Forest, to identify accident hotspots and predict
            the likelihood of future accidents in Melaka.
        </p>

        <div>
            <h3 class="font-semibold text-rs-ink">
                1. Hotspot Identification (DBSCAN)
            </h3>

            <p class="mt-1 text-rs-muted">
                DBSCAN (Density-Based Spatial Clustering of
                Applications with Noise) is an unsupervised
                machine learning algorithm that groups nearby
                accidents based on their geographical locations.
                A hotspot begins where at least three verified
                accident reports are found within a 400-metre
                neighbourhood. Connected groups may form larger
                hotspot zones.
            </p>
        </div>

        <div>
            <h3 class="font-semibold text-rs-ink">
                2. Historical Data Analysis
            </h3>

            <p class="mt-1 text-rs-muted">
                The system analyses several factors that may
                help predict future accident risks, including
            </p>

            <ul class="mt-2 list-disc space-y-1 pl-5 text-rs-muted">
                <li>
                    Accident frequency over the past 30, 90,
                    180 and 365 days.
                </li>
                <li>
                    Number of days since the latest accident report.
                </li>
                <li>
                    Percentage of accident reports submitted
                    during nighttime.
                </li>
                <li>
                    Nearby unresolved road hazards, when available.
                </li>
                <li>
                    Nearby traffic patrol activities within
                    the past 90 days, when available.
                </li>
            </ul>
        </div>

        <div>
            <h3 class="font-semibold text-rs-ink">
                3. Accident Risk Prediction (Random Forest)
            </h3>

            <p class="mt-1 text-rs-muted">
                Random Forest is a supervised machine learning
                algorithm that learns from historical data to
                recognise patterns associated with recurring
                accidents.
            </p>

            <p class="mt-2 text-rs-muted">
                The model uses 300 decision trees, each analysing
                different combinations of historical information.
                The probability estimates from these trees are
                combined to calculate the likelihood of another
                accident being reported in each hotspot zone
                within the next 30 days.
            </p>
        </div>

        <div>
            <h3 class="font-semibold text-rs-ink">
                4. Risk Level Classification
            </h3>

            <p class="mt-1 text-rs-muted">
                Each hotspot is classified into one of four risk
                levels based on its predicted probability.
            </p>

            <div class="mt-2 space-y-1">

                <div class="flex items-center gap-2">
                    <span class="size-3 rounded-full"
                          style="background-color: #b3261e"></span>
                    <strong>Critical</strong> — 75% and above
                </div>

                <div class="flex items-center gap-2">
                    <span class="size-3 rounded-full"
                          style="background-color: #c2410c"></span>
                    <strong>High</strong> — 50% to below 75%
                </div>

                <div class="flex items-center gap-2">
                    <span class="size-3 rounded-full"
                          style="background-color: #dca604"></span>
                    <strong>Medium</strong> — 25% to below 50%
                </div>

                <div class="flex items-center gap-2">
                    <span class="size-3 rounded-full"
                          style="background-color: #15803d"></span>
                    <strong>Low</strong> — Below 25%
                </div>

            </div>
        </div>

        <div>
            <h3 class="font-semibold text-rs-ink">
                5. Understanding The Prediction
            </h3>

            <p class="mt-1 text-rs-muted">
                For example, a hotspot with a predicted risk of
                80% is classified as Critical. This means the
                model estimates an 80% probability of at least
                one additional accident being reported in that
                area within 30 days of the prediction date.
            </p>

            <p class="mt-2 text-rs-muted">
                This information helps road users exercise greater
                caution and assists authorities in prioritising
                patrols, road inspections and preventive measures.
            </p>
        </div>

        <div class="rounded-lg bg-rs-canvas p-3 text-xs text-rs-muted">
            <strong>Disclaimer</strong>

            <p class="mt-1">
                AI predictions are statistical estimates based
                on available historical data. They cannot guarantee
                whether an accident will occur or determine an
                individual's personal accident risk. Road users
                should always remain alert regardless of the
                predicted risk level.
            </p>
        </div>

    </div>
</details>
