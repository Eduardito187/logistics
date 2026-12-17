<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Warehouse\Application\Query\GetPickPlanForSku\GetPickPlanForSku;
use Logistics\Warehouse\Application\ReadModel\PickLocationView;
use Logistics\Warehouse\Presentation\Filament\Pages\PickingWorklist;

/**
 * Cobertura de la nueva página "Picking worklist": render-smoke (estado vacío, sin SKU) y armado de las filas
 * del plan FEFO para un SKU elegido (producto «Nombre (SKU)», disponible/reservado/vencimiento). El QueryBus
 * se reemplaza por un doble que devuelve el plan. Corre sobre logistics_test; skip sin PostgreSQL (gate dentro
 * del beforeEach, nunca encadenado a ->skip).
 */
beforeEach(function (): void {
    if (config('database.default') !== 'pgsql') {
        $this->markTestSkipped('Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.');
    }
    Filament::setCurrentPanel('admin');
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);
});

it('renders the picking worklist in its empty state', function (): void {
    $this->withoutVite();
    Livewire::test(PickingWorklist::class)->assertOk();
});

it('builds FEFO plan rows for a chosen sku', function (): void {
    $this->withoutVite();
    // Doble del QueryBus: devuelve una ubicación pickeable para el SKU pedido; null para el resto.
    app()->instance(QueryBus::class, new class implements QueryBus
    {
        public function ask(Query $query): mixed
        {
            if ($query instanceof GetPickPlanForSku) {
                return [new PickLocationView(
                    locationId: 'loc-1',
                    nodeId: 'node-1',
                    code: 'A-01-01-A',
                    sku: 'SKU-PICK-1',
                    quantity: 10,
                    reserved: 2,
                    available: 8,
                    lot: null,
                    serial: null,
                    expiresAt: '2026-12-31 00:00:00+00:00',
                )];
            }

            return null;
        }
    });

    $component = Livewire::test(PickingWorklist::class)->set('sku', 'SKU-PICK-1');

    $rows = $component->instance()->planRows();

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['code'])->toBe('A-01-01-A')
        ->and($rows[0]['available'])->toBe(8)
        ->and($rows[0]['reserved'])->toBe(2);
});
