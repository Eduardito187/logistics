<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseLocationRecord;
use Logistics\Warehouse\Presentation\Filament\Pages\WarehouseCockpit;
use Logistics\Warehouse\Presentation\Support\WarehouseBinMetrics;

/**
 * Cobertura del DRILLDOWN del cockpit de almacén: las señales de "necesita atención" revelan los bins/SKU
 * ofensores reales (código legible + «Nombre (SKU)») sin salir de la página, y el estado del expand se
 * mantiene/colapsa como corresponde. Verifica el read-service {@see WarehouseBinMetrics::attentionDrilldown}
 * (shape y contenido) y la interacción Livewire de la página. Corre contra logistics_test; skip sin PostgreSQL.
 */
beforeEach(function (): void {
    // Gate PostgreSQL DENTRO del beforeEach (nunca ->skip(config(...)) encadenado): el drilldown usa SQL de
    // PostgreSQL (intervalos, whereColumn) que SQLite no reproduce.
    if (config('database.default') !== 'pgsql') {
        $this->markTestSkipped('Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.');
    }

    Filament::setCurrentPanel('admin');
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);

    $this->node = Str::uuid()->toString();

    // L1: ubicación activa SIN geometría (factory no carga pos_*) → aparece en "missing geometry". Además le
    // colgamos un conteo cíclico con gran discrepancia → aparece en "discrepancy".
    $this->l1 = WarehouseLocationRecord::factory()->forNode($this->node)->create();
    // L2: ubicación con una fila de inventario cuya reserva supera el stock (colgada) y cuyo SKU no tiene
    // código de barras → aparece en "dangling" y en "missing barcode".
    $this->l2 = WarehouseLocationRecord::factory()->forNode($this->node)->create();

    DB::table('warehouse_location_inventory')->insert([
        'id' => Str::uuid()->toString(),
        'location_id' => $this->l2->id,
        'node_id' => $this->node,
        'sku' => 'SKU-HANG',
        'quantity' => 1,
        'reserved' => 5,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('warehouse_cycle_counts')->insert([
        'id' => Str::uuid()->toString(),
        'node_id' => $this->node,
        'location_id' => $this->l1->id,
        'sku' => 'SKU-COUNT',
        'system_quantity' => 2,
        'counted_quantity' => 20,
        'delta' => 18,
        'counted_at' => now()->format('Y-m-d H:i:sP'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
});

it('arma el drilldown con el shape por señal y los valores legibles', function (): void {
    $drill = (new WarehouseBinMetrics)->attentionDrilldown($this->node);

    expect($drill)->toHaveKeys(['dangling', 'over_capacity', 'missing_barcode', 'missing_geometry', 'discrepancy']);

    // Reserva colgada: el bin L2 con su SKU resuelto (detalle no vacío, nunca UUID crudo).
    expect($drill['dangling'])->not->toBeEmpty();
    expect($drill['dangling'][0])->toHaveKeys(['location', 'detail']);
    expect($drill['dangling'][0]['location'])->toBe($this->l2->code);
    expect($drill['dangling'][0]['detail'])->toContain('SKU-HANG');

    // SKU sin código de barras: también L2.
    expect($drill['missing_barcode'])->not->toBeEmpty();
    expect($drill['missing_barcode'][0]['location'])->toBe($this->l2->code);

    // Discrepancia de conteo: el bin L1.
    expect($drill['discrepancy'])->not->toBeEmpty();
    expect($drill['discrepancy'][0]['location'])->toBe($this->l1->code);

    // Geometría faltante: señal SIN SKU → detalle vacío, y L1 presente.
    $geometryCodes = array_column($drill['missing_geometry'], 'location');
    expect($geometryCodes)->toContain($this->l1->code);
    expect($drill['missing_geometry'][0]['detail'])->toBe('');
});

it('devuelve listas vacías tolerantes para un nodo sin señales', function (): void {
    $drill = (new WarehouseBinMetrics)->attentionDrilldown(Str::uuid()->toString());

    expect($drill['dangling'])->toBe([]);
    expect($drill['missing_barcode'])->toBe([]);
    expect($drill['discrepancy'])->toBe([]);
});

it('renderiza el cockpit y expande/colapsa una señal sin romper', function (): void {
    $this->withoutVite();

    Livewire::test(WarehouseCockpit::class)
        ->set('nodeId', $this->node)
        ->assertOk()
        ->call('toggleSignal', 'dangling')
        ->assertSet('openSignal', 'dangling')
        ->assertOk()
        ->call('toggleSignal', 'dangling')
        ->assertSet('openSignal', null);
});

it('ignora una señal desconocida y colapsa el drilldown', function (): void {
    $this->withoutVite();

    Livewire::test(WarehouseCockpit::class)
        ->set('nodeId', $this->node)
        ->call('toggleSignal', 'bogus-signal')
        ->assertSet('openSignal', null)
        ->assertOk();
});

it('colapsa el drilldown al cambiar de nodo', function (): void {
    $this->withoutVite();

    Livewire::test(WarehouseCockpit::class)
        ->set('nodeId', $this->node)
        ->call('toggleSignal', 'dangling')
        ->assertSet('openSignal', 'dangling')
        ->set('nodeId', '')
        ->assertSet('openSignal', null)
        ->assertOk();
});
