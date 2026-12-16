<?php

return [
    // The bundled Hub requires actor_id and PostgreSQL generates evidence IDs.
    // Set false only for a legacy Hub that still preallocates evidence IDs.
    'procedure_contract' => env('ENFORCEMENT_PROCEDURE_CONTRACT', true),
];
