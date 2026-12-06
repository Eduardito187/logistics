<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shipments\Application\Command\ChangeServiceLevel\ChangeServiceLevel;
use Logistics\Shipments\Application\Command\ReceiveShipment\ReceiveShipment;
use Logistics\Shipments\Application\Command\ReceiveShipment\ShipmentLineInput;
use Logistics\Shipments\Application\Command\SetCod\SetCod;

/**
 * OLA 4 — cobro contra entrega (COD) y nivel de servicio + SLA por envío: ingreso con COD + express de
 * punta a punta, y edición posterior por los comandos SetCod / ChangeServiceLevel. Contra PostgreSQL
 * (base logistics_test).
 */
beforeEach(function (): void {
    //
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/** Ingresa un envío por el comando de dominio y devuelve su id. */
function codReceive(string $externalId, ?int $codAmountCents = null, ?string $serviceLevel = null, ?int $slaMinutes = null): string
{
    app(CommandBus::class)->dispatch(new ReceiveShipment(
        source: 'sap',
        externalId: $externalId,
        customerName: 'Ferretería Andina SRL',
        addressText: 'Parque Industrial PI-7, Santa Cruz',
        lines: [new ShipmentLineInput('LG-GT32', 'Heladera LG', 2)],
        codAmountCents: $codAmountCents,
        serviceLevel: $serviceLevel,
        slaMinutes: $slaMinutes,
    ));

    return (string) DB::table('shipments')->where('external_id', $externalId)->value('id');
}

function codExternalId(): string
{
    return 'COD-'.strtoupper(substr(md5(uniqid()), 0, 8));
}

it('persists COD and an express service level on intake, and defaults otherwise', function (): void {
    $withCod = codReceive(codExternalId(), codAmountCents: 150000, serviceLevel: 'express', slaMinutes: 180);
    $plain = codReceive(codExternalId());

    $a = DB::table('shipments')->where('id', $withCod)->first();
    expect((int) $a->cod_amount_cents)->toBe(150000)
        ->and($a->cod_currency)->toBe('BOB')
        ->and($a->service_level)->toBe('express')
        ->and((int) $a->sla_minutes)->toBe(180);

    $b = DB::table('shipments')->where('id', $plain)->first();
    expect($b->cod_amount_cents)->toBeNull()
        ->and($b->service_level)->toBe('standard')
        ->and($b->sla_minutes)->toBeNull();
});

it('carries service_level and cod to the ShipmentReceived outbox payload', function (): void {
    $id = codReceive(codExternalId(), codAmountCents: 99000, serviceLevel: 'same_day');

    $event = DB::table('outbox_messages')
        ->where('aggregate_id', $id)
        ->where('event_name', 'shipments.shipment_received')
        ->first();
    expect($event)->not->toBeNull();

    $payload = json_decode((string) $event->payload, true);
    expect($payload['service_level'])->toBe('same_day')
        ->and($payload['cod_amount_cents'])->toBe(99000)
        ->and($payload['cod_currency'])->toBe('BOB');
});

it('edits the COD of a shipment with SetCod and clears it', function (): void {
    $id = codReceive(codExternalId());

    app(CommandBus::class)->dispatch(new SetCod(shipmentId: $id, codAmountCents: 75000, codCurrency: 'BOB'));
    expect((int) DB::table('shipments')->where('id', $id)->value('cod_amount_cents'))->toBe(75000);

    app(CommandBus::class)->dispatch(new SetCod(shipmentId: $id, codAmountCents: null));
    expect(DB::table('shipments')->where('id', $id)->value('cod_amount_cents'))->toBeNull();
});

it('changes the service level and SLA of a shipment with ChangeServiceLevel', function (): void {
    $id = codReceive(codExternalId());

    app(CommandBus::class)->dispatch(new ChangeServiceLevel(shipmentId: $id, serviceLevel: 'express', slaMinutes: 120));

    $row = DB::table('shipments')->where('id', $id)->first();
    expect($row->service_level)->toBe('express')
        ->and((int) $row->sla_minutes)->toBe(120);
});

it('sets the COD on all sibling shipments of an order by order_reference', function (): void {
    $orderRef = 'ORD-'.strtoupper(substr(md5(uniqid()), 0, 8));

    $first = codExternalId();
    $second = codExternalId();
    app(CommandBus::class)->dispatch(new ReceiveShipment(
        source: 'sap',
        externalId: $first,
        customerName: 'Ferretería Andina SRL',
        addressText: 'Destino A',
        lines: [new ShipmentLineInput('SKU-A', 'Producto A', 1)],
        orderReference: $orderRef,
    ));
    app(CommandBus::class)->dispatch(new ReceiveShipment(
        source: 'sap',
        externalId: $second,
        customerName: 'Ferretería Andina SRL',
        addressText: 'Destino B',
        lines: [new ShipmentLineInput('SKU-B', 'Producto B', 1)],
        orderReference: $orderRef,
    ));

    app(CommandBus::class)->dispatch(new SetCod(orderReference: $orderRef, codAmountCents: 40000, codCurrency: 'BOB'));

    $amounts = DB::table('shipments')->where('order_reference', $orderRef)->pluck('cod_amount_cents');
    expect($amounts)->toHaveCount(2)
        ->and($amounts->every(fn ($value): bool => (int) $value === 40000))->toBeTrue();
});
