<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Model;

use DateTimeImmutable;
use Logistics\Shared\Domain\Aggregate\AggregateRoot;
use Logistics\Warehouse\Domain\Event\StockTransferred;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\ValueObject\StockTransferId;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

/**
 * Transferencia de stock entre ubicaciones (W-004/W-089): la cabecera auditable de un traspaso origen→destino
 * (inter-bin o inter-nodo). Es también la clave de IDEMPOTENCIA del traspaso: un `transfer_ref` = una
 * transferencia. El doble asiento en el ledger (salida en el origen, entrada en el destino) lo escribe el
 * handler en la misma transacción; este agregado graba el hecho `StockTransferred`.
 */
final class StockTransfer extends AggregateRoot
{
    private function __construct(
        private readonly StockTransferId $id,
        private readonly string $transferRef,
        private readonly WarehouseLocationId $originLocationId,
        private readonly string $originNodeId,
        private readonly WarehouseLocationId $destinationLocationId,
        private readonly string $destinationNodeId,
        private readonly string $sku,
        private readonly ?string $lot,
        private readonly ?string $serial,
        private readonly int $quantity,
        private readonly ?string $actorId,
        private readonly ?string $actorType,
        private readonly DateTimeImmutable $occurredAt,
    ) {}

    /**
     * Registra una transferencia y graba `StockTransferred`. Exige referencia, cantidad positiva y que origen
     * y destino no sean la MISMA ubicación (un traspaso a sí misma no mueve nada).
     */
    public static function record(
        StockTransferId $id,
        string $transferRef,
        WarehouseLocationId $originLocationId,
        string $originNodeId,
        WarehouseLocationId $destinationLocationId,
        string $destinationNodeId,
        string $sku,
        ?string $lot,
        ?string $serial,
        int $quantity,
        ?string $actorId,
        ?string $actorType,
        DateTimeImmutable $occurredAt,
    ): self {
        $transferRef = trim($transferRef);
        if ($transferRef === '') {
            throw WarehouseException::because('La transferencia requiere una referencia (transfer_ref).');
        }
        if ($quantity <= 0) {
            throw WarehouseException::because("La cantidad a transferir debe ser positiva: {$quantity}.");
        }
        if ($originLocationId->equals($destinationLocationId)) {
            throw WarehouseException::because('El origen y el destino de la transferencia no pueden ser la misma ubicación.');
        }

        $transfer = new self(
            $id,
            $transferRef,
            $originLocationId,
            trim($originNodeId),
            $destinationLocationId,
            trim($destinationNodeId),
            trim($sku),
            $lot,
            $serial,
            $quantity,
            $actorId,
            $actorType,
            $occurredAt,
        );

        $transfer->recordEvent(new StockTransferred(
            $id->toString(),
            $transferRef,
            $originLocationId->toString(),
            $transfer->originNodeId,
            $destinationLocationId->toString(),
            $transfer->destinationNodeId,
            $transfer->sku,
            $lot,
            $serial,
            $quantity,
        ));

        return $transfer;
    }

    public function id(): StockTransferId
    {
        return $this->id;
    }

    public function transferRef(): string
    {
        return $this->transferRef;
    }

    public function originLocationId(): WarehouseLocationId
    {
        return $this->originLocationId;
    }

    public function originNodeId(): string
    {
        return $this->originNodeId;
    }

    public function destinationLocationId(): WarehouseLocationId
    {
        return $this->destinationLocationId;
    }

    public function destinationNodeId(): string
    {
        return $this->destinationNodeId;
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

    public function actorId(): ?string
    {
        return $this->actorId;
    }

    public function actorType(): ?string
    {
        return $this->actorType;
    }

    public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }
}
