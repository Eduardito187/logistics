<?php

declare(strict_types=1);

use Logistics\Network\Application\Contract\NetworkNodeDirectory;
use Logistics\Network\Application\Service\RoutedItineraryPlanner;

/**
 * Directorio de nodos en memoria para los tests del ruteo: un mapa nodo → departamento, un mapa
 * departamento → hub y un carrier_hub opcional. Imita al lector real sin tocar la base.
 */
function itineraryDirectory(
    array $departmentOf = [],
    array $hubOfDepartment = [],
    ?string $carrierHub = null,
    array $typeOf = [],
): NetworkNodeDirectory {
    return new class($departmentOf, $hubOfDepartment, $carrierHub, $typeOf) implements NetworkNodeDirectory
    {
        /**
         * @param array<string, string> $departmentOf
         * @param array<string, string> $hubOfDepartment
         * @param array<string, string> $typeOf
         */
        public function __construct(
            private array $departmentOf,
            private array $hubOfDepartment,
            private ?string $carrierHub,
            private array $typeOf,
        ) {}

        public function departmentOf(string $nodeId): ?string
        {
            return $this->departmentOf[$nodeId] ?? null;
        }

        public function typeOf(string $nodeId): ?string
        {
            return $this->typeOf[$nodeId] ?? null;
        }

        public function hubOfDepartment(string $department): ?string
        {
            return $this->hubOfDepartment[$department] ?? null;
        }

        public function carrierHub(?string $carrierId): ?string
        {
            return $this->carrierHub;
        }
    };
}

it('propia mismo departamento: un solo tramo own_fleet', function (): void {
    $planner = new RoutedItineraryPlanner(itineraryDirectory(
        departmentOf: ['CD-SCZ' => 'santa_cruz'],
    ));

    $legs = $planner->planLegs('CD-SCZ', 'T-SCZ', 'santa_cruz', null, 'own_fleet', null, null);

    expect($legs)->toHaveCount(1)
        ->and($legs[0])->toBe([
            'seq' => 1,
            'from_node_id' => 'CD-SCZ',
            'to_node_id' => 'T-SCZ',
            'from_department' => 'santa_cruz',
            'to_department' => 'santa_cruz',
            'haulage_mode' => 'own_fleet',
            'carrier_id' => null,
        ]);
});

it('propia a domicilio en el mismo departamento: ultimo tramo termina en el cliente (to_node_id null)', function (): void {
    $planner = new RoutedItineraryPlanner(itineraryDirectory(
        departmentOf: ['CD-SCZ' => 'santa_cruz'],
    ));

    $legs = $planner->planLegs('CD-SCZ', null, 'santa_cruz', ['lat' => -17.78, 'lng' => -63.18], 'own_fleet', null, null);

    expect($legs)->toHaveCount(1)
        ->and($legs[0]['to_node_id'])->toBeNull()
        ->and($legs[0]['haulage_mode'])->toBe('own_fleet');
});

it('propia interdepartamental: dos tramos own_fleet, el primero termina en el hub del departamento destino', function (): void {
    $planner = new RoutedItineraryPlanner(itineraryDirectory(
        departmentOf: ['CD-SCZ' => 'santa_cruz', 'CD-LP' => 'la_paz'],
        hubOfDepartment: ['la_paz' => 'CD-LP'],
    ));

    $legs = $planner->planLegs('CD-SCZ', 'T-LP', 'la_paz', null, 'own_fleet', null, null);

    expect($legs)->toHaveCount(2)
        ->and($legs[0])->toBe([
            'seq' => 1,
            'from_node_id' => 'CD-SCZ',
            'to_node_id' => 'CD-LP',
            'from_department' => 'santa_cruz',
            'to_department' => 'la_paz',
            'haulage_mode' => 'own_fleet',
            'carrier_id' => null,
        ])
        ->and($legs[1])->toBe([
            'seq' => 2,
            'from_node_id' => 'CD-LP',
            'to_node_id' => 'T-LP',
            'from_department' => 'la_paz',
            'to_department' => 'la_paz',
            'haulage_mode' => 'own_fleet',
            'carrier_id' => null,
        ]);
});

it('propia interdepartamental sin hub sembrado: degrada a un tramo directo', function (): void {
    $planner = new RoutedItineraryPlanner(itineraryDirectory(
        departmentOf: ['CD-SCZ' => 'santa_cruz'],
    ));

    $legs = $planner->planLegs('CD-SCZ', 'T-LP', 'la_paz', null, 'own_fleet', null, null);

    expect($legs)->toHaveCount(1)
        ->and($legs[0]['from_node_id'])->toBe('CD-SCZ')
        ->and($legs[0]['to_node_id'])->toBe('T-LP')
        ->and($legs[0]['haulage_mode'])->toBe('own_fleet');
});

