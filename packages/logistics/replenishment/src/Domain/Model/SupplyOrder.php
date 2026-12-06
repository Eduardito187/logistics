<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Domain\Model;

use Logistics\Replenishment\Domain\Event\SupplyOrderApproved;
use Logistics\Replenishment\Domain\Event\SupplyOrderCancelled;
use Logistics\Replenishment\Domain\Event\SupplyOrderCreated;
use Logistics\Replenishment\Domain\Event\SupplyOrderInTransit;
use Logistics\Replenishment\Domain\Event\SupplyOrderReceived;
use Logistics\Replenishment\Domain\Exception\ReplenishmentException;
use Logistics\Replenishment\Domain\ValueObject\SupplyLine;
use Logistics\Replenishment\Domain\ValueObject\SupplyOrderId;
use Logistics\Replenishment\Domain\ValueObject\SupplyOrderStatus;
use Logistics\Shared\Domain\Aggregate\AggregateRoot;

/**
 * Orden de abastecimiento/reposición de primera clase (CD↔tienda, tienda↔tienda).
 *
 * Frontera de consistencia: la cabecera (referencia humana, nodo origen, nodo destino, estado) y su
 * colección embebida de líneas (value objects {@see SupplyLine} {sku, quantity}) persistida como JSONB en
 * la misma fila, no en tabla aparte. La referencia (`REP-000123`) la genera el repositorio; el agregado
 * nunca la deriva del UUID.
 *
 * Camino: draft → approved (emite el evento PIN {@see SupplyOrderApproved} que shipments consume por
 * outbox para crear el envío Transfer origen→destino) → in_transit → received; o draft|approved → cancelled.
 */
final class SupplyOrder extends AggregateRoot
{
    /**
     * @param list<SupplyLine> $lines
     */
    private function __construct(
        private readonly SupplyOrderId $id,
        private readonly string $reference,
        private readonly string $originNodeId,
        private readonly string $destinationNodeId,
        private SupplyOrderStatus $status,
        private array $lines,
    ) {}

    /**
     * Crea una orden de abastecimiento (nace en borrador, `draft`).
     *
     * @param list<SupplyLine> $lines
     */
    public static function create(
        SupplyOrderId $id,
        string $reference,
        string $originNodeId,
        string $destinationNodeId,
        array $lines,
    ): self {
        $reference = trim($reference);
        if ($reference === '') {
            throw ReplenishmentException::because('La referencia de la orden no puede estar vacía.');
        }
        $originNodeId = trim($originNodeId);
        if ($originNodeId === '') {
            throw ReplenishmentException::because('El nodo de origen es obligatorio.');
        }
        $destinationNodeId = trim($destinationNodeId);
        if ($destinationNodeId === '') {
            throw ReplenishmentException::because('El nodo de destino es obligatorio.');
        }
        if ($originNodeId === $destinationNodeId) {
            throw ReplenishmentException::because('El origen y el destino no pueden ser el mismo nodo.');
        }
        $lines = self::normalizeLines($lines);
        if ($lines === []) {
            throw ReplenishmentException::because('La orden de abastecimiento debe tener al menos una línea.');
        }

        $order = new self($id, $reference, $originNodeId, $destinationNodeId, SupplyOrderStatus::Draft, $lines);
        $order->recordEvent(new SupplyOrderCreated(
            $id->toString(),
            $reference,
            $originNodeId,
            $destinationNodeId,
            self::linesToArray($lines),
        ));

        return $order;
    }

    /**
     * Reconstituye una orden desde persistencia, sin grabar eventos (ya ocurrieron).
     *
     * @param list<SupplyLine> $lines
     */
    public static function reconstitute(
        SupplyOrderId $id,
        string $reference,
        string $originNodeId,
        string $destinationNodeId,
        SupplyOrderStatus $status,
        array $lines,
    ): self {
        return new self($id, $reference, $originNodeId, $destinationNodeId, $status, $lines);
    }

