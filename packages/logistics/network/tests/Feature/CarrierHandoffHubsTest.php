<?php

declare(strict_types=1);

use Logistics\Network\Application\Command\RegisterNode\RegisterNodeCommand;
use Logistics\Network\Application\Contract\CarrierHandoffHubReader;
use Logistics\Network\Domain\ValueObject\NodeId;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Lector de hubs de transferencia de punta a punta contra PostgreSQL (base logistics_test): se registran
 * nodos de handoff (carrier_hub/agency) y uno que NO lo es (store), y el lector devuelve SOLO los nodos de
 * handoff activos, ordenados por código. El contexto de envío es tolerante: un id sin forma de UUID (o
 * inexistente) devuelve null, sin romper. La prioridad por departamento de origen se cubre en el test unit
 * del handler (no necesita base). Skip sin PostgreSQL.
 */
it('reads only active carrier_hub and agency nodes as handoff hubs', function (): void {
    /** @var CommandBus $commands */
    $commands = app(CommandBus::class);
    /** @var CarrierHandoffHubReader $reader */
    $reader = app(CarrierHandoffHubReader::class);

    $commands->dispatch(new RegisterNodeCommand('HUB-SCZ-01', 'Oriente Handoff', 'carrier_hub', -17.78, -63.18, 'santa_cruz'));
    $commands->dispatch(new RegisterNodeCommand('AGY-LP-01', 'Andes Agency', 'agency', -16.5, -68.15, 'la_paz'));
    $commands->dispatch(new RegisterNodeCommand('T-SCZ-01', 'Tienda Centro', 'store', -17.78, -63.18, 'santa_cruz'));

    $hubs = $reader->activeHandoffHubs();

    $codes = array_map(static fn (array $hub): string => $hub['code'], $hubs);

    expect($codes)->toContain('HUB-SCZ-01')
        ->and($codes)->toContain('AGY-LP-01')
        // El nodo tienda NO es un hub de handoff.
        ->and($codes)->not->toContain('T-SCZ-01');
});

it('returns a null shipment context for an id without uuid shape', function (): void {
    /** @var CarrierHandoffHubReader $reader */
    $reader = app(CarrierHandoffHubReader::class);

    expect($reader->shipmentContext('not-a-uuid'))->toBeNull();
});

it('returns a null shipment context for a shipment that does not exist', function (): void {
    /** @var CarrierHandoffHubReader $reader */
    $reader = app(CarrierHandoffHubReader::class);

    expect($reader->shipmentContext(NodeId::generate()->toString()))->toBeNull();
});
