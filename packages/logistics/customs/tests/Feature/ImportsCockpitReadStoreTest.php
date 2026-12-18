<?php

declare(strict_types=1);

use Logistics\Customs\Infrastructure\Persistence\Eloquent\Model\BondedEntryRecord;
use Logistics\Customs\Infrastructure\ReadStore\ImportsCockpitReadStore;

/**
 * Cobertura del read store del cockpit de importaciones (P0-5): KPIs por agregación SQL (COUNT ... FILTER y
 * SUM ... GROUP BY con el FOB sumado desde las líneas JSONB en la base) y el detalle paginado por SQL
 * (LIMIT/OFFSET + COUNT, sin materializar el conjunto completo). Contra PostgreSQL (logistics_test); skip sin PostgreSQL
 * porque usa operadores JSONB y COUNT ... FILTER propios de Postgres.
 */
beforeEach(function (): void {
    if (config('database.default') !== 'pgsql') {
        $this->markTestSkipped('requiere pgsql');
    }
});

it('calcula los KPIs por agregación SQL (cuentas y landed cost por moneda)', function (): void {
    $today = now()->format('Y-m-d');

    // Vencida, en USD: FOB = 2 × 100000 = 200000, + flete 50000 = 250000.
    BondedEntryRecord::factory()->create([
        'deadline' => now()->subDays(2)->format('Y-m-d'),
        'currency' => 'USD',
        'freight_cents' => 50000,
        'insurance_cents' => 0,
        'clearance_cents' => 0,
        'storage_cents' => 0,
        'lines' => [['sku' => 'DIS-A', 'quantity' => 2, 'unit_cost_cents' => 100000]],
    ]);
    // Por vencer (<= 7 días), BOB: FOB = 3 × 10000 = 30000, sin cargos.
    BondedEntryRecord::factory()->create([
        'deadline' => now()->addDays(3)->format('Y-m-d'),
        'currency' => 'BOB',
        'freight_cents' => 0,
        'insurance_cents' => 0,
        'clearance_cents' => 0,
        'storage_cents' => 0,
        'lines' => [['sku' => 'DIS-B', 'quantity' => 3, 'unit_cost_cents' => 10000]],
    ]);
    // Más adelante (no due_soon), BOB: FOB = 1 × 5000 = 5000.
    BondedEntryRecord::factory()->create([
        'deadline' => now()->addDays(20)->format('Y-m-d'),
        'currency' => 'BOB',
        'freight_cents' => 0,
        'insurance_cents' => 0,
        'clearance_cents' => 0,
        'storage_cents' => 0,
        'lines' => [['sku' => 'DIS-C', 'quantity' => 1, 'unit_cost_cents' => 5000]],
    ]);
    // Nacionalizada: cuenta en su KPI, no en depósito ni en el landed cost.
    BondedEntryRecord::factory()->nationalized()->create();

    $kpis = ImportsCockpitReadStore::kpis($today);

    expect($kpis['in_bond'])->toBe(3)
        ->and($kpis['overdue'])->toBe(1)
        ->and($kpis['due_soon'])->toBe(1)
        ->and($kpis['nationalized'])->toBe(1)
        ->and($kpis['estimated_by_currency']['USD'])->toBe(250000)
        ->and($kpis['estimated_by_currency']['BOB'])->toBe(35000);
});

it('agrupa el landed cost bajo BOB cuando la moneda viene vacía', function (): void {
    BondedEntryRecord::factory()->create([
        'deadline' => now()->addDays(5)->format('Y-m-d'),
        'currency' => '',
        'freight_cents' => 1000,
        'insurance_cents' => 0,
        'clearance_cents' => 0,
        'storage_cents' => 0,
        'lines' => [['sku' => 'DIS-D', 'quantity' => 1, 'unit_cost_cents' => 4000]],
    ]);

    $kpis = ImportsCockpitReadStore::kpis(now()->format('Y-m-d'));

    expect($kpis['estimated_by_currency'])->toHaveKey('BOB')
        ->and($kpis['estimated_by_currency']['BOB'])->toBe(5000);
});

it('pagina el detalle en depósito por SQL (LIMIT/OFFSET + COUNT) sin las nacionalizadas', function (): void {
    foreach (range(1, 5) as $i) {
        BondedEntryRecord::factory()->create([
            'deadline' => now()->addDays($i)->format('Y-m-d'),
        ]);
    }
    BondedEntryRecord::factory()->nationalized()->create();

    $firstPage = ImportsCockpitReadStore::inBondPage(null, [], [], 'deadline', 'asc', 1, 2);
    $secondPage = ImportsCockpitReadStore::inBondPage(null, [], [], 'deadline', 'asc', 2, 2);

    expect($firstPage['total'])->toBe(5)
        ->and($firstPage['items'])->toHaveCount(2)
        ->and($secondPage['items'])->toHaveCount(2)
        // La página no arrastra la nacionalizada.
        ->and($firstPage['items'][0]->getAttribute('status'))->toBe('in_bond');
});

it('filtra el detalle por referencia (ILIKE) y por ids candidatos de nodo/proveedor', function (): void {
    $wanted = BondedEntryRecord::factory()->create([
        'reference' => 'BOND-900001',
        'bonded_node_id' => '0192aaaa-bbbb-7ccc-8ddd-eeeeeeee9001',
        'deadline' => now()->addDays(4)->format('Y-m-d'),
    ]);
    BondedEntryRecord::factory()->create([
        'reference' => 'BOND-900002',
        'bonded_node_id' => '0192aaaa-bbbb-7ccc-8ddd-eeeeeeee9002',
        'deadline' => now()->addDays(4)->format('Y-m-d'),
    ]);

    // Por referencia (ILIKE sobre la columna).
    $byReference = ImportsCockpitReadStore::inBondPage('900001', [], [], 'reference', 'asc', 1, 25);
    // Por id de nodo candidato (como lo pasaría la búsqueda por nombre resuelta en Presentation).
    $byNode = ImportsCockpitReadStore::inBondPage('cualquiera', [$wanted->getAttribute('bonded_node_id')], [], 'reference', 'asc', 1, 25);

    expect($byReference['total'])->toBe(1)
        ->and($byReference['items'][0]->getAttribute('reference'))->toBe('BOND-900001')
        ->and($byNode['total'])->toBe(1)
        ->and($byNode['items'][0]->getAttribute('reference'))->toBe('BOND-900001');
});
