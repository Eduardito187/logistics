<?php

declare(strict_types=1);

namespace Logistics\Execution\Domain\Model;

use DateTimeImmutable;
use Logistics\Execution\Domain\Exception\ExecutionException;
use Logistics\Execution\Domain\ValueObject\ArrivalSource;
use Logistics\Execution\Domain\ValueObject\RouteStopId;
use Logistics\Execution\Domain\ValueObject\RouteStopStatus;
use Logistics\Execution\Domain\ValueObject\StopType;

/**
 * Parada de la ruta del chofer: lo que el chofer deja (o intenta dejar) en un punto de la secuencia.
 *
 * Entidad del agregado VehicleRoute: tiene identidad propia pero solo vive dentro de la ruta. Referencia
 * al envío SOLO por id string; además lleva una foto legible del destino (pedido, cliente, dirección y
 * ETA) para que el chofer sepa qué baja en cada parada sin consultar otros contextos. La posición en la
 * secuencia es fija (viene del plan publicado); solo su estado cambia al atenderla.
 */
final class RouteStop
{
    private function __construct(
        private readonly RouteStopId $id,
        private readonly string $shipmentId,
        private int $sequence,
        private readonly ?string $orderReference,
        private readonly ?string $customerName,
        private readonly ?string $address,
        private ?DateTimeImmutable $etaAt,
        private readonly ?float $lat,
        private readonly ?float $lng,
        private RouteStopStatus $status,
        private ?DateTimeImmutable $settledAt,
        private ?DateTimeImmutable $arrivedAt = null,
        private ?ArrivalSource $arrivalSource = null,
        private readonly ?DateTimeImmutable $attachedAt = null,
        private readonly StopType $stopType = StopType::Delivery,
        private readonly ?string $pickupNodeId = null,
        private readonly ?string $consolidationNodeId = null,
    ) {}

    /**
     * Crea una parada pendiente de la ruta, con su foto legible del destino.
     *
     * `$attachedAt` solo se informa cuando la parada NO viene del plan publicado sino de una asignación
     * explícita (alguien sumó el pedido al camión): deja constancia de CUÁNDO se sumó, que es lo que permite
     * distinguir «se sumó ese día» de un pedido arrastrado de otro día.
     *
     * `$stopType` por defecto es `Delivery` (comportamiento histórico). Para una parada `Pickup` (recojo),
     * `$shipmentId` puede ser una referencia sintética de recojo (no un envío real); `$pickupNodeId` es el
     * comercio de origen y `$consolidationNodeId` el nodo donde se consolida lo levantado.
     */
    public static function plan(
        RouteStopId $id,
        string $shipmentId,
        int $sequence,
        ?string $orderReference = null,
        ?string $customerName = null,
        ?string $address = null,
        ?DateTimeImmutable $etaAt = null,
        ?float $lat = null,
        ?float $lng = null,
        ?DateTimeImmutable $attachedAt = null,
        StopType $stopType = StopType::Delivery,
        ?string $pickupNodeId = null,
        ?string $consolidationNodeId = null,
    ): self {
        $trimmed = trim($shipmentId);
        if ($trimmed === '') {
            throw ExecutionException::because('la parada de la ruta requiere el id del envío');
        }
        if ($sequence < 1) {
            throw ExecutionException::because("la secuencia de parada debe ser >= 1: {$sequence}");
        }

        return new self(
            $id,
            $trimmed,
            $sequence,
            self::clean($orderReference),
            self::clean($customerName),
            self::clean($address),
            $etaAt,
            $lat,
            $lng,
            RouteStopStatus::Pending,
            null,
            null,
            null,
            $attachedAt,
            $stopType,
            self::clean($pickupNodeId),
            self::clean($consolidationNodeId),
        );
    }

    /**
     * Reconstituye una parada desde la persistencia, con su estado ya resuelto.
     */
    public static function reconstitute(
        RouteStopId $id,
        string $shipmentId,
        int $sequence,
        ?string $orderReference,
        ?string $customerName,
        ?string $address,
        ?DateTimeImmutable $etaAt,
        ?float $lat,
        ?float $lng,
        RouteStopStatus $status,
        ?DateTimeImmutable $settledAt,
        ?DateTimeImmutable $arrivedAt = null,
        ?ArrivalSource $arrivalSource = null,
        ?DateTimeImmutable $attachedAt = null,
        StopType $stopType = StopType::Delivery,
        ?string $pickupNodeId = null,
        ?string $consolidationNodeId = null,
    ): self {
        return new self(
            $id,
            $shipmentId,
            $sequence,
            $orderReference,
            $customerName,
            $address,
            $etaAt,
            $lat,
            $lng,
            $status,
            $settledAt,
            $arrivedAt,
            $arrivalSource,
            $attachedAt,
            $stopType,
            self::clean($pickupNodeId),
            self::clean($consolidationNodeId),
        );
    }

    /**
     * Registra la LLEGADA del camión a la parada (geocerca o manual). La primera llegada gana: si ya tenía
     * una, no se pisa y devuelve false. Vale en cualquier estado (la cola offline puede entregar la llegada
     * después del POD). Solo lo llama el agregado.
     */
    public function markArrived(DateTimeImmutable $at, ArrivalSource $source): bool
    {
        if ($this->arrivedAt !== null) {
            return false;
        }

        $this->arrivedAt = $at;
        $this->arrivalSource = $source;

        return true;
    }