    /**
     * Reemplaza las líneas de la orden. Solo mientras está en borrador.
     *
     * @param list<SupplyLine> $lines
     */
    public function setLines(array $lines): void
    {
        if ($this->status !== SupplyOrderStatus::Draft) {
            throw ReplenishmentException::because('Solo se pueden editar las líneas de una orden en borrador.');
        }
        $lines = self::normalizeLines($lines);
        if ($lines === []) {
            throw ReplenishmentException::because('La orden de abastecimiento debe tener al menos una línea.');
        }
        $this->lines = $lines;
    }

    /**
     * Aprueba la orden (draft → approved). Emite el evento PIN que shipments consume para crear el envío
     * Transfer del origen al destino.
     */
    public function approve(): void
    {
        if ($this->status !== SupplyOrderStatus::Draft) {
            throw ReplenishmentException::because('Solo se puede aprobar una orden en borrador.');
        }
        $this->status = SupplyOrderStatus::Approved;
        $this->recordEvent(new SupplyOrderApproved(
            $this->id->toString(),
            $this->reference,
            $this->originNodeId,
            $this->destinationNodeId,
            self::linesToArray($this->lines),
        ));
    }

    /**
     * Marca la orden en tránsito (approved → in_transit).
     */
    public function markInTransit(): void
    {
        if ($this->status !== SupplyOrderStatus::Approved) {
            throw ReplenishmentException::because('Solo se puede poner en tránsito una orden aprobada.');
        }
        $this->status = SupplyOrderStatus::InTransit;
        $this->recordEvent(new SupplyOrderInTransit($this->id->toString(), $this->reference));
    }

    /**
     * Marca la orden recibida en destino (in_transit → received). Terminal.
     */
    public function markReceived(): void
    {
        if ($this->status !== SupplyOrderStatus::InTransit) {
            throw ReplenishmentException::because('Solo se puede recibir una orden en tránsito.');
        }
        $this->status = SupplyOrderStatus::Received;
        $this->recordEvent(new SupplyOrderReceived(
            $this->id->toString(),
            $this->reference,
            $this->destinationNodeId,
        ));
    }

    /**
     * Anula la orden (draft|approved → cancelled), con un motivo. No se puede anular una vez en tránsito o
     * recibida. Terminal.
     */
    public function cancel(string $reason): void
    {
        if (!in_array($this->status, [SupplyOrderStatus::Draft, SupplyOrderStatus::Approved], true)) {
            throw ReplenishmentException::because('Solo se puede anular una orden en borrador o aprobada sin recepción.');
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw ReplenishmentException::because('La anulación debe indicar un motivo.');
        }
        $this->status = SupplyOrderStatus::Cancelled;
        $this->recordEvent(new SupplyOrderCancelled($this->id->toString(), $this->reference, $reason));
    }

    /**
     * @param  list<SupplyLine> $lines
     * @return list<SupplyLine>
     */
    private static function normalizeLines(array $lines): array
    {
        $bySku = [];
        foreach ($lines as $line) {
            if ($line->sku === '') {
                throw ReplenishmentException::because('Una línea de la orden no puede tener SKU vacío.');
            }
            if (isset($bySku[$line->sku])) {
                throw ReplenishmentException::because("El SKU {$line->sku} está repetido en la orden.");
            }
            $bySku[$line->sku] = $line;
        }

        return array_values($bySku);
    }

    /**
     * @param  list<SupplyLine>                        $lines
     * @return list<array{sku: string, quantity: int}>
     */
    private static function linesToArray(array $lines): array
    {
        return array_values(array_map(static fn (SupplyLine $line): array => $line->toArray(), $lines));
    }

    public function id(): SupplyOrderId
    {
        return $this->id;
    }

    public function reference(): string
    {
        return $this->reference;
    }

    public function originNodeId(): string
    {
        return $this->originNodeId;
    }

    public function destinationNodeId(): string
    {
        return $this->destinationNodeId;
    }

    public function status(): SupplyOrderStatus
    {
        return $this->status;
    }

    /**
     * @return list<SupplyLine>
     */
    public function lines(): array
    {
        return $this->lines;
    }
}
