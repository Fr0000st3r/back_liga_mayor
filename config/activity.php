<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Cuentas admin autorizadas para /admin/actividad
    |--------------------------------------------------------------------------
    | Lista separada por comas de correos o usernames en .env.
    */
    'admin_emails' => array_values(array_filter(array_map(
        fn (string $v) => strtolower(trim($v)),
        explode(',', (string) env('ACTIVITY_ADMIN_EMAILS', ''))
    ))),

    'admin_usernames' => array_values(array_filter(array_map(
        fn (string $v) => strtolower(trim($v)),
        explode(',', (string) env('ACTIVITY_ADMIN_USERNAMES', ''))
    ))),

    /*
    |--------------------------------------------------------------------------
    | Alertas de soporte / piloto
    |--------------------------------------------------------------------------
    | Eventos clave: first_login, first_score_saved, api_error.
    | Si alert_webhook_url está vacío, solo se registra en log como hook listo.
    */
    'alerts_enabled' => filter_var(env('ACTIVITY_ALERTS_ENABLED', true), FILTER_VALIDATE_BOOL),
    'alert_webhook_url' => env('ACTIVITY_ALERT_WEBHOOK_URL'),
];
