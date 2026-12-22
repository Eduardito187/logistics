<?php

declare(strict_types=1);

/*
| Configuración del contexto Telemetría. Umbrales de negocio (movimiento, inactividad, horario laboral,
| exceso de velocidad), límites de ingesta y host de OSRM para el map-matching de calles.
|
| Los valores por defecto son conservadores para el piloto; se afinan por .env sin tocar código.
*/

return [
    // Ingesta de pings en lote (el app agrupa lecturas para ahorrar batería/datos).
    'ingest' => [
        'max_batch' => (int) env('TELEMETRY_INGEST_MAX_BATCH', 500),

        // Camino de ingesta (ver docs/perf/extraccion-telemetry.md):
        //  - `sync`     (default): el request persiste el lote en su propia transacción, como siempre.
        //  - `buffered`: el request solo valida y encola el lote en un buffer de Valkey (responde 202 sin
        //    tocar PostgreSQL) y el worker de la cola `telemetry` lo persiste después, agrupado por vehículo.
        // El servicio de telemetría (`telemetry-api`) corre en `buffered`: lo fija su compose. El default
        // de la config es `sync` porque es el del monolito, que solo recibe pings como camino de respaldo
        // cuando ese servicio no responde y no debe depender de ningún proceso extra.
        'mode' => strtolower((string) env('TELEMETRY_INGEST_MODE', 'sync')),

        // Cola del job que drena el buffer (la consume el worker dedicado del supervisor).
        'queue' => (string) env('TELEMETRY_INGEST_QUEUE', 'telemetry'),

        // Puente de la posición POR ENVÍO (`POST /app/tracking/shipments/{id}/position`) hacia esta ingesta:
        // resuelve el vehículo que custodia el envío y mete la lectura por el mismo camino que
        // `/app/telemetry/pings`, para que el desvío de ruta y el reruteo funcionen aunque la app mande el GPS
        // por envío. Encendido por defecto (no requiere `.env`); es un interruptor de apagado de emergencia.
        'bridge_shipment_position' => (bool) env('TELEMETRY_BRIDGE_SHIPMENT_POSITION', true),

        'buffer' => [
            // Conexión Redis/Valkey del buffer (config/database.php → redis.<nombre>). La `default` es la
            // de colas y locks: durable (AOF) y sin evicción, a diferencia de la de caché.
            'connection' => (string) env('TELEMETRY_INGEST_BUFFER_CONNECTION', 'default'),

            // Prefijo de las claves del buffer en Valkey. Los tests usan uno propio para no mezclarse con
            // el buffer real cuando comparten instancia.
            'key_prefix' => (string) env('TELEMETRY_INGEST_BUFFER_KEY_PREFIX', 'telemetry:ingest'),

            // Fragmentos del buffer (por hash del vehículo). Cada fragmento lo drena UN proceso a la vez,
            // así un vehículo nunca se procesa en paralelo; más fragmentos = más paralelismo de drenado.
            'shards' => max(1, (int) env('TELEMETRY_INGEST_BUFFER_SHARDS', 4)),

            // Backpressure: tope TOTAL de lotes en espera (se reparte entre los fragmentos). Al alcanzarlo
            // el POST responde 429 + Retry-After en vez de seguir acumulando memoria en Valkey.
            'max_batches' => max(1, (int) env('TELEMETRY_INGEST_BUFFER_MAX_BATCHES', 20000)),
            'retry_after_seconds' => max(1, (int) env('TELEMETRY_INGEST_RETRY_AFTER_SECONDS', 15)),

            // Si el buffer no responde (Valkey caído), el request cae al camino `sync` en vez de fallar.
            'fallback_to_sync' => (bool) env('TELEMETRY_INGEST_FALLBACK_TO_SYNC', true),

            // Intervalo de flush (segundos): espera entre el primer lote encolado y el drenado, para
            // juntar lecturas. Es el atraso máximo normal de la persistencia respecto del POST.
            'flush_interval_seconds' => max(0, (int) env('TELEMETRY_INGEST_FLUSH_INTERVAL_SECONDS', 2)),

            // Tamaño de lote del drenado: lotes del buffer que se toman por pasada de un fragmento.
            'flush_batches' => max(1, (int) env('TELEMETRY_INGEST_FLUSH_BATCHES', 200)),

            // Presupuesto de tiempo de un drenado (segundos) y vida del candado del fragmento. El candado
            // debe durar más que una pasada; el presupuesto debe ser menor que el --timeout del worker.
            'drain_seconds' => max(1, (int) env('TELEMETRY_INGEST_DRAIN_SECONDS', 20)),
            'lock_seconds' => max(5, (int) env('TELEMETRY_INGEST_LOCK_SECONDS', 60)),

            // Reintentos de un lote que falla al persistirse antes de apartarlo a la lista de descartes, y
            // espera antes de reintentar cuando falla la pasada entera (base caída).
            'max_attempts' => max(1, (int) env('TELEMETRY_INGEST_MAX_ATTEMPTS', 5)),
            'failure_backoff_seconds' => max(1, (int) env('TELEMETRY_INGEST_FAILURE_BACKOFF_SECONDS', 15)),

            // Tope de la lista de descartes (lotes que agotaron sus reintentos; se pueden reencolar).
            'max_dead' => max(1, (int) env('TELEMETRY_INGEST_MAX_DEAD', 10000)),
        ],
    ],

    // Umbral de movimiento: por debajo se considera detenido (ruido GPS en reposo).
    'movement' => [
        'moving_threshold_kph' => (float) env('TELEMETRY_MOVING_THRESHOLD_KPH', 3.0),
    ],

    // Trip: hueco temporal (minutos sin pings) que cierra un trip y abre otro.
    'trip' => [
        'gap_minutes' => (int) env('TELEMETRY_TRIP_GAP_MINUTES', 10),
    ],

    // Inactividad: motor encendido/detenido más de N minutos fuera de una parada → alerta (descanso/mal uso).
    'idle' => [
        'alert_minutes' => (int) env('TELEMETRY_IDLE_ALERT_MINUTES', 15),
    ],

    // Exceso de velocidad (km/h) que dispara alerta. La alerta se levanta recién cuando el exceso se
    // SOSTIENE `sustained_seconds` (un pico suelto de GPS no alerta). 0 = alerta instantánea (histórico).
    'speeding' => [
        'limit_kph' => (float) env('TELEMETRY_SPEEDING_LIMIT_KPH', 90.0),
        'sustained_seconds' => (int) env('TELEMETRY_SPEEDING_SUSTAINED_SECONDS', 20),
    ],

    // Desvío de ruta: el vehículo se aleja de la geometría de su ruta planificada (plan publicado del día)
    // más de `max_distance_m` durante al menos `min_seconds` → alerta route_deviation. Sin geometría
    // planificada (plan sin trazar, o vehículo sin plan) no se evalúa.
    'deviation' => [
        'enabled' => (bool) env('TELEMETRY_DEVIATION_ENABLED', true),
        'max_distance_m' => (float) env('TELEMETRY_DEVIATION_MAX_DISTANCE_M', 300.0),
        'min_seconds' => (int) env('TELEMETRY_DEVIATION_MIN_SECONDS', 120),
    ],

    // Migas de pan por envío: traza del vehículo mientras el envío estuvo a bordo, reducida.
    'breadcrumbs' => [
        // Distancia mínima entre dos puntos consecutivos de la traza reducida (metros).
        'min_spacing_m' => (float) env('TELEMETRY_BREADCRUMBS_MIN_SPACING_M', 25.0),
        // Tope de puntos devueltos (se reduce por paso uniforme si se excede).
        'max_points' => (int) env('TELEMETRY_BREADCRUMBS_MAX_POINTS', 500),
        // Ventana máxima hacia atrás desde el fin (horas): acota un envío que quedó "a bordo" sin cerrar.
        'max_window_hours' => (int) env('TELEMETRY_BREADCRUMBS_MAX_WINDOW_HOURS', 72),
    ],

    // ETA dinámica por parada restante, recalculada desde la última posición. NO hay fuente de tráfico en
    // vivo: con OSRM configurado se usan las duraciones viales de OSRM (sin tráfico); sin OSRM, distancia en
    // línea recta × factor de desvío / velocidad media. El cálculo con OSRM corre SOLO en el comando
    // programado (nunca dentro de un request); la lectura usa lo guardado o el respaldo en línea recta.
    'eta' => [
        // Host OSRM para las duraciones viales Y la geometría del reruteo (posición → próxima parada). Mismo
        // DEFAULT que Planificación (`OSRM_HOST`, y sin él el OSRM público): así el ruteo por CALLES funciona
        // de fábrica, sin tocar `.env`, en plan + ETA + reruteo (la línea del mapa no es recta). Un solo
        // ajuste `OSRM_HOST` cambia el host en todo; `TELEMETRY_ETA_OSRM_HOST` lo fija distinto solo acá; un
        // host vacío apaga OSRM y cae al respaldo recto. En PRODUCCIÓN apuntar a un OSRM propio (ADR 009), no
        // al público (manda coordenadas de clientes a un tercero y tiene límites de uso). En los tests se
        // fuerza vacío (phpunit.xml) para no pegarle a la red.
        'osrm_host' => (static function (): string {
            // `TELEMETRY_ETA_OSRM_HOST` manda si está definido (incluso "" = apagar OSRM solo acá). Si no, cae
            // a `OSRM_HOST`: ausente o `null` → OSRM público por default (el reruteo por calles anda sin `.env`,
            // el caso que degradaba staging a recta); "" explícito → apagado (los tests lo fuerzan en phpunit).
            $eta = env('TELEMETRY_ETA_OSRM_HOST');
            if (is_string($eta)) {
                return rtrim(trim($eta), '/');
            }

            $host = env('OSRM_HOST');

            return is_string($host) ? rtrim(trim($host), '/') : 'https://router.project-osrm.org';
        })(),
        'osrm_timeout' => (int) env('TELEMETRY_ETA_OSRM_TIMEOUT', 5),
        // Velocidad media urbana para el respaldo en línea recta (km/h).
        'average_speed_kph' => (float) env('TELEMETRY_ETA_AVERAGE_SPEED_KPH', 25.0),
        // Factor de desvío de la línea recta a la distancia vial real (1.3 ≈ trazado urbano típico).
        'detour_factor' => (float) env('TELEMETRY_ETA_DETOUR_FACTOR', 1.3),
        // Tiempo de servicio estimado por parada (minutos) que se suma antes de salir a la siguiente.
        'service_minutes' => (int) env('TELEMETRY_ETA_SERVICE_MINUTES', 5),
        // Una posición más vieja que esto no recalcula ETA (el vehículo dejó de reportar).
        'max_position_age_minutes' => (int) env('TELEMETRY_ETA_MAX_POSITION_AGE_MINUTES', 30),
        // TTL (segundos) de la geometría del reruteo cacheada (posición actual → próxima parada, calculada con
        // OSRM por el scheduler). Corto, pero mayor que el minuto del scheduler para quedar caliente entre pasadas.
        'reroute_geometry_ttl_seconds' => (int) env('TELEMETRY_ETA_REROUTE_GEOMETRY_TTL_SECONDS', 90),

        // ETA con TRÁFICO (Track C / C3, 100% in-house sobre OSRM/OSM): cuando está encendido, el estimador
        // vial ajusta la duración de OSRM con el histórico propio de velocidades por calle y hora
        // (telemetry_street_stats.speed_by_hour). Apagado por defecto → comportamiento idéntico al actual
        // (duraciones de OSRM sin tráfico). Solo afecta al comando programado `telemetry:refresh-etas`.
        'traffic_aware' => (bool) env('TELEMETRY_ETA_TRAFFIC_AWARE', false),
        // Tope del factor de tráfico (dilatación máxima de la duración); se clampea además a un mínimo de 0.5
        // para no disparar ETAs absurdas por un histórico ruidoso.
        'traffic_factor_max' => (float) env('TELEMETRY_ETA_TRAFFIC_FACTOR_MAX', 3.0),
        // Sub-opción del tráfico (C3-evo): afina el factor al DÍA-DE-SEMANA además de la hora
        // (telemetry_street_stats.speed_by_dow_hour). Solo tiene efecto si `traffic_aware` también está on.
        // Apagado por defecto → el estimador usa el factor solo-hora actual (C3). Cuando está on, por cada
        // tramo intenta el factor por (día, hora); si esa celda no tiene muestras suficientes
        // (`streets.min_samples`, naturalmente más exigente al repartir las muestras en 7 días) cae al factor
        // solo-hora, y si tampoco, al neutro 1.0. Mismo clampeo que el tráfico por hora.
        'dow_aware' => (bool) env('TELEMETRY_ETA_DOW_AWARE', false),
    ],

    // Horario laboral: movimiento fuera de esta franja → alerta de uso fuera de horario (posible mal uso).
    'working_hours' => [
        'start' => env('TELEMETRY_WORK_START', '06:00'),
        'end' => env('TELEMETRY_WORK_END', '20:00'),
        'timezone' => env('TELEMETRY_WORK_TZ', env('APP_TIMEZONE', 'America/La_Paz')),
    ],

    // Fan-out en vivo (ADR 016): estado caliente en Valkey + throttle de difusión por WebSockets.
    'live' => [
        // Store de cache respaldado por Valkey (habla protocolo redis). Degrada con gracia si no está.
        'cache_store' => env('TELEMETRY_LIVE_CACHE_STORE', 'redis'),
        // TTL de la última posición caliente por vehículo (segundos): un espectador recién conectado la lee.
        'ttl_seconds' => (int) env('TELEMETRY_LIVE_TTL_SECONDS', 300),
        // Coalescing: como mucho una difusión por vehículo cada N segundos (corta el tráfico de fan-out).
        'throttle_seconds' => (int) env('TELEMETRY_LIVE_THROTTLE_SECONDS', 3),
        // Evento `fleet.position` (app Flutter, objeto completo de fleet/live): como mucho uno por vehículo
        // cada N segundos. Va aparte del throttle de arriba (el del admin) para poder afinarlos por separado.
        'fleet_throttle_seconds' => (int) env('TELEMETRY_LIVE_FLEET_THROTTLE_SECONDS', 5),
        // TTL (segundos) de los datos de referencia del camión que viajan en `fleet.position` (placa, sede,
        // chofer del día y su nombre): se leen de la base como mucho una vez por vehículo en esa ventana.
        'reference_ttl_seconds' => (int) env('TELEMETRY_LIVE_REFERENCE_TTL_SECONDS', 60),
        // Cola del trabajo de difusión de `fleet.position`. Vacío = la cola de avisos (la misma de
        // `inbox.updated`), que siempre tiene worker.
        'broadcast_queue' => env('TELEMETRY_LIVE_BROADCAST_QUEUE'),
        // Emisión final tras el throttle: la última lectura que la ventana descartó queda pendiente y un
        // único trabajo por vehículo (en la cola de arriba, con espera = la ventana) la difunde si no salió
        // otra más nueva. Evita que la app se quede con una posición vieja cuando el camión se detiene.
        // Necesita una cola real: con QUEUE_CONNECTION=sync no hay espera y no emite.
        'trailing_emit' => (bool) env('TELEMETRY_LIVE_TRAILING_EMIT', true),
        // Estados de `fleet_vehicles.status` que significan "dado de baja": esos camiones no salen en
        // `fleet/live`, no difunden `fleet.position` y disparan `fleet.removed` al pasar a ese estado.
        'retired_statuses' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('TELEMETRY_LIVE_RETIRED_STATUSES', 'inactive')),
        ))),
    ],

    // Analítica de calles (map-matching OSRM). Reutiliza el host OSRM de planning por defecto.
    'streets' => [
        'osrm_host' => (static function (): string {
            $host = env('OSRM_HOST');

            return is_string($host) ? rtrim(trim($host), '/') : 'https://router.project-osrm.org';
        })(),
        'osrm_timeout' => (int) env('TELEMETRY_OSRM_TIMEOUT', 10),
        'min_samples' => (int) env('TELEMETRY_STREET_MIN_SAMPLES', 3),
    ],

    // Poda de retención de los pings GPS crudos (comando logistics:telemetry:prune-pings). El RAW viejo
    // es desechable: trips, posición en vivo y analítica de calles persisten aparte. Retención corta.
    'prune' => [
        // Días de retención del RAW de pings (se miden desde recorded_at).
        'pings_retention_days' => (int) env('TELEMETRY_PINGS_RETENTION_DAYS', 60),

        // Filas por lote de borrado (acota el bloqueo).
        'chunk' => (int) env('DB_PRUNE_CHUNK', 5000),

        // Pausa entre lotes en milisegundos (alivia la carga del motor en producción).
        'pause_ms' => (int) env('DB_PRUNE_PAUSE_MS', 100),
    ],
];
