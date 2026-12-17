<?php

declare(strict_types=1);

use Logistics\Inventory\Domain\ValueObject\LotId;
use Logistics\Inventory\Domain\ValueObject\MovementType;
use Logistics\Inventory\Domain\ValueObject\StockMovement;
use Logistics\Shared\Domain\ValueObject\Ownership;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Cobertura pura (sin BD) del asiento del ledger de inventario StockMovement: un value object inmutable
 * que solo transporta los datos de un movimiento ya ejecutado. La fecha lleva desplazamiento +00:00.
 */
it('construye un asiento del ledger de stock propio', function (): void {
    $lotId = LotId::generate();
    $occurredAt = new DateTimeImmutable('2026-04-05T15:00:00+00:00');

    $movement = new StockMovement(
        lotId: $lotId,
        warehouseId: 'CD-LPZ',
        sku: 'SKU-001',
        ownership: Ownership::dismacOwned(),
        type: MovementType::Received,
        quantity: 12,
        reference: 'GR-9001',
        relatedWarehouseId: null,
        occurredAt: $occurredAt,
    );

    expect($movement->lotId)->toBe($lotId)
        ->and($movement->warehouseId)->toBe('CD-LPZ')
        ->and($movement->sku)->toBe('SKU-001')
        ->and($movement->ownership->isOwned())->toBeTrue()
        ->and($movement->type)->toBe(MovementType::Received)
        ->and($movement->quantity)->toBe(12)
        ->and($movement->reference)->toBe('GR-9001')
        ->and($movement->relatedWarehouseId)->toBeNull()
        ->and($movement->occurredAt)->toBe($occurredAt);
});

it('construye un asiento de transferencia de stock de marketplace', function (): void {
    $movement = new StockMovement(
        lotId: LotId::generate(),
        warehouseId: 'CD-LPZ',
        sku: 'SKU-002',
        ownership: Ownership::sellerFbd(Uuid::generate(), 'SELLER-SKU-002'),
        type: MovementType::Transferred,
        quantity: 3,
        reference: null,
        relatedWarehouseId: 'CD-SCZ',
        occurredAt: new DateTimeImmutable('2026-04-06T09:00:00+00:00'),
    );

    expect($movement->ownership->isMarketplace())->toBeTrue()
        ->and($movement->type)->toBe(MovementType::Transferred)
        ->and($movement->relatedWarehouseId)->toBe('CD-SCZ');
});
