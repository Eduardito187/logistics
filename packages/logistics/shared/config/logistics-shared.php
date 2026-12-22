<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Configuración del núcleo compartido (logistics/shared)
|--------------------------------------------------------------------------
|
| Se fusiona con mergeConfigFrom en SharedServiceProvider, de modo que el proyecto puede sobreescribir
| estos valores desde el .env sin tocar el package.
|
*/

return [
    /*
    | TTL (en segundos) del NIVEL 2 (Valkey) de la caché de 2 niveles de los mapas de nombres del admin
    | (NameCache). El nivel 1 (memo por-request) siempre está activo y es Octane-safe.
    |
    |   > 0  → cachea en Valkey con ese TTL (default 60s = comportamiento histórico idéntico).
    |   = 0  → desactiva Valkey; solo queda el memo por-request (datos siempre frescos cross-request,
    |          útil sin Valkey o para diagnosticar staleness).
    */
    'admin_name_cache_ttl' => (int) env('ADMIN_NAME_CACHE_TTL', 60),
];