    /**
     * Marca la parada como atendida con entrega exitosa. Acepta Pending y Skipped. Solo lo llama el agregado.
     */
    public function complete(DateTimeImmutable $at): void
    {
        $this->status = RouteStopStatus::Completed;
        $this->settledAt = $at;
    }

    /**
     * Marca la parada como atendida con intento fallido. Acepta Pending y Skipped. Solo lo llama el agregado.
     */
    public function fail(DateTimeImmutable $at): void
    {
        $this->status = RouteStopStatus::Failed;
        $this->settledAt = $at;
    }

    /**
     * Saca la parada de esta ruta por un incidente MAYOR del camión: el envío se replanifica para otro
     * día. Solo lo llama el agregado, sobre paradas pendientes o saltadas. Deja constancia del momento.
     */
    public function reschedule(DateTimeImmutable $at): void
    {
        $this->status = RouteStopStatus::Rescheduled;
        $this->settledAt = $at;
    }

    /**
     * Salta la parada temporalmente: el chofer decide volver más tarde. Solo sobre Pending → Skipped.
     * Solo lo llama el agregado.
     */
    public function skip(): void
    {
        if ($this->status !== RouteStopStatus::Pending) {
            throw ExecutionException::because("solo una parada pendiente puede saltarse (actual: {$this->status->value})");
        }

        $this->status = RouteStopStatus::Skipped;
    }

    /**
     * Retoma la parada que se había saltado: vuelve a Pending para que el chofer la atienda. Solo sobre
     * Skipped → Pending. Solo lo llama el agregado.
     */
    public function unskip(): void
    {
        if ($this->status !== RouteStopStatus::Skipped) {
            throw ExecutionException::because("solo una parada saltada puede retomarse (actual: {$this->status->value})");
        }

        $this->status = RouteStopStatus::Pending;
    }

    /**
     * Empuja la ETA de la parada por un incidente MENOR del camión (la ruta sigue, con retraso). Solo lo
     * llama el agregado, y solo sobre paradas pendientes. Si la parada no tenía ETA, no hay nada que
     * empujar. No cambia el estado: la parada sigue pendiente de atender.
     */
    public function delayEtaBy(int $minutes): void
    {
        if ($minutes <= 0 || $this->etaAt === null) {
            return;
        }

        $this->etaAt = $this->etaAt->modify("+{$minutes} minutes");
    }

    public function isPending(): bool
    {
        return $this->status === RouteStopStatus::Pending;
    }

    public function id(): RouteStopId
    {
        return $this->id;
    }

    public function shipmentId(): string
    {
        return $this->shipmentId;
    }

    public function sequence(): int
    {
        return $this->sequence;
    }

    /**
     * Reasigna el número de secuencia (para recompactar 1..n cuando una parada sale de la ruta). Solo lo usa
     * el agregado VehicleRoute; el orden de la ruta sigue siendo su responsabilidad.
     */
    public function resequence(int $sequence): void
    {
        if ($sequence < 1) {
            throw ExecutionException::because("la secuencia de parada debe ser >= 1: {$sequence}");
        }

        $this->sequence = $sequence;
    }

    public function orderReference(): ?string
    {
        return $this->orderReference;
    }

    public function customerName(): ?string
    {
        return $this->customerName;
    }

    public function address(): ?string
    {
        return $this->address;
    }

    public function etaAt(): ?DateTimeImmutable
    {
        return $this->etaAt;
    }

    public function lat(): ?float
    {
        return $this->lat;
    }

    public function lng(): ?float
    {
        return $this->lng;
    }

    public function status(): RouteStopStatus
    {
        return $this->status;
    }

    public function settledAt(): ?DateTimeImmutable
    {
        return $this->settledAt;
    }

    public function arrivedAt(): ?DateTimeImmutable
    {
        return $this->arrivedAt;
    }

    public function arrivalSource(): ?ArrivalSource
    {
        return $this->arrivalSource;
    }

    /**
     * Cuándo se sumó la parada a la ruta por una asignación explícita. Null si la parada vino del plan
     * publicado (o si es anterior a que se registrara este dato).
     */
    public function attachedAt(): ?DateTimeImmutable
    {
        return $this->attachedAt;
    }

    /**
     * Tipo de parada: entrega (por defecto) o recojo. Lo usa la invariante de la ruta (el dedupe por envío
     * no aplica a las paradas de recojo) y la vista de la ruta.
     */
    public function stopType(): StopType
    {
        return $this->stopType;
    }

    /** ¿Es una parada de recojo (no de entrega)? */
    public function isPickup(): bool
    {
        return $this->stopType === StopType::Pickup;
    }

    /** Comercio de origen del recojo; null en una parada de entrega. */
    public function pickupNodeId(): ?string
    {
        return $this->pickupNodeId;
    }

    /** Nodo destino donde se consolida lo levantado; null si no aplica. */
    public function consolidationNodeId(): ?string
    {
        return $this->consolidationNodeId;
    }

    /**
     * Normaliza un texto opcional: recorta espacios y convierte el vacío en null.
     */
    private static function clean(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
