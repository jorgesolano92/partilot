<?php

return [
    /*
    | Bloquear creación/edición de reservas, sets, diseños, etc. cuando draw_date ya pasó.
    | false = modo depuración (permite operar con sorteos pasados).
    | true  = modo real (recomendado en producción).
    */
    'enforce_draw_date_rules' => filter_var(
        env('LOTTERY_ENFORCE_DRAW_DATE_RULES', true),
        FILTER_VALIDATE_BOOLEAN
    ),

    /** Mensaje genérico si no hay fecha de sorteo en el modelo. */
    'draw_date_passed_message' => 'No se puede continuar: la fecha del sorteo ya ha pasado.',

    /*
    | Cierre automático al vencer la fecha límite de devolución:
    | participaciones físicas no devueltas → vendidas + deuda (devolución entidad→admin).
    |
    | LOTTERY_AUTO_DEADLINE_CLOSURE_ENABLED=false (default) → no ejecuta en cron; usar
    |   php artisan sipart:lottery-deadline-closure --ignore-disabled para pruebas.
    | LOTTERY_ENFORCE_DRAW_DATE_RULES=false → sigue permitiendo operar sorteos pasados en panel
    |   y digitalizar / vincular en cartera fuera del plazo (deadline_date);
    |   el cierre solo mira la fecha límite efectiva, no bloquea por draw_date.
    */
    'auto_deadline_closure' => [
        'enabled' => filter_var(
            env('LOTTERY_AUTO_DEADLINE_CLOSURE_ENABLED', false),
            FILTER_VALIDATE_BOOLEAN
        ),
        'system_user_id' => env('LOTTERY_AUTO_DEADLINE_CLOSURE_USER_ID'),
        'return_reason' => 'Cierre automático por fecha límite de devolución',
    ],

    /*
    | Avisos modal 3/2/1/0 días: superadmin no los recibe por defecto (spec cliente).
    | true = mostrar también a superadmin (depuración / entornos legacy).
    */
    'deadline_reminders' => [
        'superadmin_modal' => filter_var(
            env('LOTTERY_DEADLINE_REMINDER_SUPERADMIN_MODAL', false),
            FILTER_VALIDATE_BOOLEAN
        ),
    ],

    /*
    | Fecha límite de liquidación económica de la lotería vendida (sin donativo):
    | por defecto 2 días antes de la celebración del sorteo (draw_date - 2 días).
    */
    'economic_payment_deadline' => [
        'days_before_draw' => max(1, (int) env('LOTTERY_ECONOMIC_PAYMENT_DAYS_BEFORE_DRAW', 2)),
    ],

    /*
    | Tope de décimos por operación de reserva (0 = sin límite).
    | NEW-F3-04 — configurable vía LOTTERY_MAX_RESERVATION_TICKETS.
    */
    'max_reservation_tickets' => max(0, (int) env('LOTTERY_MAX_RESERVATION_TICKETS', 0)),

    /*
    | Destino del donativo en liquidación entidad→administración.
    | entity (default) → a administración va PVP − donativo (total_participation_amount − donation_amount).
    | administration → a administración va el PVP completo (jugado + donación).
    | Vendedor→entidad no cambia: siempre liquida PVP completo.
    */
    'donation_recipient' => strtolower((string) env('LOTTERY_DONATION_RECIPIENT', 'entity')),

    /*
    | Firma HMAC en URLs QR de participación (SEC-008).
    | require_signature=false + allow_legacy_unsigned=true → QRs impresos sin &sig= siguen válidos.
    | En producción endurecida: PARTICIPATION_QR_REQUIRE_HMAC=true
    */
    'participation_qr_hmac' => [
        'require_signature' => filter_var(
            env('PARTICIPATION_QR_REQUIRE_HMAC', false),
            FILTER_VALIDATE_BOOLEAN
        ),
        'allow_legacy_unsigned' => filter_var(
            env('PARTICIPATION_QR_LEGACY_UNSIGNED', true),
            FILTER_VALIDATE_BOOLEAN
        ),
    ],

    /*
    | URL base embebida en códigos QR impresos (comprobación pública fuera del panel).
    | Solo afecta a la generación de QR; la app extrae el parámetro ref de la URL.
    */
    'participation_qr_public_url' => rtrim(
        env('PARTICIPATION_QR_PUBLIC_URL', 'https://partilot.es'),
        '/'
    ),
];
