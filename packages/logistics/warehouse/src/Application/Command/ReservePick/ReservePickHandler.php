<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\ReservePick;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;
use Logistics\Shared\Domain\Clock\Clock;
use Logistics\Warehouse\Domain\Contract\LocationStockRepository;
use Logistics\Warehouse\Domain\Contract\PickReservationRepository;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Model\PickReservation;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

/**
 * Reserva cantidad de un SKU en una ubicación para un pick, persiste el saldo y publica los eventos al
 * outbox. No asienta movimiento en el ledger: reservar no cambia la cantidad vigente (la mercadería sigue en
 * el estante), solo la compromete. El producto debe estar ubicado ahí.
 *
 * Modo IDENTIFICABLE (con `pickRef`, W-002/W-088): idempotente por `pickRef` —si ya existe una reserva viva
 * con esa referencia, es un no-op; si existe pero ya se resolvió, es un conflicto— y crea el agregado
 * `PickReservation` contra la fila de inventario concreta (lote/serie incluidos), con su TTL y su actor. El
 * contador `reserved` se mantiene consistente porque la reserva pasa SIEMPRE también por LocationStock.
 *
 * Modo LEGADO (sin `pickRef`): mueve sólo el contador agregado, como el endpoint actual.
 *
 * @implements CommandHandler<ReservePick>
 */
final readonly class ReservePickHandler implements CommandHandler
{
    /**
     * TTL por defecto de una reserva identificable, en segundos (2 horas). Decisión de negocio: ventana
     * amplia para completar un pick sin que una reserva abandonada retenga el disponible indefinidamente. El
     * endpoint puede sobreescribirlo por comando (`ttlSeconds`) y el coordinador puede sourcearlo de settings.
     */
    private const int DEFAULT_TTL_SECONDS = 7200;

    public function __construct(
        private LocationStockRepository $stock,
        private PickReservationRepository $reservations,
        private RecordDomainEvents $recordEvents,
        private Clock $clock,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof ReservePick);

        $locationId = WarehouseLocationId::fromString($command->locationId);
        $sku = trim($command->sku);

        // Idempotencia por pick_ref (modo identificable): un reintento del mismo pick no vuelve a reservar.
        if ($command->pickRef !== null) {
            $existing = $this->reservations->findByPickRef($command->pickRef);
            if ($existing !== null) {
                if ($existing->isActive()) {
                    return; // ya reservado con este pick_ref: no-op idempotente.
                }
                throw WarehouseException::because(
                    "El pick {$command->pickRef} ya fue resuelto ({$existing->status()->value}); no se puede volver a reservar.",
                );
            }
        }

        $stock = $this->stock->findByLocationSkuLotSerial($locationId, $sku, $command->lot, $command->serial);
        if ($stock === null) {
            throw WarehouseException::because("El producto {$command->sku} no está ubicado en esa ubicación; ubicalo primero.");
        }

        $stock->reserve($command->quantity);

        $this->stock->save($stock);
        $this->recordEvents->record($stock->releaseEvents(), 'warehouse.location_stock');

        if ($command->pickRef === null) {
            return; // modo legado: sólo el contador.
        }

        $now = $this->clock->now();
        $ttl = $command->ttlSeconds !== null && $command->ttlSeconds > 0 ? $command->ttlSeconds : self::DEFAULT_TTL_SECONDS;
        $expiresAt = $now->modify("+{$ttl} seconds");

        $reservation = PickReservation::open(
            $this->reservations->nextIdentity(),
            $stock->nodeId(),
            $locationId,
            $stock->id(),
            $sku,
            $stock->lot(),
            $stock->serial(),
            $command->quantity,
            $command->pickRef,
            $command->orderRef,
            $expiresAt,
            $command->actorId,
            $command->actorType,
            $now,
        );

        $this->reservations->save($reservation);
        $this->recordEvents->record($reservation->releaseEvents(), 'warehouse.pick_reservation');
    }
}