it('tercerizado: dos tramos, el segundo third_party con carrier_id y origen en el almacen de la transportadora', function (): void {
    $planner = new RoutedItineraryPlanner(itineraryDirectory(
        departmentOf: ['CD-SCZ' => 'santa_cruz', 'CH-SCZ' => 'santa_cruz'],
        carrierHub: 'CH-SCZ',
    ));

    $legs = $planner->planLegs('CD-SCZ', 'T-LP', 'la_paz', null, 'outsourced', 'carrier-9', null);

    expect($legs)->toHaveCount(2)
        ->and($legs[0])->toBe([
            'seq' => 1,
            'from_node_id' => 'CD-SCZ',
            'to_node_id' => 'CH-SCZ',
            'from_department' => 'santa_cruz',
            'to_department' => 'santa_cruz',
            'haulage_mode' => 'own_fleet',
            'carrier_id' => null,
        ])
        ->and($legs[1])->toBe([
            'seq' => 2,
            'from_node_id' => 'CH-SCZ',
            'to_node_id' => 'T-LP',
            'from_department' => 'santa_cruz',
            'to_department' => 'la_paz',
            'haulage_mode' => 'third_party',
            'carrier_id' => 'carrier-9',
        ]);
});

it('tercerizado con almacen de transportadora explicito: respeta el carrierHubNodeId recibido', function (): void {
    $planner = new RoutedItineraryPlanner(itineraryDirectory(
        departmentOf: ['CD-SCZ' => 'santa_cruz', 'CH-X' => 'cochabamba'],
    ));

    $legs = $planner->planLegs('CD-SCZ', null, 'la_paz', ['lat' => -16.5, 'lng' => -68.1], 'outsourced', 'carrier-1', 'CH-X');

    expect($legs)->toHaveCount(2)
        ->and($legs[0]['to_node_id'])->toBe('CH-X')
        ->and($legs[1]['from_node_id'])->toBe('CH-X')
        ->and($legs[1]['to_node_id'])->toBeNull()
        ->and($legs[1]['haulage_mode'])->toBe('third_party')
        ->and($legs[1]['carrier_id'])->toBe('carrier-1');
});

it('tercerizado sin almacen de transportadora: degrada a un tramo third_party directo', function (): void {
    $planner = new RoutedItineraryPlanner(itineraryDirectory(
        departmentOf: ['CD-SCZ' => 'santa_cruz'],
    ));

    $legs = $planner->planLegs('CD-SCZ', 'T-LP', 'la_paz', null, 'outsourced', 'carrier-7', null);

    expect($legs)->toHaveCount(1)
        ->and($legs[0]['from_node_id'])->toBe('CD-SCZ')
        ->and($legs[0]['to_node_id'])->toBe('T-LP')
        ->and($legs[0]['haulage_mode'])->toBe('third_party')
        ->and($legs[0]['carrier_id'])->toBe('carrier-7');
});

it('propia a domicilio via tienda (mismo depto): anade un tramo final tienda -> cliente', function (): void {
    $planner = new RoutedItineraryPlanner(itineraryDirectory(
        departmentOf: ['CD-SCZ' => 'santa_cruz', 'T-SCZ' => 'santa_cruz'],
        typeOf: ['T-SCZ' => 'store'],
    ));

    // Entrega a DOMICILIO (modalidad explícita) que se atiende desde una tienda: la sucursal hace la última milla.
    $legs = $planner->planLegs('CD-SCZ', 'T-SCZ', 'santa_cruz', ['lat' => -17.78, 'lng' => -63.18], 'own_fleet', null, null, 'home_delivery');

    expect($legs)->toHaveCount(2)
        ->and($legs[0])->toBe([
            'seq' => 1,
            'from_node_id' => 'CD-SCZ',
            'to_node_id' => 'T-SCZ',
            'from_department' => 'santa_cruz',
            'to_department' => 'santa_cruz',
            'haulage_mode' => 'own_fleet',
            'carrier_id' => null,
        ])
        ->and($legs[1])->toBe([
            'seq' => 2,
            'from_node_id' => 'T-SCZ',
            'to_node_id' => null,
            'from_department' => 'santa_cruz',
            'to_department' => 'santa_cruz',
            'haulage_mode' => 'own_fleet',
            'carrier_id' => null,
        ]);
});

