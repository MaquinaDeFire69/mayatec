<?php

return [
    // false = modo simulado: no se envía nada a Meta, el mensaje queda en storage/logs/laravel.log
    'enabled' => (bool) env('WHATSAPP_ENABLED', false),

    'token' => env('WHATSAPP_TOKEN'),
    'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
    'api_version' => env('WHATSAPP_API_VERSION', 'v24.0'),

    'template' => env('WHATSAPP_TEMPLATE', 'alerta_reporte'),
    'language' => env('WHATSAPP_TEMPLATE_LANG', 'es_MX'),

    // Webhook (estados de entrega y mensajes entrantes como BAJA)
    'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),
    'app_secret' => env('WHATSAPP_APP_SECRET'),

    // Prefijo para números de 10 dígitos: 52 o 521 (algunos proveedores piden el 1 en móviles de México)
    'country_prefix' => env('WHATSAPP_COUNTRY_PREFIX', '52'),

    // No avisar a la misma suscripción más de una vez en este tiempo
    'cooldown_minutes' => (int) env('WHATSAPP_COOLDOWN_MINUTES', 15),

    // Enlace al mapa que va dentro del mensaje (usa la URL pública cuando publiques)
    'map_url' => env('WHATSAPP_MAP_URL'),
];
