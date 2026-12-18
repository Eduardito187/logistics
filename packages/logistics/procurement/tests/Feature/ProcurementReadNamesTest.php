<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Logistics\Procurement\Presentation\Filament\Support\ProcurementReadNames;

/**
 * Cobertura del resolutor de etiquetas de producto de la capa Filament de compras
 * ({@see ProcurementReadNames}): la resolución por SKU se cachea para evitar el N+1 al pintar las líneas de
 * una orden (P1-12) y, si el catálogo no resuelve, cae al propio SKU (nunca "bulto" ni vacío). Requiere
 * PostgreSQL (el QueryBus del catálogo consulta la base).
 */
beforeEach(function (): void {
    if (config('database.default') !== 'pgsql') {
        $this->markTestSkipped('requiere pgsql');
    }

    Cache::flush();
});

it('cae al SKU cuando el catálogo no tiene el producto', function (): void {
    expect(ProcurementReadNames::productLabel('DIS-INEXISTENTE-PO'))->toContain('DIS-INEXISTENTE-PO');
});

it('nunca devuelve vacío para un SKU vacío', function (): void {
    expect(ProcurementReadNames::productLabel(''))->toBeString()->not->toBe('');
});

it('cachea la etiqueta por SKU (segunda lectura sin recomputar)', function (): void {
    $first = ProcurementReadNames::productLabel('DIS-CACHE-PO');
    $second = ProcurementReadNames::productLabel('DIS-CACHE-PO');

    expect($second)->toBe($first)
        ->and(Cache::has('admin:procurement:product-label:DIS-CACHE-PO'))->toBeTrue();
});
