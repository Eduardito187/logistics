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

];
