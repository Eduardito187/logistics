<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Model;

use DateTimeImmutable;
use Logistics\Shared\Domain\Aggregate\AggregateRoot;
use Logistics\Warehouse\Domain\Event\PickReservationOpened;
use Logistics\Warehouse\Domain\Event\PickReservationResolved;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\ValueObject\LocationStockId;
use Logistics\Warehouse\Domain\ValueObject\PickReservationId;
use Logistics\Warehouse\Domain\ValueObject\PickReservationStatus;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

/**
 * Reserva de picking IDENTIFICABLE (W-002/W-088 · W-019/W-020/W-021).
 *
 * A diferencia del simple contador `reserved` del inventario por ubicación —anónimo, no idempotente, sin
 * vencimiento— esta reserva es un hecho de primera clase: nace a nombre de un `pick_ref` (clave de
 * idempotencia) y de un `order_ref` opcional (cierre del ciclo con shipments/execution), apunta al inventario
 * CONCRETO que compromete (`locationStockId`, que captura también el lote/serie), y lleva un vencimiento
 * (`expiresAt`, TTL) para que el barrido libere el disponible de reservas abandonadas.
 *
 * Ciclo de vida: Active → (Confirmed | Released | Expired). Los tres desenlaces son terminales. La
 * consistencia del contador `reserved` del inventario la mantiene el handler: toda transición de la reserva
 * va acompañada de la operación correspondiente sobre el agregado LocationStock, en la misma transacción.
 */
final class PickReservation extends AggregateRoot
{
    private function __construct(
        private readonly PickReservationId $id,
        private readonly string $nodeId,
        private readonly WarehouseLocationId $locationId,
        private readonly LocationStockId $locationStockId,
        private readonly string $sku,
        private readonly ?string $lot,
        private readonly ?string $serial,
        private readonly int $quantity,
        private readonly string $pickRef,
        private readonly ?string $orderRef,
        private PickReservationStatus $status,
        private readonly ?DateTimeImmutable $expiresAt,
        private readonly ?string $actorId,
        private readonly ?string $actorType,
        private readonly DateTimeImmutable $createdAt,
        private ?DateTimeImmutable $resolvedAt = null,
    ) {}

    /**
     * Abre una reserva nueva, activa, y graba `PickReservationOpened`. El `pick_ref` no puede estar vacío
     * (es la clave de idempotencia) y la cantidad debe ser positiva.
     */
    public static function open(
        PickReservationId $id,
        string $nodeId,
        WarehouseLocationId $locationId,
        LocationStockId $locationStockId,
        string $sku,
        ?string $lot,
        ?string $serial,
        int $quantity,
        string $pickRef,
        ?string $orderRef,
        ?DateTimeImmutable $expiresAt,
        ?string $actorId,
        ?string $actorType,
        DateTimeImmutable $createdAt,
    ): self {
        $pickRef = trim($pickRef);
        if ($pickRef === '') {
            throw WarehouseException::because('La reserva de pick requiere una referencia (pick_ref).');
        }
        if ($quantity <= 0) {
            throw WarehouseException::because("La cantidad reservada debe ser positiva: {$quantity}.");
        }

        $reservation = new self(
            $id,
            trim($nodeId),
            $locationId,
            $locationStockId,
            trim($sku),
            $lot,
            $serial,
            $quantity,
            $pickRef,
            $orderRef !== null && trim($orderRef) !== '' ? trim($orderRef) : null,
            PickReservationStatus::Active,
            $expiresAt,
            $actorId,
            $actorType,
            $createdAt,
        );

        $reservation->recordEvent(new PickReservationOpened(
            $id->toString(),
            $reservation->nodeId,
            $locationId->toString(),
            $locationStockId->toString(),
            $reservation->sku,
            $quantity,
            $pickRef,
            $reservation->orderRef,
            $lot,
            $serial,
            $expiresAt?->format(DATE_ATOM),
        ));

        return $reservation;
    }

