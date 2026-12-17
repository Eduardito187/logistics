<?php

declare(strict_types=1);

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Warehouse\Application\Command\ConfirmWarehouseLiquidation\ConfirmWarehouseLiquidation;
use Logistics\Warehouse\Application\Command\ConfirmWarehouseLiquidation\ConfirmWarehouseLiquidationHandler;
use Logistics\Warehouse\Domain\Contract\WarehouseLiquidationRepository;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Model\WarehouseLiquidation;
use Logistics\Warehouse\Domain\ValueObject\LiquidationStatus;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLiquidationId;

// valuationClock() y valuationOutbox() viven en ValuationHandlersTest; valReentry()/VAL_NODE en
// ValuedReentryAndLiquidationTest (mismo proceso Pest).

/**
 * Repo de liquidaciones en memoria que devuelve una liquidación preexistente y captura el save.
 *
 * @return WarehouseLiquidationRepository&object{saved: ?WarehouseLiquidation}
 */
function confirmLiquidationRepo(?WarehouseLiquidation $existing): WarehouseLiquidationRepository
{
    return new class($existing) implements WarehouseLiquidationRepository
    {
        public ?WarehouseLiquidation $saved = null;

        public function __construct(private ?WarehouseLiquidation $existing) {}

        public function nextIdentity(): WarehouseLiquidationId
        {
            return WarehouseLiquidationId::generate();
        }

        public function save(WarehouseLiquidation $liquidation): void
        {
            $this->saved = $liquidation;
        }

        public function findById(WarehouseLiquidationId $id): ?WarehouseLiquidation
        {
            return $this->existing;
        }

        public function referenceExists(string $nodeId, string $reference): bool
        {
            return false;
        }
    };
}

it('ConfirmWarehouseLiquidation cierra una liquidación abierta y publica el evento', function (): void {
    $liquidation = WarehouseLiquidation::consume(
        WarehouseLiquidationId::generate(),
        VAL_NODE,
        'LIQ-2026-12',
        '2026-12-01',
        '2026-12-31',
        [valReentry(20000, 5000)],
        new DateTimeImmutable('2026-12-31T23:59:59+00:00'),
    );
    $liquidation->releaseEvents();

    $repo = confirmLiquidationRepo($liquidation);
    $outbox = valuationOutbox();
    $handler = new ConfirmWarehouseLiquidationHandler(
        $repo,
        new RecordDomainEvents($outbox, valuationClock()),
        valuationClock(),
    );

    $handler->handle(new ConfirmWarehouseLiquidation($liquidation->id()->toString()));

    expect($repo->saved?->status())->toBe(LiquidationStatus::Confirmed)
        ->and($outbox->messages)->toHaveCount(1)
        ->and($outbox->messages[0]->eventName())->toBe('warehouse.liquidation_confirmed');
});

it('ConfirmWarehouseLiquidation rechaza una liquidación inexistente', function (): void {
    $repo = confirmLiquidationRepo(null);
    $handler = new ConfirmWarehouseLiquidationHandler(
        $repo,
        new RecordDomainEvents(valuationOutbox(), valuationClock()),
        valuationClock(),
    );

    expect(fn () => $handler->handle(new ConfirmWarehouseLiquidation('0190a0b0-0000-7000-8000-00000000ffff')))
        ->toThrow(WarehouseException::class);
});
