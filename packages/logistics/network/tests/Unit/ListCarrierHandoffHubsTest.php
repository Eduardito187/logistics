<?php

declare(strict_types=1);

use Logistics\Network\Application\Contract\CarrierHandoffHubReader;
use Logistics\Network\Application\Query\ListCarrierHandoffHubs\ListCarrierHandoffHubs;
use Logistics\Network\Application\Query\ListCarrierHandoffHubs\ListCarrierHandoffHubsHandler;
use Logistics\Network\Application\ReadModel\CarrierHandoffHubView;

/**
 * Lector en memoria para aislar el handler del acceso a datos.
 *
 * @param array{origin_department: string|null}|null                                        $context
 * @param list<array{node_id: string, code: string, name: string, department: string|null}> $hubs
 */
function fakeCarrierHandoffHubReader(?array $context, array $hubs): CarrierHandoffHubReader
{
    return new class($context, $hubs) implements CarrierHandoffHubReader
    {
        /**
         * @param array{origin_department: string|null}|null                                        $context
         * @param list<array{node_id: string, code: string, name: string, department: string|null}> $hubs
         */
        public function __construct(
            private readonly ?array $context,
            private readonly array $hubs,
        ) {}

        public function shipmentContext(string $shipmentId): ?array
        {
            return $this->context;
        }

        public function activeHandoffHubs(): array
        {
            return $this->hubs;
        }
    };
}

it('returns null when the shipment does not exist', function (): void {
    $handler = new ListCarrierHandoffHubsHandler(fakeCarrierHandoffHubReader(null, []));

    $result = $handler->handle(new ListCarrierHandoffHubs('not-a-shipment'));

    expect($result)->toBeNull();
});

it('returns an empty list when the shipment exists but there are no hubs', function (): void {
    $handler = new ListCarrierHandoffHubsHandler(
        fakeCarrierHandoffHubReader(['origin_department' => 'santa_cruz'], []),
    );

    $result = $handler->handle(new ListCarrierHandoffHubs('11111111-1111-7111-8111-111111111111'));

    expect($result)->toBe([]);
});

it('orders the origin-department hubs first and maps the department to a readable city', function (): void {
    $handler = new ListCarrierHandoffHubsHandler(fakeCarrierHandoffHubReader(
        ['origin_department' => 'santa_cruz'],
        [
            ['node_id' => 'node-lp', 'code' => 'HUB-LP-01', 'name' => 'Andes Hub La Paz', 'department' => 'la_paz'],
            ['node_id' => 'node-scz', 'code' => 'HUB-SCZ-01', 'name' => 'Oriente Hub', 'department' => 'santa_cruz'],
        ],
    ));

    $result = $handler->handle(new ListCarrierHandoffHubs('11111111-1111-7111-8111-111111111111'));

    expect($result)->toHaveCount(2)
        ->and($result[0])->toBeInstanceOf(CarrierHandoffHubView::class)
        ->and($result[0]->nodeId)->toBe('node-scz')
        ->and($result[0]->city)->toBe('Santa Cruz')
        ->and($result[0]->carrierId)->toBeNull()
        ->and($result[0]->carrierName)->toBeNull()
        ->and($result[1]->nodeId)->toBe('node-lp')
        ->and($result[1]->city)->toBe('La Paz');
});

it('keeps every hub when the shipment has no origin department', function (): void {
    $handler = new ListCarrierHandoffHubsHandler(fakeCarrierHandoffHubReader(
        ['origin_department' => null],
        [
            ['node_id' => 'node-scz', 'code' => 'HUB-SCZ-01', 'name' => 'Oriente Hub', 'department' => 'santa_cruz'],
        ],
    ));

    $result = $handler->handle(new ListCarrierHandoffHubs('11111111-1111-7111-8111-111111111111'));

    expect($result)->toHaveCount(1)
        ->and($result[0]->toArray())->toBe([
            'node_id' => 'node-scz',
            'name' => 'Oriente Hub',
            'node_code' => 'HUB-SCZ-01',
            'city' => 'Santa Cruz',
            'carrier_id' => null,
            'carrier_name' => null,
        ]);
});
