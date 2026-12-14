<?php

declare(strict_types=1);

use Logistics\Customs\Application\Command\RegisterBondedEntry\RegisterBondedEntry;
use Logistics\Customs\Infrastructure\Persistence\Eloquent\Model\BondedEntryRecord;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Paginación obligatoria del lado SQL (E-02) del listado de entradas en depósito: con `page`/`per_page` el
 * recorte baja a LIMIT/OFFSET y `meta.total` es el COUNT(*) real con los mismos filtros. Skip sin
 * PostgreSQL.
 */
beforeEach(function (): void {
    $this->withoutMiddleware();
    $this->commands = app(CommandBus::class);
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('pagina entradas en depósito en SQL filtradas por nodo (total exacto por el filtro)', function (): void {
    $bondedNodeId = Uuid::generate()->value;
    $warehouseId = Uuid::generate()->value;

    for ($i = 0; $i < 7; $i++) {
        $this->commands->dispatch(new RegisterBondedEntry(
            bondedNodeId: $bondedNodeId,
            destinationWarehouseId: $warehouseId,
            currency: 'BOB',
            deadline: '2026-12-31',
            lines: [['sku' => 'DIS-PAG-'.$i, 'quantity' => 1, 'unit_cost_cents' => 1000]],
            incoterm: 'CIF',
            documents: [['type' => 'dui', 'reference' => 'DUI-PAG-'.$i, 'issued_at' => '2026-11-01']],
        ));
    }

    expect(BondedEntryRecord::query()->where('bonded_node_id', $bondedNodeId)->count())->toBe(7);

    $this->getJson("/api/v1/integrations/customs/bonded-entries?bonded_node_id={$bondedNodeId}&page=2&per_page=5")
        ->assertOk()
        ->assertJsonPath('meta.total', 7)
        ->assertJsonPath('meta.page', 2)
        ->assertJsonPath('meta.per_page', 5)
        ->assertJsonPath('meta.next_page', null)
        ->assertJsonPath('meta.prev_page', 1)
        ->assertJsonCount(2, 'data');
});

it('sin parámetros de paginación devuelve la colección completa sin meta (contrato histórico)', function (): void {
    $bondedNodeId = Uuid::generate()->value;
    $this->commands->dispatch(new RegisterBondedEntry(
        bondedNodeId: $bondedNodeId,
        destinationWarehouseId: Uuid::generate()->value,
        currency: 'BOB',
        deadline: '2026-12-31',
        lines: [['sku' => 'DIS-NOPAG', 'quantity' => 1, 'unit_cost_cents' => 1000]],
        incoterm: 'CIF',
        documents: [['type' => 'dui', 'reference' => 'DUI-NOPAG', 'issued_at' => '2026-11-01']],
    ));

    $this->getJson("/api/v1/integrations/customs/bonded-entries?bonded_node_id={$bondedNodeId}")
        ->assertOk()
        ->assertJsonMissingPath('meta')
        ->assertJsonCount(1, 'data');
});
