<?php

return [
    // Express El Salvador migró a T&T (Facilito ERP); el panel Nova viejo ya no acepta nuestro login.
    'enabled' => (bool) env('SISTRACK_ENABLED', true),
    // false = las órdenes que quedaron en el Sistrack viejo (Nova) ya no se sincronizan.
    'nova_enabled' => (bool) env('SISTRACK_NOVA_ENABLED', true),
    'base_url' => rtrim((string) env('SISTRACK_BASE_URL', 'https://expresselsalvador.sistrack.net'), '/'),
    'email' => env('SISTRACK_EMAIL'),
    'password' => env('SISTRACK_PASSWORD'),
    // Emisor por defecto en Express El Salvador (campo oculto al crear orden).
    'sender_id' => (int) env('SISTRACK_SENDER_ID', 67306),
];
