<?php

declare(strict_types=1);

use Logistics\Network\Application\Contract\ItineraryPlanner;
use Logistics\Shipments\Application\Contract\ItineraryRouter;
use Logistics\Shipments\Infrastructure\ReadModel\NetworkItineraryRouter;

/**
 * Cobertura del adaptador NetworkItineraryRouter: delega 1:1 en el ItineraryPlanner del contexto network y
 * devuelve sus tramos sin traducir. Test PURO con un planner falso que captura los argumentos recibidos.
 */
it('delega el planeo de tramos en el planner de la red pasando los argumentos tal cual', function (): void {
    $planner = new class implements ItineraryPlanner
    {
        /** @var array<string, mixed> */
        public array $captured = [];

        public function planLegs(
            string $originNodeId,
            ?string $destinationNodeId,
            string $destinationDepartment,
            ?array $customerGeo,
            string $haulageMode,
            ?string $carrierId,
            ?string $carrierHubNodeId,
            string $deliveryMode = '',
        ): array {
            $this->captured = compact(
                'originNodeId', 'destinationNodeId', 'destinationDepartment', 'customerGeo',
                'haulageMode', 'carrierId', 'carrierHubNodeId', 'deliveryMode',
            );

            return [[
                'seq' => 1,
                'from_node_id' => 'node-origin',
                'to_node_id' => 'node-dest',
                'from_department' => 'La Paz',
                'to_department' => 'La Paz',
                'haulage_mode' => 'own_fleet',
                'carrier_id' => null,
            ]];
        }
    };

    $router = new NetworkItineraryRouter($planner);
    expect($router)->toBeInstanceOf(ItineraryRouter::class);

    $legs = $router->planLegs(
        originNodeId: 'node-origin',
        destinationNodeId: 'node-dest',
        destinationDepartment: 'La Paz',
        customerGeo: ['lat' => -16.5, 'lng' => -68.15],
        haulageMode: 'own_fleet',
        carrierId: null,
        carrierHubNodeId: null,
        deliveryMode: 'home_delivery',
    );

    expect($legs)->toHaveCount(1)
        ->and($legs[0]['seq'])->toBe(1)
        ->and($legs[0]['haulage_mode'])->toBe('own_fleet')
        ->and($planner->captured['originNodeId'])->toBe('node-origin')
        ->and($planner->captured['destinationDepartment'])->toBe('La Paz')
        ->and($planner->captured['deliveryMode'])->toBe('home_delivery')
        ->and($planner->captured['customerGeo'])->toBe(['lat' => -16.5, 'lng' => -68.15]);
});
