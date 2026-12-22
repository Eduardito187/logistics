<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Nodo de origen por defecto de la auto-reposición
    |--------------------------------------------------------------------------
    |
    | CD por defecto desde donde salen las reposiciones automáticas (B3) cuando una regla de punto de reorden
    | no define su propio `origin_node_id`. Null = sin CD por defecto: las reglas sin origen se omiten en la
    | corrida con un aviso (funciona en docker nuevo sin configurar nada; se habilita poniendo el id del CD).
    |
    */

    'default_origin_node_id' => env('REPLENISHMENT_DEFAULT_ORIGIN_NODE_ID'),

    /*
    |--------------------------------------------------------------------------
    | Corrida nocturna de auto-reposición
    |--------------------------------------------------------------------------
    |
    | APAGADA por defecto: la corrida real (`--force`) crea órdenes de suministro en BORRADOR (un humano las
    | aprueba) para los SKU a/por debajo de su punto de reorden. Se enciende con REPLENISHMENT_AUTO_REORDER=true.
    | Aunque esté encendida, sin `default_origin_node_id` ni origen por regla no crea nada (funciona en docker
    | nuevo sin configurar). La hora sigue America/La_Paz.
    |
    */

    'auto_reorder' => [
        'enabled' => (bool) env('REPLENISHMENT_AUTO_REORDER', false),
        'at' => env('REPLENISHMENT_AUTO_REORDER_AT', '06:00'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Punto de reorden por PRONÓSTICO (Track C / C2)
    |--------------------------------------------------------------------------
    |
    | APAGADO por defecto (riesgo cero): sin esto, la auto-reposición usa el punto de reorden ESTÁTICO de cada
    | regla (comportamiento actual). Encendido (REPLENISHMENT_FORECAST=true) y SOLO cuando el pronóstico de
    | demanda del SKU tiene CONFIANZA ALTA, el comando deriva el punto de reorden al vuelo desde la demanda
    | diaria estimada: punto = ceil(demanda · lead_time), objetivo = ceil(demanda · (lead_time + review)).
    | Si el forecast falla o es de baja confianza, cae a la regla estática. Nunca persiste nada.
    |
    |   - lead_time_days: días de reposición (lo que tarda en llegar el abastecimiento).
    |   - review_days:    cadencia de revisión (cada cuánto se corre la reposición).
    |   - window_days:    ventana histórica que mira el pronóstico (hacia atrás desde hoy).
    |   - alpha:          suavizado exponencial (0 < α ≤ 1); mayor = más reactivo al dato reciente.
    |   - seasonal:       estacionalidad semanal (C2-evo). APAGADA por defecto → SES simple. Encendida
    |                     (REPLENISHMENT_FORECAST_SEASONAL=true) superpone un perfil aditivo por día de la
    |                     semana al suavizado; cae a SES sola si falta historia (riesgo cero).
    |   - recompute_at:  hora (valle) de la corrida programable que recalcula y persiste el read model del
    |                     pronóstico (comando `logistics:replenishment:recompute-forecasts`).
    |
    */

    'forecast' => [
        'enabled' => (bool) env('REPLENISHMENT_FORECAST', false),
        'lead_time_days' => (int) env('REPLENISHMENT_FORECAST_LEAD_DAYS', 7),
        'review_days' => (int) env('REPLENISHMENT_FORECAST_REVIEW_DAYS', 7),
        'window_days' => (int) env('REPLENISHMENT_FORECAST_WINDOW_DAYS', 60),
        'alpha' => (float) env('REPLENISHMENT_FORECAST_ALPHA', 0.3),
        'seasonal' => (bool) env('REPLENISHMENT_FORECAST_SEASONAL', false),
        'recompute_at' => env('REPLENISHMENT_FORECAST_RECOMPUTE_AT', '05:30'),
    ],

];
