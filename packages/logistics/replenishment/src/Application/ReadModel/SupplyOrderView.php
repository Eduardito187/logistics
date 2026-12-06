<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\ReadModel;

use Logistics\Replenishment\Domain\Model\SupplyOrder;
use Logistics\Replenishment\Domain\ValueObject\SupplyLine;

/**
 * Proyección de lectura de una orden de abastecimiento para listados y API. Primitivos: no expone objetos
 * de dominio.
 *
 * La referencia humana (`REP-000123`) es lo que se muestra; el UUID (`id`) es técnico y no se expone en UI.
 */
final readonly class SupplyOrderView
{
    /**
     * @param list<array{sku: string, quantity: int}> $lines
     */
    private function __construct(
        public string $id,
        public string $reference,
        public string $originNodeId,
        public string $destinationNodeId,
        public string $status,
        public array $lines,
    ) {}

    public static function fromDomain(SupplyOrder $order): self
    {
        return new self(
            $order->id()->toString(),
            $order->reference(),
            $order->originNodeId(),
            $order->destinationNodeId(),
            $order->status()->value,
            array_values(array_map(static fn (SupplyLine $line): array => $line->toArray(), $order->lines())),
        );
    }

    /**
     * @return array{id: string, reference: string, origin_node_id: string, destination_node_id: string, status: string, lines: list<array{sku: string, quantity: int}>}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'origin_node_id' => $this->originNodeId,
            'destination_node_id' => $this->destinationNodeId,
            'status' => $this->status,
            'lines' => $this->lines,
        ];
    }
}
