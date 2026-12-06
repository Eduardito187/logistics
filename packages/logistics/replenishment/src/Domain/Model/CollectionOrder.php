<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Domain\Model;

use Logistics\Replenishment\Domain\Event\CollectionOrderCancelled;
use Logistics\Replenishment\Domain\Event\CollectionOrderCompleted;
use Logistics\Replenishment\Domain\Event\CollectionOrderCreated;
use Logistics\Replenishment\Domain\Event\CollectionOrderDispatched;
use Logistics\Replenishment\Domain\Exception\ReplenishmentException;
use Logistics\Replenishment\Domain\ValueObject\CollectionOrderId;
use Logistics\Replenishment\Domain\ValueObject\CollectionOrderStatus;
use Logistics\Replenishment\Domain\ValueObject\PickupPoint;
use Logistics\Shared\Domain\Aggregate\AggregateRoot;

/**
 * Orden de recojo multi-origen (casuística 6): un vehículo recorre N nodos de origen y consolida en 1 nodo
 * destino.
 *
 * Frontera de consistencia: la cabecera (referencia humana, nodo de consolidación, estado, vehículo y
 * fecha una vez despachada) y su colección embebida de puntos de recojo (value objects {@see PickupPoint}
 * {nodeId, lat?, lng?, address?}) persistida como JSONB en la misma fila. La referencia (`COL-000123`) la
 * genera el repositorio; el agregado nunca la deriva del UUID.
 *
 * Camino: draft → dispatched (emite el evento PIN {@see CollectionOrderDispatched} que execution consume
 * por outbox para armar la ruta de recojo) → completed; o draft|dispatched → cancelled.
 */
final class CollectionOrder extends AggregateRoot
{
    /**
     * @param list<PickupPoint> $pickups
     */
    private function __construct(
        private readonly CollectionOrderId $id,
        private readonly string $reference,
        private array $pickups,
        private readonly string $consolidationNodeId,
        private CollectionOrderStatus $status,
        private ?string $vehicleId,
        private ?string $date,
    ) {}

    /**
     * Crea una orden de recojo multi-origen (nace en borrador, `draft`).
     *
     * @param list<PickupPoint> $pickups
     */
    public static function create(
        CollectionOrderId $id,
        string $reference,
        array $pickups,
        string $consolidationNodeId,
    ): self {
        $reference = trim($reference);
        if ($reference === '') {
            throw ReplenishmentException::because('La referencia de la orden no puede estar vacía.');
        }
        $consolidationNodeId = trim($consolidationNodeId);
        if ($consolidationNodeId === '') {
            throw ReplenishmentException::because('El nodo de consolidación es obligatorio.');
        }
        $pickups = self::normalizePickups($pickups);
        if ($pickups === []) {
            throw ReplenishmentException::because('La orden de recojo debe tener al menos un punto de origen.');
        }

        $order = new self(
            $id,
            $reference,
            $pickups,
            $consolidationNodeId,
            CollectionOrderStatus::Draft,
            null,
            null,
        );
        $order->recordEvent(new CollectionOrderCreated(
            $id->toString(),
            $reference,
            self::pickupsToArray($pickups),
            $consolidationNodeId,
        ));

        return $order;
    }

    /**
     * Reconstituye una orden desde persistencia, sin grabar eventos (ya ocurrieron).
     *
     * @param list<PickupPoint> $pickups
     */
    public static function reconstitute(
        CollectionOrderId $id,
        string $reference,
        array $pickups,
        string $consolidationNodeId,
        CollectionOrderStatus $status,
        ?string $vehicleId,
        ?string $date,
    ): self {
        return new self($id, $reference, $pickups, $consolidationNodeId, $status, $vehicleId, $date);
    }

