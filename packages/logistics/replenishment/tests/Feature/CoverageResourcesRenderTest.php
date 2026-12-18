<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Logistics\Replenishment\Database\Factories\ReorderRuleFactory;
use Logistics\Replenishment\Domain\Model\CollectionOrder;
use Logistics\Replenishment\Domain\Model\SupplyOrder;
use Logistics\Replenishment\Domain\ValueObject\PickupPoint;
use Logistics\Replenishment\Domain\ValueObject\SupplyLine;
use Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Model\CollectionOrderRecord;
use Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Model\ReorderRuleRecord;
use Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Model\SupplyOrderRecord;
use Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Repository\EloquentCollectionOrderRepository;
use Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Repository\EloquentSupplyOrderRepository;
use Logistics\Replenishment\Presentation\Filament\Resources\CollectionOrderResource\Pages\CreateCollectionOrder;
use Logistics\Replenishment\Presentation\Filament\Resources\CollectionOrderResource\Pages\ListCollectionOrders;
use Logistics\Replenishment\Presentation\Filament\Resources\CollectionOrderResource\Pages\ViewCollectionOrder;
use Logistics\Replenishment\Presentation\Filament\Resources\ReorderRuleResource\Pages\CreateReorderRule;
use Logistics\Replenishment\Presentation\Filament\Resources\ReorderRuleResource\Pages\EditReorderRule;
use Logistics\Replenishment\Presentation\Filament\Resources\ReorderRuleResource\Pages\ListReorderRules;
use Logistics\Replenishment\Presentation\Filament\Resources\SupplyOrderResource\Pages\CreateSupplyOrder;
use Logistics\Replenishment\Presentation\Filament\Resources\SupplyOrderResource\Pages\ListSupplyOrders;
use Logistics\Replenishment\Presentation\Filament\Resources\SupplyOrderResource\Pages\ViewSupplyOrder;

/**
 * Cobertura de la capa Filament de reabastecimiento (Patrón B del brief): montar cada página Livewire
 * ejecuta table()/form()/infolist() de los recursos de órdenes de recojo y de abastecimiento. Las filas se
 * siembran por los repositorios reales (CQRS); los nodos usan UUID válido (columnas uuid).
 *
 * Corre contra logistics_test; se marca skip sin PostgreSQL.
 */
beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

const RES_NODE_HUB = '0192aaaa-bbbb-7ccc-8ddd-eeeeeeee00a1';
const RES_NODE_DEST = '0192aaaa-bbbb-7ccc-8ddd-eeeeeeee00a2';
const RES_NODE_PICKUP_A = '0192aaaa-bbbb-7ccc-8ddd-eeeeeeee00a3';
const RES_NODE_PICKUP_B = '0192aaaa-bbbb-7ccc-8ddd-eeeeeeee00a4';

function seedCollectionOrder(): CollectionOrderRecord
{
    $repo = new EloquentCollectionOrderRepository;
    $id = $repo->nextIdentity();
    $repo->save(CollectionOrder::create(
        $id,
        $repo->nextReference(),
        [PickupPoint::of(RES_NODE_PICKUP_A, -17.0, -63.0, 'Av. 1'), PickupPoint::of(RES_NODE_PICKUP_B)],
        RES_NODE_HUB,
    ));

    return CollectionOrderRecord::query()->findOrFail($id->toString());
}

function seedSupplyOrder(): SupplyOrderRecord
{
    $repo = new EloquentSupplyOrderRepository;
    $id = $repo->nextIdentity();
    $repo->save(SupplyOrder::create(
        $id,
        $repo->nextReference(),
        RES_NODE_HUB,
        RES_NODE_DEST,
        [SupplyLine::of('DIS-1', 10), SupplyLine::of('DIS-2', 5)],
    ));

    return SupplyOrderRecord::query()->findOrFail($id->toString());
}

it('renderiza el listado de órdenes de recojo vacío y con una fila', function (): void {
    Livewire::test(ListCollectionOrders::class)->assertOk();

    seedCollectionOrder();
    Livewire::test(ListCollectionOrders::class)->assertOk();
});

it('renderiza el alta y el detalle de una orden de recojo', function (): void {
    $record = seedCollectionOrder();

    Livewire::test(CreateCollectionOrder::class)->assertOk();
    Livewire::test(ViewCollectionOrder::class, ['record' => $record->getKey()])->assertOk();
});

it('renderiza el listado de órdenes de abastecimiento vacío y con una fila', function (): void {
    Livewire::test(ListSupplyOrders::class)->assertOk();

    seedSupplyOrder();
    Livewire::test(ListSupplyOrders::class)->assertOk();
});

it('renderiza el alta y el detalle de una orden de abastecimiento', function (): void {
    $record = seedSupplyOrder();

    Livewire::test(CreateSupplyOrder::class)->assertOk();
    Livewire::test(ViewSupplyOrder::class, ['record' => $record->getKey()])->assertOk();
});

it('renderiza el listado y el alta de reglas de punto de reorden', function (): void {
    Livewire::test(ListReorderRules::class)->assertOk();

    ReorderRuleFactory::new()->create(['node_id' => RES_NODE_DEST, 'origin_node_id' => RES_NODE_HUB]);
    Livewire::test(ListReorderRules::class)->assertOk();
    Livewire::test(CreateReorderRule::class)->assertOk();
});

it('renderiza la edición de una regla de punto de reorden', function (): void {
    $rule = ReorderRuleFactory::new()->create(['node_id' => RES_NODE_DEST, 'origin_node_id' => RES_NODE_HUB]);

    Livewire::test(EditReorderRule::class, ['record' => $rule->getKey()])->assertOk();
});
