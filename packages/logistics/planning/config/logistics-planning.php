<?php

declare(strict_types=1);

// Configuración del contexto Planificación. Valores por env; sin env, defaults seguros para desarrollo.
return [
    // Host del ruteador OSRM (Open Source Routing Machine, el motor de rutas de OpenStreetMap) que usa
    // el optimizador de rutas para el orden óptimo de paradas y las ETA, y el mapa de Ejecución para la
    // geometría de la ruta por calles. Por defecto, el servidor público de demo (solo para desarrollo;
    // en producción debe apuntar a una instancia propia). Sin barra final.
    //
    // Resuelve a un host usable cuando `OSRM_HOST` está AUSENTE o puesto en `null` (el caso que degradaba
    // staging a líneas rectas): un entorno sin la variable NO debe depender del `.env` para rutear por calles.
    // Se respeta el string VACÍO explícito ("") como "OSRM apagado" (los tests lo fuerzan así en phpunit.xml
    // para no pegarle a la red); `env()` devuelve null si la variable falta o es `null`, y "" si es `=`.
    'osrm_host' => (static function (): string {
        $host = env('OSRM_HOST');

        return is_string($host) ? rtrim(trim($host), '/') : 'https://router.project-osrm.org';
    })(),

    // Tope de espera (segundos) de cada llamada a OSRM desde el backend. Pasado el tope, el optimizador
    // degrada al orden de entrada en vez de bloquear la generación del plan.
    'osrm_timeout' => (int) env('OSRM_TIMEOUT', 5),

    // Motor de ruteo ENCHUFABLE del auto-planificador. Detrás del contrato RoutingBackend se elige el
    // backend por configuración; cambiarlo no toca el dominio ni el runner.
    'routing' => [
        // Backend por defecto:
        //  - 'builtin': Clarke-Wright (savings) para asignar paradas a camiones + 2-opt/Or-opt para el
        //    orden, cada tramo sobre la matriz real por carretera. Es el recomendado y el DEFAULT.
        //  - 'osrm_trip': comportamiento anterior (empaque greedy + orden por OSRM /trip por camión).
        //  - 'vroom': delega el VRP a un servidor VROOM; si VROOM_URL no está configurado, cae a 'builtin'.
        'backend' => env('PLANNING_ROUTING_BACKEND', 'builtin'),

        // URL del servidor VROOM (opcional). Solo se usa con backend 'vroom'; sin ella, 'vroom' cae a
        // 'builtin'. Debe apuntar al endpoint que acepta el problema por POST (p. ej. http://vroom:3000).
        'vroom_url' => env('VROOM_URL'),

        // Restricciones avanzadas que se mandan al servidor VROOM. SOLO aplican cuando el backend ya es
        // 'vroom' (que de por sí es opt-in y requiere VROOM_URL); con el backend por defecto ('builtin')
        // NO cambian nada. Ambas vienen prendidas para que, al activar VROOM, se use todo lo que sabe el
        // solver; se pueden apagar por env sin tocar el motor interno.
        'vroom' => [
            // Enviar la VENTANA horaria (franja comprometida) de cada parada como `time_windows` del job,
            // para que VROOM no agende una entrega antes ni después de su franja. Una parada sin ventana
            // no manda la restricción (se rutea solo por cercanía, como siempre).
            'time_windows' => (bool) env('PLANNING_VROOM_TIME_WINDOWS', true),

            // Enviar la CAPACIDAD del camión (`capacity`) y la demanda de cada parada (`delivery`) en
            // kg/litros, para que VROOM respete la carga máxima. Apagarlo omite ambas (y VROOM reparte sin
            // mirar capacidad). Un camión o parada sin dato de carga no rompe: se omite esa restricción.
            'capacity' => (bool) env('PLANNING_VROOM_CAPACITY', true),
        ],

        // Parámetros de la MATRIZ real (OSRM /table):
        'matrix' => [
            // Tope de coordenadas por llamada a /table. Conjuntos mayores se resuelven por bloques
            // (submatrices) y se ensamblan, para escalar a cientos de paradas. El demo público tolera ~100.
            'max_table_coordinates' => (int) env('OSRM_TABLE_MAX_COORDINATES', 100),

            // TTL (segundos) de la caché de matrices en Valkey. Un mismo conjunto de coordenadas no cambia;
            // reusos del día (reintentos, replanificación) no vuelven a pegarle al ruteador. 0 desactiva.
            'cache_ttl' => (int) env('PLANNING_MATRIX_CACHE_TTL', 86400),
        ],

        // Velocidad media (km/h) para estimar tiempos cuando se degrada a haversine (OSRM caído).
        'fallback_speed_kmh' => (float) env('PLANNING_FALLBACK_SPEED_KMH', 30.0),

        // Métricas de calidad de ruta (R-06): costo asumido por kilómetro recorrido, para comparar el
        // costo/distancia de cada backend sobre un plan. En centavos de la moneda base (BOB por defecto).
        'quality' => [
            'cost_per_km_cents' => (int) env('PLANNING_COST_PER_KM_CENTS', 350),
            'currency' => env('PLANNING_COST_CURRENCY', 'BOB'),
        ],
    ],

    // Auto-planificador diario (comando GenerateDailyPlan). Parámetros CONFIGURABLES por defecto; el
    // comando/API puede sobreescribir cualquiera por corrida. Es el stub de settings: cuando
    // logistics/settings sirva estas reglas versionadas, se cambia solo el binding del provider.
    'auto_planner' => [
        // Hora de salida del depósito (HH:MM). Con ella se calculan las ETA desde el día del plan.
        'default_depart_time' => env('PLANNING_DEPART_TIME', '07:30'),

        // Holgura de capacidad (0..1): fracción del kg/m3 nominal que se reserva (0.1 = usar el 90 %).
        'capacity_slack' => (float) env('PLANNING_CAPACITY_SLACK', 0.1),

        // Respetar las reglas de turnos de la tripulación (contexto Flota): la salida no se planifica antes
        // del inicio permitido y se quitan de la ruta las paradas cuya ETA excede la ventana o la jornada
        // máxima (quedan sin asignar). false = comportamiento anterior (sin acotar).
        'respect_crew_shifts' => (bool) env('PLANNING_RESPECT_CREW_SHIFTS', true),

        // Peso y volumen asumidos POR PRODUCTO cuando la línea del envío no trae medidas reales
        // (unit_weight_kg / unit_volume_m3); el envío queda marcado como carga estimada.
        'default_weight_kg_per_package' => (float) env('PLANNING_DEFAULT_WEIGHT_KG', 10.0),
        'default_volume_m3_per_package' => (float) env('PLANNING_DEFAULT_VOLUME_M3', 0.05),

        // Nodo CD de origen de las rutas (opcional). Informativo para el plan.
        'origin_node_id' => env('PLANNING_ORIGIN_NODE_ID'),

        // Corrida NOCTURNA programada (comando logistics:planning:auto-plan, ver routes/console.php): planifica
        // el día siguiente (America/La_Paz) a la hora indicada. Idempotente: si ya hay una corrida activa o
        // completada para ese día y modo, no se re-dispara; los planes PUBLICADOS nunca se pisan.
        'nightly' => [
            // Interruptor del disparo programado (la ejecución manual del comando no depende de él).
            'enabled' => (bool) env('PLANNING_AUTO_PLAN_ENABLED', true),

            // Hora local (HH:MM) del disparo diario.
            'at' => env('PLANNING_AUTO_PLAN_AT', '21:00'),

            // Modo de la corrida nocturna: 'optimization' (capacidad + cercanía) o 'slots' (franja del cliente).
            'strategy' => env('PLANNING_AUTO_PLAN_STRATEGY', 'optimization'),
        ],
    ],

    // ASISTENTE DE ARMADO DE VIAJES (app interna): candidatos por cercanía (GET /app/plans/candidates) y
    // orden sugerido (POST /app/plans/suggest-sequence). Todos los valores tienen un default funcional: el
    // asistente anda en un entorno nuevo sin ninguna variable de entorno ni servicio externo.
    'trip_builder' => [
        // Zona horaria del negocio: en ella se interpretan la hora de salida por defecto y la hora que
        // eligió el cliente ('HH:MM' del envío).
        'timezone' => env('PLANNING_TRIP_TIMEZONE', 'America/La_Paz'),

        // Respaldo local del orden sugerido (cuando no hay ruteador): velocidad promedio del camión en
        // ciudad y cuánto más largo es el camino real que la línea recta.
        'average_speed_kmh' => (float) env('PLANNING_TRIP_AVG_SPEED_KMH', 25.0),
        'detour_factor' => (float) env('PLANNING_TRIP_DETOUR_FACTOR', 1.3),

        // Minutos que tarda una entrega antes de seguir viaje (suma a la ETA de las paradas siguientes).
        'service_minutes' => (int) env('PLANNING_TRIP_SERVICE_MINUTES', 10),

        // Radio (metros) dentro del cual un pedido que cabe se RECOMIENDA sumar: distancia a cualquier
        // parada ya elegida o, si todavía no hay ninguna, a la base del camión.
        'suggest_radius_meters' => (float) env('PLANNING_TRIP_SUGGEST_RADIUS_M', 1500),

        // Por debajo de esta distancia (metros) el motivo de la recomendación es "misma cuadra".
        'same_block_meters' => (float) env('PLANNING_TRIP_SAME_BLOCK_M', 120),

        // Usar la matriz real por carretera (OSRM /table) para el orden sugerido. Si el ruteador no responde
        // dentro del tope, se usa el respaldo local; false = siempre el respaldo local (sin HTTP).
        'road_matrix' => (bool) env('PLANNING_TRIP_ROAD_MATRIX', true),

        // Tope de espera (segundos) de la consulta al ruteador desde el asistente: corto, porque corre
        // dentro del request del planificador.
        'osrm_timeout' => (int) env('PLANNING_TRIP_OSRM_TIMEOUT', 2),

        // Topes: pedidos por viaje en el orden sugerido y candidatos devueltos cuando no se pagina.
        'max_stops' => (int) env('PLANNING_TRIP_MAX_STOPS', 150),
        'max_candidates' => (int) env('PLANNING_TRIP_MAX_CANDIDATES', 200),
    ],

    // AUTO-PUBLICACIÓN de los planes propuestos (Fase 3.2, comando logistics:planning:auto-publish, ver
    // routes/console.php). Corre después del auto-plan nocturno y publica los planes que pasan la
    // PublishGate; los retenidos quedan propuestos y se alerta al planificador (ADR 012: el auto-planner
    // asiste, no decide).
    'auto_publish' => [
        // Interruptor MAESTRO: OFF por defecto. Mientras esté en false, el comando no publica nada y el
        // scheduler no lo agenda (se opera con publicación manual hasta habilitarlo).
        'enabled' => (bool) env('PLANNING_AUTO_PUBLISH_ENABLED', false),

        // Hora local (HH:MM) del disparo diario, después del auto-plan de las 21:00.
        'at' => env('PLANNING_AUTO_PUBLISH_AT', '21:45'),

        // Umbrales de la PublishGate (ratios de ocupación 0..1 = 0..100 %):
        //  - max_occupancy: por encima el camión está sobrecargado → se RETIENE (1.0 = 100 %). 0 desactiva.
        //  - min_occupancy: por debajo el camión va demasiado vacío → se RETIENE. 0 (por defecto) desactiva.
        //  - require_vehicle_available: exige que el vehículo siga disponible/apto para la fecha.
        'max_occupancy' => (float) env('PLANNING_PUBLISH_MAX_OCCUPANCY', 1.0),
        'min_occupancy' => (float) env('PLANNING_PUBLISH_MIN_OCCUPANCY', 0.0),
        'require_vehicle_available' => (bool) env('PLANNING_PUBLISH_REQUIRE_AVAILABLE', true),

        // CONFIANZA del auto-publish (B1): la PublishGate calcula un score 0..1 de la calidad del plan
        // (ocupación sana, vehículo apto, paradas asignadas) y solo auto-publica si alcanza este mínimo.
        //  - min_confidence: umbral 0..1. DEFAULT > 1.0 (inalcanzable) → la confianza NUNCA habilita el
        //    auto-publish hasta que el dueño lo baje a propósito (p. ej. 0.8). Conservador por defecto.
        //  - ideal_occupancy: ocupación donde la confianza por carga vale 1.0; decae en rampa hacia los
        //    bordes de la banda [min_occupancy, max_occupancy] (camión muy vacío o al borde de sobrecarga).
        //  - unknown_occupancy_confidence: confianza de la dimensión ocupación cuando no se conoce la
        //    capacidad del camión (no se puede medir el llenado); valor neutro, 0..1.
        'min_confidence' => (float) env('PLANNING_AUTO_PUBLISH_MIN_CONFIDENCE', 1.01),
        'ideal_occupancy' => (float) env('PLANNING_PUBLISH_IDEAL_OCCUPANCY', 0.85),
        'unknown_occupancy_confidence' => (float) env('PLANNING_PUBLISH_UNKNOWN_OCCUPANCY_CONFIDENCE', 0.5),
    ],
];
