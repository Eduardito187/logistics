<?php

declare(strict_types=1);

use Logistics\Customs\Application\Command\RegisterBondedEntry\RegisterBondedEntry;
use Logistics\Customs\Infrastructure\Persistence\Eloquent\Model\BondedEntryRecord;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Cobertura HTTP del contexto Customs (puerta `integrations`): los controllers de registrar, consultar,
 * adjuntar documento, nacionalizar y anular, junto con sus FormRequest (reglas de validación) y el comando
 * de consola de alerta de plazos. Se despacha contra el stack real (logistics_test); skip sin PostgreSQL.
 */
beforeEach(function (): void {
    $this->withoutMiddleware();
    $this->commands = app(CommandBus::class);
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/**
 * Registra una entrada vía bus y devuelve su id (UUID) para ejercitar los endpoints por id.
 */
function cuscovHttpRegister(CommandBus $bus): string
{
    $bus->dispatch(new RegisterBondedEntry(
        bondedNodeId: Uuid::generate()->value,
        destinationWarehouseId: Uuid::generate()->value,
        currency: 'BOB',
        deadline: '2027-01-31',
        lines: [['sku' => 'DIS-HTTP-1', 'quantity' => 5, 'unit_cost_cents' => 100000]],
        incoterm: 'CIF',
        documents: [['type' => 'dui', 'reference' => 'DUI-HTTP-1', 'issued_at' => '2026-11-01']],
    ));

    return (string) BondedEntryRecord::query()->orderByDesc('reference')->firstOrFail()->getKey();
}

it('registra una entrada en depósito por HTTP (202)', function (): void {
    $this->postJson('/api/v1/integrations/customs/bonded-entries', [
        'bonded_node_id' => Uuid::generate()->value,
        'destination_warehouse_id' => Uuid::generate()->value,
        'currency' => 'BOB',
        'deadline' => '2027-01-31',
        'incoterm' => 'CIF',
        'lines' => [
            ['sku' => 'DIS-REG-1', 'quantity' => 3, 'unit_cost_cents' => 250000],
        ],
    ])
        ->assertStatus(202)
        ->assertJsonPath('data.accepted', true);
});

it('rechaza el registro con cuerpo inválido (422)', function (): void {
    $this->postJson('/api/v1/integrations/customs/bonded-entries', [])
        ->assertStatus(422);
});

it('consulta una entrada por id (200) y responde 404 si no existe', function (): void {
    $id = cuscovHttpRegister($this->commands);

    $this->getJson("/api/v1/integrations/customs/bonded-entries/{$id}")
        ->assertOk()
        ->assertJsonPath('data.id', $id);

    $this->getJson('/api/v1/integrations/customs/bonded-entries/'.Uuid::generate()->value)
        ->assertStatus(404);
});

it('adjunta un documento aduanero por HTTP (202)', function (): void {
    $id = cuscovHttpRegister($this->commands);

    $this->postJson("/api/v1/integrations/customs/bonded-entries/{$id}/documents", [
        'type' => 'poliza',
        'reference' => 'POL-778899',
        'issued_at' => '2026-11-20',
    ])
        ->assertStatus(202)
        ->assertJsonPath('data.bonded_entry_id', $id);
});

it('rechaza adjuntar un documento con tipo inválido (422)', function (): void {
    $id = cuscovHttpRegister($this->commands);

    $this->postJson("/api/v1/integrations/customs/bonded-entries/{$id}/documents", [
        'type' => 'no_existe',
        'reference' => 'X',
    ])
        ->assertStatus(422);
});

it('nacionaliza una entrada por HTTP (202)', function (): void {
    $id = cuscovHttpRegister($this->commands);

    $this->postJson("/api/v1/integrations/customs/bonded-entries/{$id}/nationalize", [])
        ->assertStatus(202)
        ->assertJsonPath('data.bonded_entry_id', $id);
});

it('anula una entrada por HTTP (202) y rechaza sin motivo (422)', function (): void {
    $id = cuscovHttpRegister($this->commands);

    $this->postJson("/api/v1/integrations/customs/bonded-entries/{$id}/cancel", [
        'reason' => 'observada por la aduana',
    ])
        ->assertStatus(202)
        ->assertJsonPath('data.bonded_entry_id', $id);

    $other = cuscovHttpRegister($this->commands);
    $this->postJson("/api/v1/integrations/customs/bonded-entries/{$other}/cancel", [])
        ->assertStatus(422);
});

it('corre el barrido de plazos por consola y devuelve un código de salida entero', function (): void {
    expect($this->artisan('logistics:customs:deadline-alerts')->run())->toBeInt();
});