    /**
     * Reconstituye la reserva desde persistencia, sin grabar eventos (ya ocurrieron).
     */
    public static function reconstitute(
        PickReservationId $id,
        string $nodeId,
        WarehouseLocationId $locationId,
        LocationStockId $locationStockId,
        string $sku,
        ?string $lot,
        ?string $serial,
        int $quantity,
        string $pickRef,
        ?string $orderRef,
        PickReservationStatus $status,
        ?DateTimeImmutable $expiresAt,
        ?string $actorId,
        ?string $actorType,
        DateTimeImmutable $createdAt,
        ?DateTimeImmutable $resolvedAt,
    ): self {
        return new self(
            $id,
            $nodeId,
            $locationId,
            $locationStockId,
            $sku,
            $lot,
            $serial,
            $quantity,
            $pickRef,
            $orderRef,
            $status,
            $expiresAt,
            $actorId,
            $actorType,
            $createdAt,
            $resolvedAt,
        );
    }

    /**
     * Confirma la reserva: el pick salió del estante. Sólo desde Active. Graba `PickReservationResolved`.
     */
    public function confirm(DateTimeImmutable $at): void
    {
        $this->resolve(PickReservationStatus::Confirmed, 'confirmed', $at);
    }

    /**
     * Libera la reserva sin confirmar (pick cancelado/reprogramado). Sólo desde Active.
     */
    public function release(DateTimeImmutable $at): void
    {
        $this->resolve(PickReservationStatus::Released, 'released', $at);
    }

    /**
     * Expira la reserva por vencimiento del TTL (barrido). Sólo desde Active.
     */
    public function expire(DateTimeImmutable $at): void
    {
        $this->resolve(PickReservationStatus::Expired, 'expired', $at);
    }

    /**
     * ¿Venció ya el TTL respecto al instante dado? (sin vencimiento = nunca vence).
     */
    public function isExpiredAt(DateTimeImmutable $now): bool
    {
        return $this->expiresAt !== null && $this->expiresAt <= $now;
    }

    public function isActive(): bool
    {
        return $this->status->isActive();
    }

    public function id(): PickReservationId
    {
        return $this->id;
    }

    public function nodeId(): string
    {
        return $this->nodeId;
    }

    public function locationId(): WarehouseLocationId
    {
        return $this->locationId;
    }

    public function locationStockId(): LocationStockId
    {
        return $this->locationStockId;
    }

    public function sku(): string
    {
        return $this->sku;
    }

    public function lot(): ?string
    {
        return $this->lot;
    }

    public function serial(): ?string
    {
        return $this->serial;
    }

    public function quantity(): int
    {
        return $this->quantity;
    }

    public function pickRef(): string
    {
        return $this->pickRef;
    }

    public function orderRef(): ?string
    {
        return $this->orderRef;
    }

    public function status(): PickReservationStatus
    {
        return $this->status;
    }

    public function expiresAt(): ?DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function actorId(): ?string
    {
        return $this->actorId;
    }

    public function actorType(): ?string
    {
        return $this->actorType;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function resolvedAt(): ?DateTimeImmutable
    {
        return $this->resolvedAt;
    }

    /**
     * Transición terminal común (confirmar/liberar/expirar): valida que la reserva siga activa, fija el nuevo
     * estado y la fecha de resolución, y graba el hecho con su desenlace.
     */
    private function resolve(PickReservationStatus $status, string $resolution, DateTimeImmutable $at): void
    {
        if (!$this->status->isActive()) {
            throw WarehouseException::because(
                "La reserva {$this->pickRef} ya está {$this->status->value}: no admite {$resolution}.",
            );
        }

        $this->status = $status;
        $this->resolvedAt = $at;
        $this->recordEvent(new PickReservationResolved(
            $this->id->toString(),
            $this->nodeId,
            $this->locationId->toString(),
            $this->sku,
            $this->quantity,
            $this->pickRef,
            $this->orderRef,
            $resolution,
        ));
    }
}
