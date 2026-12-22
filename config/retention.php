<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Retención / purga programada de tablas calientes (A3)
|--------------------------------------------------------------------------
|
| Interruptor MAESTRO, ADITIVO y APAGADO por defecto. Encenderlo (RETENTION_ENABLED=true)
| programa los `*:prune --force` (borrados REALES) en horario valle para que las tablas
| calientes (outbox, pings de telemetría, escaneos, bitácora de accesos) no crezcan sin
| límite y degraden inserts/índices a escala.
|
| Las VENTANAS de retención por dominio NO viven acá: siguen viniendo de la config de cada
| contexto y su env (logistics-outbox.prune.*, logistics-telemetry.prune.*,
| logistics-execution.prune.*, logistics-access.prune.*; ver .env.example). Acá solo está el
| interruptor que decide si esos borrados corren de forma programada.
|
| SEGURIDAD: naciendo apagado, el sistema se comporta igual que hoy. Antes de encenderlo:
| correr cada comando SIN --force (dry-run) para auditar qué borraría, y asegurar que el
| backup diario verificado (backup:run) esté corriendo. El dueño elige cuándo encender.
|
*/

return [
    'enabled' => (bool) env('RETENTION_ENABLED', false),
];
