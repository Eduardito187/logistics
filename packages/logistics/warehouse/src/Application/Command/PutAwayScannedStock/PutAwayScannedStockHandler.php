<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\PutAwayScannedStock;

use DateTimeImmutable;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;
use Logistics\Shared\Domain\Clock\Clock;
use Logistics\Warehouse\Application\Service\BinCapacityChecker;
use Logistics\Warehouse\Domain\Contract\LocationStockRepository;
use Logistics\Warehouse\Domain\Contract\WarehouseQueryStore;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Model\LocationStock;
use Logistics\Warehouse\Domain\Model\ProductBarcode;
use Logistics\Warehouse\Domain\ValueObject\StockMovement;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

/**
 * Put-away por escaneo del código de fábrica (F10.1): resuelve el código de barras a su SKU y suma la
 * cantidad recibida en la ubicación destino. Es el equivalente de "recepción en ubicación" que hoy no
 * existía (solo había pick negativo y la ubicación inicial del producto).
 *
 * Si el SKU ya está ubicado ahí, ajusta su cantidad (`adjust`, delta positivo); si no, lo ubica por primera
 * vez (`locate`) con la cantidad recibida. En ambos casos graba el asiento del ledger con motivo `put_away`
 * y publica los eventos al outbox.
 *
 * @implements CommandHandler<PutAwayScannedStock>
 */
final readonly class PutAwayScannedStockHandler implements CommandHandler
{
    /** Motivo del asiento del ledger para un put-away (el ledger distingue el origen del movimiento). */
    private const string REASON = 'put_away';

    public function __construct(
        private LocationStockRepository $stock,
        private WarehouseQueryStore $store,
        private BinCapacityChecker $capacity,
        private RecordDomainEvents $recordEvents,
        private Clock $clock,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof PutAwayScannedStock);

        if ($command->quantity <= 0) {
            throw WarehouseException::because("La cantidad a ubicar debe ser positiva: {$command->quantity}.");
        }

        // El código escaneado se normaliza igual que en el dominio para no depender de la caja de lo leído.
        $sku = $this->store->resolveBarcode(ProductBarcode::normalizeBarcode($command->barcode));
        if ($sku === null) {
            throw WarehouseException::because(
                "El código de barras {$command->barcode} no corresponde a ningún producto conocido.",
            );
        }

        $reason = $command->reason !== null ? trim($command->reason) : '';
        if ($reason === '') {
            $reason = self::REASON;
        }

        $locationId = WarehouseLocationId::fromString($command->locationId);

        // Invariante de capacidad del bin (W-005/W-078): el put-away suma, así que no puede sobre-llenar.
        $this->capacity->assertCanAdd($command->locationId, $sku, $command->quantity, trim($command->nodeId));

        $expiresAt = $this->parseExpiresAt($command->expiresAt);
        $stock = $this->stock->findByLocationSkuLotSerial($locationId, $sku, $command->lot, $command->serial);

        if ($stock !== null) {
            $stock->adjust($command->quantity, $reason);
        } else {
            // El SKU (en ese lote/serie) no estaba ubicado ahí todavía: el put-away lo ubica con la cantidad.
            $stock = LocationStock::locate(
                $this->stock->nextIdentity(),
                $locationId,
                trim($command->nodeId),
                $sku,
                $command->quantity,
                $command->lot,
                $command->serial,
                $expiresAt,
            );
        }

        $this->stock->save($stock);
        $this->stock->appendMovement(new StockMovement(
            $stock->id(),
            $locationId,
            $stock->nodeId(),
            $sku,
            $command->quantity,
            $reason,
            $this->clock->now(),
            $stock->lot(),
            $stock->serial(),
            $stock->expiresAt(),
        ));

        $this->recordEvents->record($stock->releaseEvents(), 'warehouse.location_stock');
    }

    /**
     * Interpreta la fecha de vencimiento opcional (ISO `Y-m-d`) como instante inmutable, o null si no vino.
     */
    private function parseExpiresAt(?string $value): ?DateTimeImmutable
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', trim($value));
        if ($parsed === false) {
            throw WarehouseException::because("La fecha de vencimiento del lote no es válida (se espera Y-m-d): {$value}.");
        }

        return $parsed;
    }
}
