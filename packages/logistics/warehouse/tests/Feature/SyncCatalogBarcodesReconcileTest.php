<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Outbox\Domain\ValueObject\OutboxMessageId;
use Logistics\Outbox\Domain\ValueObject\OutboxStatus;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Warehouse\Infrastructure\Dispatch\SyncCatalogBarcodesDispatcher;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseProductBarcodeRecord;

// Código del producto que permanece vigente a lo largo del escenario (W-073).
const SYNC_BARCODES_KEPT_GTIN = '7890000000002';

/**
 * Reconciliación del mapeo código→SKU del catálogo (W-073). Verifica contra la base que, al publicar el
 * catálogo el juego vigente de códigos de un producto, el dispatcher:
 *   - da de alta los códigos nuevos y conserva los que siguen,
 *   - RETIRA los que ya no vienen (antes quedaban resolviendo a un SKU viejo),
 *   - no toca los códigos de OTROS productos.
 * Resuelve el dispatcher del contenedor para ejercitar el reconciliador real (DB) + el CommandBus real.
 * Corre contra logistics_test; skip sin PostgreSQL.
 */
beforeEach(function (): void {
    // Sin preparación común: solo se usa el encadenamiento ->skip() para saltar sin PostgreSQL.
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/**
 * Mensaje de outbox Pending con el nombre de evento y el payload dados.
 *
 * @param array<string, mixed> $payload
 */
function reconcileCatalogMessage(array $payload): OutboxMessage
{
    $now = new DateTimeImmutable('2026-12-10T10:00:00+00:00');

    return OutboxMessage::restore(
        OutboxMessageId::generate(),
        Uuid::generate(),
        'catalog.product',
        Uuid::generate()->value,
        'catalog.product_barcodes_changed',
        $payload,
        OutboxStatus::Pending,
        0,
        $now,
        $now,
        null,
        null,
    );
}

it('retira los códigos obsoletos del producto y conserva el resto y los ajenos', function (): void {
    // Código obsoleto del producto (su SKU está en el payload, el código no) → debe retirarse.
    WarehouseProductBarcodeRecord::factory()->mapping('7890000000001', 'DIS-1')->create();
    // Código del producto que sigue vigente → debe conservarse.
    WarehouseProductBarcodeRecord::factory()->mapping(SYNC_BARCODES_KEPT_GTIN, 'DIS-1')->create();
    // Código de OTRO producto → no debe tocarse.
    WarehouseProductBarcodeRecord::factory()->mapping('7899999999999', 'OTHER-SKU')->create();

    $dispatcher = app(SyncCatalogBarcodesDispatcher::class);
    $dispatcher->dispatch(reconcileCatalogMessage([
        'canonical_sku' => 'DIS-1',
        'barcodes' => [
            ['gtin' => SYNC_BARCODES_KEPT_GTIN, 'sku' => 'DIS-1'],
            ['gtin' => '7890000000003', 'sku' => 'DIS-1'],
        ],
    ]));

    // El obsoleto se fue.
    expect(DB::table('warehouse_product_barcodes')->where('barcode', '7890000000001')->exists())->toBeFalse();
    // El nuevo quedó mapeado al SKU correcto.
    expect(DB::table('warehouse_product_barcodes')->where('barcode', '7890000000003')->where('sku', 'DIS-1')->exists())->toBeTrue();
    // El vigente sigue.
    expect(DB::table('warehouse_product_barcodes')->where('barcode', SYNC_BARCODES_KEPT_GTIN)->exists())->toBeTrue();
    // El de otro producto no se tocó.
    expect(DB::table('warehouse_product_barcodes')->where('barcode', '7899999999999')->exists())->toBeTrue();
});
