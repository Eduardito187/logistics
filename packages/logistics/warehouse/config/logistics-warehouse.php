<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Configuración del contexto Warehouse (WMS)
|--------------------------------------------------------------------------
|
| Se mergea bajo la clave `logistics-warehouse` desde el WarehouseServiceProvider. Solo declara las claves que
| necesitan mapear una variable de entorno; el resto de los lookups (`layout_cache`, `realtime`, `scene`) caen a
| sus valores por defecto en el propio código, así que funcionan en un Docker nuevo sin tocar el .env (regla
| «works on fresh docker»).
|
*/

return [

    /*
    |--------------------------------------------------------------------------
    | Auto-slotting (B2): cierre del lazo + auto-apply bajo umbral
    |--------------------------------------------------------------------------
    |
    | El lazo manual (proponer → aprobar en lote → ejecutar como put-away → medir) está SIEMPRE activo y
    | requiere aprobación humana (mueve stock real). El `auto-apply` es el ÚNICO camino que aplica reslots sin
    | un humano y por eso es OPT-IN y por defecto APAGADO: con `enabled=false` no mueve nada solo.
    |
    */
    'auto_slotting' => [
        'autoapply' => [
            // Interruptor maestro del auto-apply. Por defecto APAGADO: siempre requiere aprobación humana.
            'enabled' => (bool) env('WAREHOUSE_AUTO_SLOTTING_AUTOAPPLY', false),

            // Umbral de confianza [0..1]: fracción mínima del trayecto a la salida que un movimiento debe
            // eliminar para auto-aplicarse. 0.75 = solo movimientos que acercan el SKU al menos un 75%.
            'min_confidence' => (float) env('WAREHOUSE_AUTO_SLOTTING_MIN_CONFIDENCE', 0.75),

            // Piso absoluto de ganancia (metros al frente de picking) para auto-aplicar: evita reslots marginales.
            'min_gain_m' => (float) env('WAREHOUSE_AUTO_SLOTTING_MIN_GAIN_M', 5.0),

            // Tope de movimientos auto-aplicados por nodo y corrida (acota el impacto de una corrida automática).
            'max_moves' => (int) env('WAREHOUSE_AUTO_SLOTTING_MAX_MOVES', 10),
        ],
    ],

];
