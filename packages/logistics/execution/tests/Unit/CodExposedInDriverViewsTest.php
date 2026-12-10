<?php

declare(strict_types=1);

use Logistics\Execution\Application\ReadModel\DeliveryView;
use Logistics\Execution\Application\ReadModel\DriverRouteView;
use Logistics\Execution\Application\ReadModel\RouteStopView;
use Logistics\Execution\Domain\Model\RouteStop;
use Logistics\Execution\Domain\ValueObject\RouteStopId;

// El COD adeudado por el envío (monto en centavos + moneda) se expone en la parada de la ruta y en la
// entrega, para que el POD de la app autocomplete el cobro. La fuente de verdad vive en shipments; aquí
// se verifica solo el cableado constructor → toArray y la tolerancia a ausencia (null).

const COD_SHIPMENT = 'ship-cod-1';

function codStop(): RouteStop
{
    return RouteStop::plan(
        RouteStopId::generate(),
        COD_SHIPMENT,
        1,
        'ORD-COD',
        'Cliente COD',
        'Calle 9',
    );
}

it('RouteStopView expone el COD adeudado en toArray cuando se enriquece', function (): void {
    $withCod = RouteStopView::fromStop(codStop(), codAmountCents: 15000, codCurrency: 'BOB');
    $withoutCod = RouteStopView::fromStop(codStop());

    expect($withCod->toArray()['cod_amount_cents'])->toBe(15000)
        ->and($withCod->toArray()['cod_currency'])->toBe('BOB')
        ->and($withoutCod->toArray()['cod_amount_cents'])->toBeNull()
        ->and($withoutCod->toArray()['cod_currency'])->toBeNull();
});

it('DriverRouteView::enrichStop traslada el COD del mapa de enriquecimiento a la parada', function (): void {
    $view = DriverRouteView::enrichStop(codStop(), [
        COD_SHIPMENT => [
            'customer_phone' => null,
            'address_reference' => null,
            'items' => [],
            'unit_ids' => [],
            'cod_amount_cents' => 20000,
            'cod_currency' => 'BOB',
        ],
    ]);

    expect($view->toArray()['cod_amount_cents'])->toBe(20000)
        ->and($view->toArray()['cod_currency'])->toBe('BOB');
});

it('DeliveryView expone el COD adeudado en toArray; null por defecto', function (): void {
    $withCod = new DeliveryView(
        id: 'del-1',
        shipmentId: COD_SHIPMENT,
        vehicleId: 'veh-1',
        status: 'LOADED',
        podConfirmation: null,
        podPhotoUrl: null,
        podPhotoPath: null,
        failureReason: null,
        scans: [],
        codAmountCents: 15000,
        codCurrency: 'BOB',
    );

    $withoutCod = new DeliveryView(
        id: 'del-2',
        shipmentId: COD_SHIPMENT,
        vehicleId: 'veh-1',
        status: 'LOADED',
        podConfirmation: null,
        podPhotoUrl: null,
        podPhotoPath: null,
        failureReason: null,
        scans: [],
    );

    expect($withCod->toArray()['cod_amount_cents'])->toBe(15000)
        ->and($withCod->toArray()['cod_currency'])->toBe('BOB')
        ->and($withoutCod->toArray()['cod_amount_cents'])->toBeNull()
        ->and($withoutCod->toArray()['cod_currency'])->toBeNull();
});
