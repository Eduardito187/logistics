<?php

declare(strict_types=1);

use Logistics\Warehouse\Presentation\Support\WarehouseBinMetrics;

/**
 * Cobertura del helper de salud POR BIN para la capa de color del gemelo 3D (GW-002). Verifica el shape y el
 * camino TOLERANTE: sin nodo devuelve el mapa vacío, y ante tablas inexistentes/consulta caída cada señal
 * degrada en vez de romper (no se toca la base de desarrollo).
 */
it('devuelve un mapa vacío sin nodo', function (): void {
    expect((new WarehouseBinMetrics)->forNode(''))->toBe([])
        ->and((new WarehouseBinMetrics)->forNode('   '))->toBe([]);
});

it('es tolerante y devuelve un array para un nodo cualquiera', function (): void {
    $metrics = (new WarehouseBinMetrics)->forNode('00000000-0000-0000-0000-000000000000');

    // Siempre un array keyed por location_id; sin datos (o sin tablas) queda vacío, nunca lanza.
    expect($metrics)->toBeArray();

    foreach ($metrics as $flags) {
        expect($flags)->toHaveKeys(['reserved', 'dangling', 'over_capacity', 'discrepancy', 'missing_barcode']);
    }
});