it('propia a domicilio via tienda (interdepartamental): anade el tramo final tras pasar por el hub', function (): void {
    $planner = new RoutedItineraryPlanner(itineraryDirectory(
        departmentOf: ['CD-SCZ' => 'santa_cruz', 'CD-LP' => 'la_paz', 'T-LP' => 'la_paz'],
        hubOfDepartment: ['la_paz' => 'CD-LP'],
        typeOf: ['T-LP' => 'store'],
    ));

    $legs = $planner->planLegs('CD-SCZ', 'T-LP', 'la_paz', ['lat' => -16.5, 'lng' => -68.1], 'own_fleet', null, null, 'home_delivery');

    expect($legs)->toHaveCount(3)
        ->and($legs[2]['seq'])->toBe(3)
        ->and($legs[2]['from_node_id'])->toBe('T-LP')
        ->and($legs[2]['to_node_id'])->toBeNull()
        ->and($legs[2]['haulage_mode'])->toBe('own_fleet');
});

it('recojo en tienda (store_pickup) CON geo del cliente: NO anade tramo final tienda -> cliente', function (): void {
    $planner = new RoutedItineraryPlanner(itineraryDirectory(
        departmentOf: ['CD-SCZ' => 'santa_cruz', 'T-SCZ' => 'santa_cruz'],
        typeOf: ['T-SCZ' => 'store'],
    ));

    // BUG que corrige la OLA VII: un envío de RECOJO cuyo nodo destino es una tienda puede traer lat/lng del
    // cliente y aun así terminar en la tienda (el cliente retira). El gatillo es la MODALIDAD, no la geo: con
    // 'store_pickup' NO se añade el tramo final, aunque haya coordenadas.
    $legs = $planner->planLegs('CD-SCZ', 'T-SCZ', 'santa_cruz', ['lat' => -17.78, 'lng' => -63.18], 'own_fleet', null, null, 'store_pickup');

    expect($legs)->toHaveCount(1)
        ->and($legs[0]['to_node_id'])->toBe('T-SCZ');
});

it('recojo en tienda sin modalidad explicita (desconocida): degrada seguro sin tramo final', function (): void {
    $planner = new RoutedItineraryPlanner(itineraryDirectory(
        departmentOf: ['CD-SCZ' => 'santa_cruz', 'T-SCZ' => 'santa_cruz'],
        typeOf: ['T-SCZ' => 'store'],
    ));

    // Modalidad desconocida (default ''): comportamiento previo a la OLA VII, sin tramo final.
    $legs = $planner->planLegs('CD-SCZ', 'T-SCZ', 'santa_cruz', ['lat' => -17.78, 'lng' => -63.18], 'own_fleet', null, null);

    expect($legs)->toHaveCount(1)
        ->and($legs[0]['to_node_id'])->toBe('T-SCZ');
});

it('traspaso interno (transfer) a una tienda CON geo: NO anade tramo final tienda -> cliente', function (): void {
    $planner = new RoutedItineraryPlanner(itineraryDirectory(
        departmentOf: ['CD-SCZ' => 'santa_cruz', 'T-SCZ' => 'santa_cruz'],
        typeOf: ['T-SCZ' => 'store'],
    ));

    // Traspaso: la tienda recibe mercadería, no hay cliente que reciba en su domicilio.
    $legs = $planner->planLegs('CD-SCZ', 'T-SCZ', 'santa_cruz', ['lat' => -17.78, 'lng' => -63.18], 'own_fleet', null, null, 'transfer');

    expect($legs)->toHaveCount(1)
        ->and($legs[0]['to_node_id'])->toBe('T-SCZ');
});

it('entrega a domicilio directa (sin nodo final): no se duplica el tramo al cliente', function (): void {
    $planner = new RoutedItineraryPlanner(itineraryDirectory(
        departmentOf: ['T-SCZ' => 'santa_cruz'],
        typeOf: ['T-SCZ' => 'store'],
    ));

    // La tienda entrega directo al cliente: el único tramo ya acaba en el cliente (finalNodeId null).
    $legs = $planner->planLegs('T-SCZ', null, 'santa_cruz', ['lat' => -17.78, 'lng' => -63.18], 'own_fleet', null, null, 'home_delivery');

    expect($legs)->toHaveCount(1)
        ->and($legs[0]['to_node_id'])->toBeNull();
});

it('no regresion CD -> cliente a domicilio (destino no es tienda): un solo tramo al cliente', function (): void {
    $planner = new RoutedItineraryPlanner(itineraryDirectory(
        departmentOf: ['CD-SCZ' => 'santa_cruz', 'CD-OTRO' => 'santa_cruz'],
        typeOf: ['CD-OTRO' => 'distribution_center'],
    ));

    // Domicilio pero el nodo final es un CD (no una tienda): no aplica la última milla de sucursal.
    $legs = $planner->planLegs('CD-SCZ', 'CD-OTRO', 'santa_cruz', ['lat' => -17.78, 'lng' => -63.18], 'own_fleet', null, null, 'home_delivery');

    expect($legs)->toHaveCount(1)
        ->and($legs[0]['to_node_id'])->toBe('CD-OTRO');
});