    /**
     * Reemplaza los puntos de recojo. Solo mientras está en borrador.
     *
     * @param list<PickupPoint> $pickups
     */
    public function setPickups(array $pickups): void
    {
        if ($this->status !== CollectionOrderStatus::Draft) {
            throw ReplenishmentException::because('Solo se pueden editar los puntos de una orden en borrador.');
        }
        $pickups = self::normalizePickups($pickups);
        if ($pickups === []) {
            throw ReplenishmentException::because('La orden de recojo debe tener al menos un punto de origen.');
        }
        $this->pickups = $pickups;
    }

    /**
     * Despacha la orden (draft → dispatched): le asigna vehículo y fecha. Emite el evento PIN que execution
     * consume para armar la ruta de recojo que recorre los orígenes y consolida en el nodo destino.
     */
    public function dispatch(string $vehicleId, string $date): void
    {
        if ($this->status !== CollectionOrderStatus::Draft) {
            throw ReplenishmentException::because('Solo se puede despachar una orden en borrador.');
        }
        $vehicleId = trim($vehicleId);
        if ($vehicleId === '') {
            throw ReplenishmentException::because('El vehículo es obligatorio para despachar el recojo.');
        }
        $date = trim($date);
        if ($date === '') {
            throw ReplenishmentException::because('La fecha es obligatoria para despachar el recojo.');
        }

        $this->status = CollectionOrderStatus::Dispatched;
        $this->vehicleId = $vehicleId;
        $this->date = $date;
        $this->recordEvent(new CollectionOrderDispatched(
            $this->id->toString(),
            $this->reference,
            $vehicleId,
            $date,
            self::pickupsToArray($this->pickups),
            $this->consolidationNodeId,
        ));
    }

    /**
     * Marca la orden completada (dispatched → completed). Terminal.
     */
    public function markCompleted(): void
    {
        if ($this->status !== CollectionOrderStatus::Dispatched) {
            throw ReplenishmentException::because('Solo se puede completar una orden despachada.');
        }
        $this->status = CollectionOrderStatus::Completed;
        $this->recordEvent(new CollectionOrderCompleted(
            $this->id->toString(),
            $this->reference,
            $this->consolidationNodeId,
        ));
    }

    /**
     * Anula la orden (draft|dispatched → cancelled), con un motivo. Terminal.
     */
    public function cancel(string $reason): void
    {
        if (!in_array($this->status, [CollectionOrderStatus::Draft, CollectionOrderStatus::Dispatched], true)) {
            throw ReplenishmentException::because('Solo se puede anular una orden en borrador o despachada.');
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw ReplenishmentException::because('La anulación debe indicar un motivo.');
        }
        $this->status = CollectionOrderStatus::Cancelled;
        $this->recordEvent(new CollectionOrderCancelled($this->id->toString(), $this->reference, $reason));
    }

    /**
     * @param  list<PickupPoint> $pickups
     * @return list<PickupPoint>
     */
    private static function normalizePickups(array $pickups): array
    {
        $byNode = [];
        foreach ($pickups as $pickup) {
            if ($pickup->nodeId === '') {
                throw ReplenishmentException::because('Un punto de recojo no puede tener nodo de origen vacío.');
            }
            $byNode[$pickup->nodeId] = $pickup;
        }

        return array_values($byNode);
    }

    /**
     * @param  list<PickupPoint>                                                        $pickups
     * @return list<array{node_id: string, lat: ?float, lng: ?float, address: ?string}>
     */
    private static function pickupsToArray(array $pickups): array
    {
        return array_values(array_map(static fn (PickupPoint $pickup): array => $pickup->toArray(), $pickups));
    }

    public function id(): CollectionOrderId
    {
        return $this->id;
    }

    public function reference(): string
    {
        return $this->reference;
    }

    public function consolidationNodeId(): string
    {
        return $this->consolidationNodeId;
    }

    public function status(): CollectionOrderStatus
    {
        return $this->status;
    }

    public function vehicleId(): ?string
    {
        return $this->vehicleId;
    }

    public function date(): ?string
    {
        return $this->date;
    }

    /**
     * @return list<PickupPoint>
     */
    public function pickups(): array
    {
        return $this->pickups;
    }
}
