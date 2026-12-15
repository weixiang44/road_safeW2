<?php

return [
    // Enable only after the Hub accepts actor_id and generates evidence IDs in PostgreSQL.
    // RoadSafe v2 — Default false keeps the existing Hub payload unchanged.
    'procedure_contract' => env('ENFORCEMENT_PROCEDURE_CONTRACT', false),
];
