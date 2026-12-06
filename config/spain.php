<?php

/**
 * Puerta territorial España (app).
 *
 * Canónico también en config/partilot.php → spain_location_gate.
 * Variable: PARTILOT_SPAIN_LOCATION_GATE (default false).
 */
return [
    'spain_location_gate' => filter_var(
        env('PARTILOT_SPAIN_LOCATION_GATE', false),
        FILTER_VALIDATE_BOOLEAN
    ),
];
