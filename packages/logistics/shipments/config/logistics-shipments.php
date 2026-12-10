<?php

declare(strict_types=1);

// Configuración del contexto Recepción de envíos. El geocoding completo es open-source y self-host
// (Nominatim/OpenStreetMap): sin Google, sin servicios de pago ni claves de API.
return [
    // Geocodificador: resuelve una dirección a coordenada + confianza (contrato Geocoder).
    'geocoder' => [
        // Proveedor a usar: 'nominatim' (OSM, por defecto) o 'null' (stub neutro). Vacío = AUTO:
        // Nominatim si está habilitado, y si se deshabilita (entornos sin salida), el stub neutro.
        'driver' => env('SHIPMENTS_GEOCODER_DRIVER', 'nominatim'),

        // Caché de resultados: store de Valkey/Redis y TTL en segundos (por defecto 30 días).
        // Las direcciones casi no cambian; cachear evita gastar cuota/llamadas y acelera reprocesos.
        'cache_store' => env('SHIPMENTS_GEOCODER_CACHE_STORE', 'redis'),
        'cache_ttl' => (int) env('SHIPMENTS_GEOCODER_CACHE_TTL', 2592000),

        // Dedup PERSISTENTE (tabla geocoding_cache): deduplica la MISMA dirección entre reprocesos,
        // reinicios y purgas de Valkey, y mide la repetición (hits). Es la fuente dedup durable; el
        // store de Valkey de arriba la acelera por delante (en el geocoder real). Se puede apagar.
        'persistent_cache' => [
            'enabled' => (bool) env('SHIPMENTS_GEOCODER_PERSISTENT_CACHE', true),
        ],

        // Confianza PROVISIONAL del ingreso (sin I/O): se asigna al recibir el pedido, antes de la
        // geocodificación real (asíncrona). Más alta si la fuente ya trajo coordenada; baja si no.
        'provisional' => [
            'with_coordinates' => (int) env('SHIPMENTS_GEOCODER_PROVISIONAL_WITH_COORDS', 70),
            'without_coordinates' => (int) env('SHIPMENTS_GEOCODER_PROVISIONAL_WITHOUT_COORDS', 30),
        ],

        // Criterios de puntaje de confianza (configurables): score base 0..100 por tipo de coincidencia
        // (match exacto vs interpolado vs aproximado), penalización por coincidencia parcial y score
        // cuando el proveedor no ubica la dirección. Los adaptadores los comparten para puntuar igual.
        'scoring' => [
            'match_scores' => [
                'exact' => (int) env('SHIPMENTS_GEOCODER_SCORE_EXACT', 95),
                'interpolated' => (int) env('SHIPMENTS_GEOCODER_SCORE_INTERPOLATED', 80),
                'approximate' => (int) env('SHIPMENTS_GEOCODER_SCORE_APPROXIMATE', 45),
                'none' => (int) env('SHIPMENTS_GEOCODER_SCORE_NONE', 10),
            ],
            'partial_match_penalty' => (int) env('SHIPMENTS_GEOCODER_PARTIAL_PENALTY', 25),
            'no_result_score' => (int) env('SHIPMENTS_GEOCODER_NO_RESULT_SCORE', 10),
        ],

        // Nominatim (OpenStreetMap): geocoder open-source self-host, sin clave ni cuota de pago.
        'nominatim' => [
            // Habilitado por defecto. Se puede apagar (entornos sin salida ni servicio) para caer
            // directo al stub neutro (null).
            'enabled' => (bool) env('SHIPMENTS_GEOCODER_NOMINATIM_ENABLED', true),

            // Endpoint del servicio /search. Por defecto apunta a la instancia Nominatim self-host del
            // docker-compose (NOMINATIM_URL=http://nominatim:8080); SHIPMENTS_GEOCODER_NOMINATIM_ENDPOINT
            // permite fijar la URL /search completa (p. ej. detrás de un proxy o en otro host).
            'endpoint' => env(
                'SHIPMENTS_GEOCODER_NOMINATIM_ENDPOINT',
                rtrim((string) env('NOMINATIM_URL', 'http://nominatim:8080'), '/').'/search',
            ),

            // User-Agent identificable: OBLIGATORIO por la política de OSM (sin él, bloquean).
            'user_agent' => env('SHIPMENTS_GEOCODER_NOMINATIM_USER_AGENT', 'DismacLogistics/1.0 (logistica@dismac.com.bo)'),

            // Sesgo geográfico e idioma.
            'country_codes' => env('SHIPMENTS_GEOCODER_NOMINATIM_COUNTRY', 'bo'),
            'language' => env('SHIPMENTS_GEOCODER_NOMINATIM_LANGUAGE', 'es'),

            // Timeout por request en segundos.
            'timeout' => (int) env('SHIPMENTS_GEOCODER_NOMINATIM_TIMEOUT', 5),

            // Intervalo mínimo entre requests reales en milisegundos (política OSM: máx ~1 req/s).
            'min_interval_ms' => (int) env('SHIPMENTS_GEOCODER_NOMINATIM_MIN_INTERVAL_MS', 1000),
        ],
    ],

    // Tercerización por DEPARTAMENTO DESTINO (modelo propia vs. tercerizado). Mapa:
    //   departamento_destino (código `network_nodes.department`: 'santa_cruz', 'la_paz', …)
    //     → ['mode' => 'outsourced', 'carrier_id' => <uuid>, 'carrier_hub_node_id' => <uuid>|null]
    //
    // Un departamento marcado como tercerizado NECESITA `carrier_id` (la transportadora); `carrier_hub_node_id`
    // (el almacén de handoff de la transportadora) es opcional: si es null, lo resuelve el directorio de la
    // red. Un departamento que NO está en el mapa va por flota propia ('own_fleet'), que es el DEFAULT. Por
    // eso el mapa nace VACÍO: sin configurar nada, todo el país es flota propia y nada se terceriza por error.
    //
    // Override por env (caso común): `SHIPMENTS_OUTSOURCING` con "depto:carrier_id[:carrier_hub_node_id]" por
    // entrada, separadas por coma. Ej.: "tarija:11111111-...:22222222-...,pando:33333333-...". Para reglas
    // más finas se edita este array directamente; la config fina estilo Magento (/admin/configuration) es un
    // follow-up.
    'outsourcing' => (static function (string $raw): array {
        $map = [];
        foreach (explode(',', $raw) as $entry) {
            $parts = array_map('trim', explode(':', $entry));
            $department = strtolower($parts[0] ?? '');
            $carrierId = $parts[1] ?? '';
            if ($department === '' || $carrierId === '') {
                continue;
            }

            $hub = trim($parts[2] ?? '');
            $map[$department] = [
                'mode' => 'outsourced',
                'carrier_id' => $carrierId,
                'carrier_hub_node_id' => $hub !== '' ? $hub : null,
            ];
        }

        return $map;
    })((string) env('SHIPMENTS_OUTSOURCING', '')),

    // Devoluciones (ADR 020): al cancelar una orden ya cargada o entregada, el reactor
    // OrderCancelledFulfillmentDispatcher dispara una devolución (returns.InitiateReturn), que exige un
    // almacén central de retorno. El envío del comercio no trae nodo destino poblado, así que se usa
    // este valor. Vacío = no se puede resolver el almacén: la devolución se OMITE (no va a dead-letter);
    // configurarlo para habilitar la logística inversa de cancelaciones.
    'returns' => [
        'warehouse_id' => env('SHIPMENTS_RETURNS_WAREHOUSE_ID', ''),
    ],

    // Foto de medidas por línea (Roadmap 02, Fase 2.1): cascada producto → categoría → default global.
    // El default global es por UNIDAD de producto y, si no se fija aparte, reutiliza el mismo env que
    // planning (PLANNING_DEFAULT_WEIGHT_KG / PLANNING_DEFAULT_VOLUME_M3: 10 kg y 0,05 m³), para que el
    // ingreso y el plan usen el mismo supuesto. Medidas faltantes nunca bloquean: caen acá y se marcan.
    'measurements' => [
        'default_unit_weight_kg' => (float) env(
            'SHIPMENTS_DEFAULT_UNIT_WEIGHT_KG',
            env('PLANNING_DEFAULT_WEIGHT_KG', 10.0),
        ),
        'default_unit_volume_m3' => (float) env(
            'SHIPMENTS_DEFAULT_UNIT_VOLUME_M3',
            env('PLANNING_DEFAULT_VOLUME_M3', 0.05),
        ),
        // Tamaño de tramo del backfill de líneas históricas.
        'backfill_chunk' => (int) env('SHIPMENTS_MEASUREMENTS_BACKFILL_CHUNK', 500),
    ],

    // Fuente Magento (SHP-07): lectura de pedidos pendientes para ingresarlos por la API única.
    // Sin base_url configurada, el contexto cae al lector stub (no trae pedidos), para arrancar y
    // desarrollar sin credenciales. Si Magento no entra al piloto, se deja vacío.
    'magento' => [
        // URL base de la tienda Magento (sin la ruta /rest). Vacío = lector stub.
        'base_url' => env('SHIPMENTS_MAGENTO_BASE_URL'),

        // Token de servicio (Bearer) con permiso de lectura de pedidos. Va en .env / gestor de secretos.
        'access_token' => env('SHIPMENTS_MAGENTO_ACCESS_TOKEN'),

        // Estado de los pedidos a traer (los que están listos para despacho).
        'status' => env('SHIPMENTS_MAGENTO_STATUS', 'processing'),

        // Tamaño de página de la consulta a Magento.
        'page_size' => (int) env('SHIPMENTS_MAGENTO_PAGE_SIZE', 100),

        // Timeout por request en segundos. Traer pedidos nunca debe colgar un worker.
        'timeout' => (int) env('SHIPMENTS_MAGENTO_TIMEOUT', 10),

        // RECOJO EN TIENDA (nodo destino del pedido). Atributos de extensión (del pedido o del envío) donde
        // Magento manda el código del punto de retiro, en orden. Por defecto el de Magento MSI In-Store
        // Pickup (`pickup_location_code`). CSV en env.
        'pickup_code_attributes' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('SHIPMENTS_MAGENTO_PICKUP_CODE_ATTRIBUTES', 'pickup_location_code')),
        ), static fn (string $attribute): bool => $attribute !== '')),

        // Mapa código de retiro (o método de envío) de Magento => código de nodo de la red
        // (`network_nodes.code`). Un código sin entrada se usa tal cual; un método de envío solo cuenta si
        // está en el mapa. Formato env: "CODIGO_MAGENTO:CODIGO_NODO,storepickup_SCZ01:T-SCZ-01". Vacío = sin
        // traducción (Magento usa los mismos códigos que la red).
        'pickup_location_map' => (static function (string $raw): array {
            $map = [];
            foreach (explode(',', $raw) as $pair) {
                $parts = explode(':', $pair, 2);
                if (count($parts) === 2 && trim($parts[0]) !== '' && trim($parts[1]) !== '') {
                    $map[trim($parts[0])] = trim($parts[1]);
                }
            }

            return $map;
        })((string) env('SHIPMENTS_MAGENTO_PICKUP_LOCATION_MAP', '')),
    ],

    // Caché CORTA de las lecturas agregadas de tablero (resumen de envíos, conteos por estado y KPIs del
    // día): absorbe el repolling de muchos teléfonos sin pegarle a la base en cada request. Se cachea la
    // forma PRIMITIVA (array), nunca el objeto. TTL en segundos; 0 desactiva la caché. Store vacío = el
    // store por defecto de la app (funciona en cualquier entorno, sin depender del .env local).
    'read_cache' => [
        'ttl' => (int) env('SHIPMENTS_READ_CACHE_TTL', 45),
        'store' => env('SHIPMENTS_READ_CACHE_STORE'),
    ],

    // Caché de los KPIs operativos del día (GET /app/kpis/daily): lectura CALIENTE del tablero de chofer
    // y supervisor. A diferencia de `read_cache` (TTL corto best-effort), esta capa tiene anti-stampede
    // (`Cache::flexible`: fresco + ventana stale) e invalidación POR EVENTO del outbox (sube la
    // "generación" del día cuando un hecho mueve un KPI), para que el refresco sea inmediato y no por
    // vencimiento. Se cachea la forma PRIMITIVA (array), nunca el objeto. Degradable: si Valkey cae, se
    // lee en vivo. `enabled=false` apaga la capa (lectura siempre en vivo). Store vacío = store por
    // defecto de la app (funciona en cualquier entorno, sin depender del .env local).
    'kpis_cache' => [
        'enabled' => (bool) env('SHIPMENTS_KPIS_CACHE_ENABLED', true),
        'store' => env('SHIPMENTS_KPIS_CACHE_STORE'),
        // Segundos de ventana fresca (sirve sin recalcular) y de ventana stale (sirve el valor viejo
        // mientras UN request lo recalcula en segundo plano). stale debe ser > fresh.
        'ttl_fresh' => (int) env('SHIPMENTS_KPIS_CACHE_TTL_FRESH', 15),
        'ttl_stale' => (int) env('SHIPMENTS_KPIS_CACHE_TTL_STALE', 90),
    ],

    // Alcance por rol (ciudad / tienda / asignación) de los envíos en la puerta app.
    'scope' => [
        // INTERRUPTORES DE MODO ESTRICTO. Los dos nacen apagados (abierto por defecto) para no dejar a nadie
        // sin pedidos el día del despliegue; se encienden cuando los datos del personal ya están completos.
        // Admin y supervisor nunca se ven afectados.
        //
        // Cuentas de chofer o transportista SIN vínculo (users.driver_id / users.carrier_id vacío): por
        // defecto NO quedan acotadas. En true quedan sin ningún envío hasta que se las vincule
        // (escrituras: 403 `out_of_scope_assignment`).
        'strict_unlinked' => (bool) env('SHIPMENTS_SCOPE_STRICT_UNLINKED', false),

        // Rol acotado por ciudad (preparador) SIN ciudad asignada (users.city vacío): por defecto NO queda
        // acotado. En true no lista ningún envío y sus escrituras responden 403 `out_of_scope_city` con el
        // motivo «no tienes una ciudad asignada», hasta que el supervisor se la asigne.
        'strict_without_city' => (bool) env('SHIPMENTS_SCOPE_STRICT_NO_CITY', false),

        // Origen del envío cuando la fuente no lo informa: misma regla y mismos valores que las etiquetas
        // (config `logistics-labels.origin`), replicados acá para no depender de ese contexto.
        'origin' => [
            // Tipos de nodo desde los que se prepara un pedido.
            'node_types' => ['distribution_center', 'central_warehouse'],
            // Centro de distribución por defecto cuando nada más resuelve.
            'default_node_code' => env('LABELS_DEFAULT_ORIGIN_NODE_CODE', 'CD-SCZ-01'),
            // Prefijo de la referencia del pedido → departamento. El prefijo más largo gana.
            'reference_prefixes' => [
                'SCZ' => 'santa_cruz',
                'LPZ' => 'la_paz',
                'LP' => 'la_paz',
                'CBBA' => 'cochabamba',
                'CBB' => 'cochabamba',
            ],
        ],
    ],
];
