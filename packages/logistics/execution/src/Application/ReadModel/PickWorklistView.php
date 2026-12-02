<?php

declare(strict_types=1);

namespace Logistics\Execution\Application\ReadModel;

use Logistics\Execution\Domain\Model\PickTask;
use Logistics\Execution\Domain\ValueObject\PickLine;

/**
 * Modelo de lectura de la lista de picking: forma plana en primitivos para la app del preparador. Muestra
 * cada bulto con su producto (SIEMPRE nombre + SKU, nunca "bulto"), la ubicación de dónde recogerlo, si ya
 * se recogió y si ya se entregó.
 *
 * El resumen trae el saldo «x de n» a escala (mayorista 100→80+20): recogidos vs pendientes de recoger, y
 * entregados vs pendientes de entregar (este último derivado del estado por bulto de la entrega, 0.1). Si se
 * cachea, se cachea su toArray() (regla 7).
 */
final readonly class PickWorklistView
{
    /**
     * @param list<array{unit_id: string, sku: string|null, product_name: string|null, product_label: string, location_id: string|null, location_code: string|null, quantity: int, picked: bool, picked_at: string|null, delivered: bool}> $lines
     */
    public function __construct(
        public string $id,
        public string $shipmentId,
        public string $nodeId,
        public string $status,
        public string $openedAt,
        public ?string $closedAt,
        public int $total,
        public int $picked,
        public int $pendingPick,
        public int $delivered,
        public int $pendingDelivery,
        public array $lines,
    ) {}

    /**
     * Arma la vista desde el agregado y el conjunto de bultos ya entregados (del agregado Delivery, 0.1).
     *
     * @param list<string> $deliveredUnitIds bultos con prueba de entrega (saldo entregado)
     */
    public static function fromTask(PickTask $task, array $deliveredUnitIds): self
    {
        $delivered = array_fill_keys($deliveredUnitIds, true);

        $lines = [];
        $pickedCount = 0;
        $deliveredCount = 0;
        foreach ($task->lines() as $line) {
            $isPicked = !$line->pending();
            $isDelivered = isset($delivered[$line->unitId]);
            $pickedCount += $isPicked ? 1 : 0;
            $deliveredCount += $isDelivered ? 1 : 0;

            $lines[] = [
                'unit_id' => $line->unitId,
                'sku' => $line->sku,
                'product_name' => $line->productName,
                // Etiqueta SIEMPRE legible del producto (nombre + SKU); nunca "bulto" ni vacío.
                'product_label' => self::productLabel($line),
                'location_id' => $line->locationId,
                'location_code' => $line->locationCode,
                'quantity' => $line->quantity,
                'picked' => $isPicked,
                'picked_at' => $line->pickedAt?->format(DATE_ATOM),
                'delivered' => $isDelivered,
            ];
        }

        $total = count($lines);

        return new self(
            $task->id()->toString(),
            $task->shipmentId(),
            $task->nodeId(),
            $task->status()->value,
            $task->openedAt()->format(DATE_ATOM),
            $task->closedAt()?->format(DATE_ATOM),
            $total,
            $pickedCount,
            $total - $pickedCount,
            $deliveredCount,
            $total - $deliveredCount,
            $lines,
        );
    }

    /**
     * Etiqueta del producto: nombre + SKU cuando los hay; si falta alguno, el que exista; nunca "bulto".
     */
    private static function productLabel(PickLine $line): string
    {
        $name = $line->productName;
        $sku = $line->sku;

        if ($name !== null && $sku !== null) {
            return "{$name} ({$sku})";
        }
        if ($name !== null) {
            return $name;
        }
        if ($sku !== null) {
            return $sku;
        }

        return 'Producto sin catálogo';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'shipment_id' => $this->shipmentId,
            'node_id' => $this->nodeId,
            'status' => $this->status,
            'opened_at' => $this->openedAt,
            'closed_at' => $this->closedAt,
            'summary' => [
                'total' => $this->total,
                'picked' => $this->picked,
                'pending_pick' => $this->pendingPick,
                'delivered' => $this->delivered,
                'pending_delivery' => $this->pendingDelivery,
            ],
            'lines' => $this->lines,
        ];
    }
}
