<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Logistics\Labels\Application\Contract\MissingLabelOrdersReader;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Shipments\Infrastructure\Persistence\Eloquent\ShipmentRecord;

/**
 * Barrido regularizador de etiquetas: encuentra los pedidos ACTIVOS autorizados (con entrega en curso / en
 * ruta) y SIN etiquetas, y el comando `logistics:labels:emit-sweep` dispara su emisión (idempotente). Red de
 * seguridad del reactor en tiempo real. Contra logistics_test.
 */
beforeEach(function (): void {
    $this->withoutMiddleware();
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/** Siembra un envío con una entrega en el estado dado. */
function emlsShipmentWithDelivery(string $orderRef, string $shipmentStatus, string $deliveryStatus): ShipmentRecord
{
    $shipment = ShipmentRecord::factory()->create([
        'external_id' => $orderRef,
        'order_reference' => $orderRef,
        'status' => $shipmentStatus,
    ]);

    DB::table('execution_deliveries')->insert([
        'id' => Uuid::generate()->value,
        'shipment_id' => $shipment->id,
        'status' => $deliveryStatus,
        'fulfillment_mode' => 'owned',
        'closed_with_shortage' => false,
    ]);

    return $shipment;
}

function emlsReader(): MissingLabelOrdersReader
{
    return app(MissingLabelOrdersReader::class);
}

it('encuentra un pedido activo con entrega en curso y sin etiquetas', function (): void {
    emlsShipmentWithDelivery('SWEEP-01', 'PLANNED', 'LOADED');

    expect(emlsReader()->ordersNeedingLabels(0))->toContain('SWEEP-01');
});

it('NO lo incluye si el pedido ya tiene etiquetas emitidas', function (): void {
    emlsShipmentWithDelivery('SWEEP-02', 'PLANNED', 'LOADED');
    DB::table('labels_emitted')->insert([
        'id' => Uuid::generate()->value,
        'order_id' => 'SWEEP-02',
        'label_id' => Uuid::generate()->value,
        'key_id' => 0,
        'zpl' => '^XA^XZ',
        'signed_json' => '{}',
        'created_at' => now(),
    ]);

    expect(emlsReader()->ordersNeedingLabels(0))->not->toContain('SWEEP-02');
});

it('NO lo incluye si el envío está en estado terminal (ya entregado)', function (): void {
    emlsShipmentWithDelivery('SWEEP-03', 'DELIVERED', 'DELIVERED');

    expect(emlsReader()->ordersNeedingLabels(0))->not->toContain('SWEEP-03');
});

it('NO lo incluye si la entrega ya está cerrada (DELIVERED) aunque el envío siga activo', function (): void {
    emlsShipmentWithDelivery('SWEEP-04', 'PLANNED', 'DELIVERED');

    expect(emlsReader()->ordersNeedingLabels(0))->not->toContain('SWEEP-04');
});

it('el comando en simulación reporta el pedido sin emitir', function (): void {
    emlsShipmentWithDelivery('SWEEP-05', 'PLANNED', 'LOADED');

    $this->artisan('logistics:labels:emit-sweep')
        ->assertSuccessful();

    expect(DB::table('labels_emitted')->where('order_id', 'SWEEP-05')->count())->toBe(0);
});

it('el comando con --force corre sin romper para un pedido sin líneas (no-op idempotente)', function (): void {
    emlsShipmentWithDelivery('SWEEP-06', 'PLANNED', 'LOADED');

    // Sin líneas/origen autorizados, EmitOrderLabels no emite nada pero el barrido termina OK (idempotente).
    $this->artisan('logistics:labels:emit-sweep --force')
        ->assertSuccessful();
});
