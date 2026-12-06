<?php

declare(strict_types=1);

namespace Logistics\Planning\Infrastructure\Adapter;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Lector de la CAJA representativa (L×A×H en cm) de los envíos para el empaque volumétrico (F11.5), de
 * solo lectura. Une las líneas del envío (`shipment_lines.sku`) con el catálogo
 * (`commerce_products.canonical_sku`) para leer las medidas físicas por SKU, y reduce cada envío a su
 * caja representativa = máximo por eje entre sus líneas (ver RepresentativeBox).
 *
 * Contrato cross-context (solo nombres de tablas/columnas, sin composer require): `shipment_lines`
 * (shipment_id, sku) del contexto de Envíos y `commerce_products` (canonical_sku, length_cm, width_cm,
 * height_cm) del catálogo. El JOIN descarta las líneas cuyo SKU no está en el catálogo (no aportan
 * medidas); un envío sin ninguna línea con medidas no aparece en el resultado → caja null → el empaque
 * degrada a la heurística kg/m³ (comportamiento previo intacto).
 *
 * Tolerante: si el catálogo no está desplegado o la consulta falla, degrada a vacío (nunca rompe la
 * planificación). Escala: una consulta por lote de ids con whereIn, sin N+1.
 */
final class ShipmentBoxReader
{
    /** Tope de ids por consulta whereIn. */
    private const CHUNK_SIZE = 500;

    /**
     * Caja representativa por envío para los ids dados. Solo incluye los envíos que tienen al menos una
     * medida en el catálogo; el resto se omite (el candidato queda sin dimensiones → heurística).
     *
     * @param  list<string>                                                                          $shipmentIds
     * @return array<string, array{lengthCm: float|null, widthCm: float|null, heightCm: float|null}>
     */
    public function boxesFor(array $shipmentIds): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map(static fn (string $id): string => trim($id), $shipmentIds),
            static fn (string $id): bool => $id !== '',
        )));
        if ($ids === []) {
            return [];
        }

        /** @var array<string, list<array{lengthCm: float|null, widthCm: float|null, heightCm: float|null}>> $linesByShipment */
        $linesByShipment = [];
        foreach (array_chunk($ids, self::CHUNK_SIZE) as $chunk) {
            foreach ($this->fetchLines($chunk) as $shipmentId => $lines) {
                foreach ($lines as $line) {
                    $linesByShipment[$shipmentId][] = $line;
                }
            }
        }

        $boxes = [];
        foreach ($linesByShipment as $shipmentId => $lines) {
            $boxes[$shipmentId] = RepresentativeBox::maxPerAxis($lines);
        }

        return $boxes;
    }

    /**
     * Medidas por línea de los envíos del lote, agrupadas por envío. Degrada a vacío ante cualquier error.
     *
     * @param  list<string>                                                                                $ids
     * @return array<string, list<array{lengthCm: float|null, widthCm: float|null, heightCm: float|null}>>
     */
    private function fetchLines(array $ids): array
    {
        try {
            $rows = DB::table('shipment_lines as sl')
                ->join('commerce_products as p', 'p.canonical_sku', '=', 'sl.sku')
                ->whereIn('sl.shipment_id', $ids)
                ->get(['sl.shipment_id', 'p.length_cm', 'p.width_cm', 'p.height_cm']);
        } catch (Throwable) {
            return [];
        }

        $grouped = [];
        foreach ($rows as $row) {
            $data = (array) $row;
            $shipmentId = isset($data['shipment_id']) && is_scalar($data['shipment_id']) ? (string) $data['shipment_id'] : '';
            if ($shipmentId === '') {
                continue;
            }

            $grouped[$shipmentId][] = [
                'lengthCm' => $this->floatOrNull($data['length_cm'] ?? null),
                'widthCm' => $this->floatOrNull($data['width_cm'] ?? null),
                'heightCm' => $this->floatOrNull($data['height_cm'] ?? null),
            ];
        }

        return $grouped;
    }

    private function floatOrNull(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }
}
