<?php

return [
    // Motor de rutas: OpenRouteService (clave gratuita en openrouteservice.org)
    'ors_key' => env('ORS_API_KEY'),
    // api.openrouteservice.org se apagó el 24-nov-2026 (responde 410). La dirección actual es api.heigit.org.
    'ors_url' => env('ORS_URL', 'https://api.heigit.org/openrouteservice'),
    'profile' => env('ORS_PROFILE', 'driving-car'),

    // Radio (metros) que se evita alrededor de cada reporte activo
    'avoid_radius' => ['roja' => (int) env('ROUTE_AVOID_ROJA', 60), 'ambar' => (int) env('ROUTE_AVOID_AMBAR', 40)],

    // Distancia (metros) a la que se considera que una ruta "pasa por" un reporte
    'detect_radius' => ['roja' => 40, 'ambar' => 25],

    // Los reportes a menos de esta distancia del origen o destino no se evitan
    // (si no, no se podría salir ni llegar).
    'endpoint_clearance_m' => 80,

    // Margen (metros) alrededor del origen y destino donde se buscan reportes a evitar
    'corridor_margin_m' => 1500,

    // Distancia máxima entre origen y destino (protege la cuota gratuita del servicio)
    'max_distance_km' => 25,

    'cache_seconds' => 60,
];
