<?php

declare(strict_types=1);

namespace Logistics\Execution\Domain\Model;

use DateTimeImmutable;
use Logistics\Execution\Domain\Event\PickTaskAssembled;
use Logistics\Execution\Domain\Event\PickTaskClosed;
use Logistics\Execution\Domain\Event\UnitPicked;
use Logistics\Execution\Domain\Exception\ExecutionException;
use Logistics\Execution\Domain\ValueObject\PickLine;
use Logistics\Execution\Domain\ValueObject\PickStatus;
use Logistics\Execution\Domain\ValueObject\PickTaskId;
use Logistics\Shared\Domain\Aggregate\AggregateRoot;

/**
 * Agregado raíz del PICKING (OLA 3.2): la lista de bultos a recoger para un envío, cada uno con su ubicación
 * en el almacén (leída del WMS warehouse). Gobierna la máquina de estados del picking: armada (OPEN) → con
 * bultos recogidos (PICKING) → completa (CLOSED, cuando todos los bultos se recogieron).
 *
 * Reúsa el ESTADO POR BULTO (0.1): cada renglón es un bulto físico (`shipment_unit.id`) que se marca recogido
 * de forma independiente. El saldo pendiente (lo que falta recoger) se deriva de los renglones sin recoger,
 * y soporta volúmenes grandes (mayorista 100→80+20): recoger 80 deja 20 pendientes.
 *
 * Referencia a envío y nodo por id string: no se acopla a shipments ni a network. El descuento de inventario
 * y la resolución de código de barras viven FUERA del dominio (son puertos de la capa de aplicación).
 */
final class PickTask extends AggregateRoot
{
    /**
     * @param array<string, PickLine> $lines renglones por id de bulto
     */
    private function __construct(
        private readonly PickTaskId $id,
        private readonly string $shipmentId,
        private readonly string $nodeId,
        private PickStatus $status,
        private array $lines,
        private readonly DateTimeImmutable $openedAt,
        private ?DateTimeImmutable $closedAt,
    ) {}

    /**
     * Arma la lista de picking de un envío con sus renglones (qué bultos recoger y de qué ubicación). Graba
     * PickTaskAssembled. El nodo es el contexto de almacén del picking (puede ser '' si no se acotó).
     *
     * @param list<PickLine> $lines
     */
    public static function assemble(
        PickTaskId $id,
        string $shipmentId,
        string $nodeId,
        array $lines,
        DateTimeImmutable $openedAt,
    ): self {
        $shipment = trim($shipmentId);
        if ($shipment === '') {
            throw ExecutionException::because('la lista de picking requiere el id del envío');
        }

        $indexed = self::indexLines($lines);

        $task = new self(
            $id,
            $shipment,
            trim($nodeId),
            PickStatus::Open,
            $indexed,
            $openedAt,
            null,
        );

        $task->recordEvent(new PickTaskAssembled(
            $id->toString(),
            $shipment,
            trim($nodeId),
            count($indexed),
            $openedAt,
        ));

        return $task;
    }

    /**
     * Reconstituye el agregado desde la persistencia, sin grabar eventos (no es un hecho nuevo).
     *
     * @param list<PickLine> $lines
     */
    public static function reconstitute(
        PickTaskId $id,
        string $shipmentId,
        string $nodeId,
        PickStatus $status,
        array $lines,
        DateTimeImmutable $openedAt,
        ?DateTimeImmutable $closedAt,
    ): self {
        return new self(
            $id,
            $shipmentId,
            $nodeId,
            $status,
            self::indexLines($lines),
            $openedAt,
            $closedAt,
        );
    }

    /**
     * Confirma que se recogió un bulto (por escaneo). El bulto debe pertenecer a la lista. Idempotente: si
     * ya estaba recogido, devuelve false sin reemitir. Graba UnitPicked por bulto y, cuando se recoge el
     * último pendiente, pasa a CLOSED y graba PickTaskClosed.
     *
     * @return bool true si este escaneo recogió el bulto (para que el handler descuente inventario una sola vez)
     */
    public function confirmPick(string $unitId, DateTimeImmutable $occurredAt): bool
    {
        $unit = trim($unitId);
        $line = $this->lines[$unit] ?? null;
        if ($line === null) {
            throw ExecutionException::because("el bulto {$unit} no pertenece a esta lista de picking");
        }

        if (!$line->pending()) {
            return false;
        }

        $this->lines[$unit] = $line->picked($occurredAt);

        if ($this->status === PickStatus::Open) {
            $this->status = PickStatus::Picking;
        }

        $this->recordEvent(new UnitPicked(
            $this->id->toString(),
            $this->shipmentId,
            $this->nodeId,
            $unit,
            $line->sku,
            $line->locationId,
            $line->quantity,
            $occurredAt,
        ));

        if ($this->pendingUnitIds() === []) {
            $this->status = PickStatus::Closed;
            $this->closedAt = $occurredAt;
            $this->recordEvent(new PickTaskClosed(
                $this->id->toString(),
                $this->shipmentId,
                $this->nodeId,
                count($this->lines),
                $occurredAt,
            ));
        }

        return true;
    }

    public function lineFor(string $unitId): ?PickLine
    {
        return $this->lines[trim($unitId)] ?? null;
    }

    /**
     * Primer bulto PENDIENTE de un SKU (para confirmar por código de barras de producto, que resuelve a un
     * SKU y no a un bulto concreto). Null si no queda ninguno pendiente de ese SKU.
     */
    public function firstPendingUnitForSku(string $sku): ?string
    {
        $target = trim($sku);
        if ($target === '') {
            return null;
        }

        foreach ($this->lines as $unitId => $line) {
            if ($line->pending() && $line->sku !== null && $line->sku === $target) {
                return $unitId;
            }
        }

        return null;
    }

    public function id(): PickTaskId
    {
        return $this->id;
    }

    public function shipmentId(): string
    {
        return $this->shipmentId;
    }

    public function nodeId(): string
    {
        return $this->nodeId;
    }

    public function status(): PickStatus
    {
        return $this->status;
    }

    public function isClosed(): bool
    {
        return $this->status === PickStatus::Closed;
    }

    public function openedAt(): DateTimeImmutable
    {
        return $this->openedAt;
    }

    public function closedAt(): ?DateTimeImmutable
    {
        return $this->closedAt;
    }

    /**
     * @return list<PickLine>
     */
    public function lines(): array
    {
        return array_values($this->lines);
    }

    /**
     * Bultos ya recogidos (ids).
     *
     * @return list<string>
     */
    public function pickedUnitIds(): array
    {
        $ids = [];
        foreach ($this->lines as $unitId => $line) {
            if (!$line->pending()) {
                $ids[] = $unitId;
            }
        }

        return $ids;
    }

    /**
     * Saldo: bultos que todavía faltan recoger.
     *
     * @return list<string>
     */
    public function pendingUnitIds(): array
    {
        $ids = [];
        foreach ($this->lines as $unitId => $line) {
            if ($line->pending()) {
                $ids[] = $unitId;
            }
        }

        return $ids;
    }

    /**
     * Indexa los renglones por id de bulto, descartando repetidos (gana el primero) y conservando el orden.
     *
     * @param  list<PickLine>          $lines
     * @return array<string, PickLine>
     */
    private static function indexLines(array $lines): array
    {
        $indexed = [];
        foreach ($lines as $line) {
            $indexed[$line->unitId] ??= $line;
        }

        return $indexed;
    }
}
