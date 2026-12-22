<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Feature flags runtime in-house (ADR 013)
|--------------------------------------------------------------------------
|
| Interruptores de producto que el admin enciende/apaga EN CALIENTE (sin deploy), con despliegue
| por porcentaje. El store vive en la tabla `feature_flags` y lo resuelve `App\Features\FeatureFlags`.
|
| SIN dependencias externas (nada de Pennant/Unleash): es Laravel puro. Degrada a un default seguro
| si la tabla todavía no existe (works-on-fresh-docker): un flag desconocido vale su `$default`.
|
| Esta config NO decide el estado de ningún flag (eso es dato, vive en la tabla). Solo afina el
| cacheo de lectura y declara el CATÁLOGO de flags conocidos para sembrarlos apagados (descubribilidad).
|
*/

return [
    /*
     | TTL (segundos) del cacheo de las filas de flags. Corto a propósito: el admin togglea en caliente
     | y el toggle invalida la caché, pero un TTL acotado acota también la ventana de inconsistencia si
     | varios nodos/procesos la pueblan. 0 = sin caché (leer la tabla en cada consulta).
     */
    'cache_ttl' => (int) env('FEATURE_FLAGS_CACHE_TTL', 10),

    /*
     | Catálogo de flags conocidos (descubribilidad). La migración los siembra con `insertOrIgnore`
     | TODOS apagados (enabled=false, rollout=0): es solo catálogo para que aparezcan en el admin; NO
     | rewirea los gates que hoy leen env/config. Encenderlos es decisión del dueño, desde el admin.
     |
     | Clave = nombre del flag; valor = descripción (para la fila sembrada y la ayuda del admin).
     */
    'catalog' => [
        'demand_forecast' => 'Demand forecasting for SKU replenishment (Track C intelligence).',
        'eta_traffic_aware' => 'Traffic-aware ETA using historical street speeds.',
        'retention_prune' => 'Scheduled retention pruning of hot tables.',
    ],
];
