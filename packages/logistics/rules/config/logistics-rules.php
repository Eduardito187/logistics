<?php

declare(strict_types=1);

// Configuración del motor de reglas de negocio (B7). Afinable por entorno vía .env.
return [
    // INTERRUPTOR MAESTRO DE EJECUCIÓN. Por defecto FALSE: el motor SOLO evalúa y audita en
    // modo simulación (dry-run), NUNCA despacha acciones. Con el flag en true el motor PODRÍA
    // ejecutar (además la regla debe estar `active`), pero en esta ola NO existe camino de
    // ejecución real: el flag solo alimenta el campo `would_execute` del registro de auditoría,
    // para que el humano vea qué pasaría antes de habilitar la ejecución en una ola futura.
    'execute' => (bool) env('RULES_ENGINE_EXECUTE', false),

    // Tope de filas que devuelven las consultas del registro de auditoría de evaluaciones.
    'evaluations_list_limit' => (int) env('RULES_EVALUATIONS_LIST_LIMIT', 100),
];
