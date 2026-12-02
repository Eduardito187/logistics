<?php

declare(strict_types=1);

namespace Logistics\Shipments\Infrastructure\ReadModel;

use Illuminate\Database\ConnectionInterface;
use Logistics\Shipments\Application\Contract\ShipmentBalanceReader;
use Logistics\Shipments\Application\ReadModel\ShipmentBalanceLineView;
use Logistics\Shipments\Application\ReadModel\ShipmentBalanceView;
use Throwable;

/**
 * Implementación SQL del saldo «x de n» (backorder) de los envíos.
 *
 * Deriva el saldo del estado por bulto (OLA 0.1):
 *  - total  = bultos del envío (`shipment_units`), agrupados por el SKU de su línea (`shipment_lines`);
 *  - entregado = bultos presentes en `execution_deliveries.delivered_unit_ids` (lectura cruzada read-only,
 *    tolerante: si la tabla/columna no está, se asume 0 entregado y todo pendiente);
 *  - pendiente = total − entregado.
 *
 * Costo fijo por lote: UNA consulta por fuente (whereIn), nunca una por envío (sin N+1).
 */
final readonly class DbShipmentBalanceReader implements ShipmentBalanceReader
{
    /** Tope de ids por whereIn. */
    private const BATCH = 1000;

    /** UUID canónico (cualquier versión): guarda contra 22P02 al comparar con columna uuid. */
    private const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    public function __construct(
        private ConnectionInterface $connection,
    ) {}

    public function forShipmentIds(array $shipmentIds): array
    {
        $ids = array_values(array_unique(array_filter($shipmentIds, static fn (string $id): bool => $id !== '')));
        if ($ids === []) {
            return [];
        }

        $result = [];
        foreach (array_chunk($ids, self::BATCH) as $batch) {
            $result += $this->forBatch($batch);
        }

        return $result;
    }

    public function shipmentIdsForBusinessAccount(string $accountId): array
    {
        $accountId = trim($accountId);
        if ($accountId === '' || preg_match(self::UUID_PATTERN, $accountId) !== 1) {
            return [];
        }

        try {
            $rows = $this->connection->table('shipments')
                ->where('business_account_id', $accountId)
                ->orderByDesc('id')
                ->get(['id']);
        } catch (Throwable) {
            return [];
        }

        $ids = [];
        foreach ($rows as $row) {
            /** @var \stdClass $row */
            $id = self::str($row->id ?? null);
            if ($id !== null) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * @param  list<string>                       $ids
     * @return array<string, ShipmentBalanceView>
     */
    private function forBatch(array $ids): array
    {
        $headers = $this->headers($ids);
        if ($headers === []) {
            return [];
        }

        $lineMeta = $this->lineMeta($ids);
        $units = $this->units($ids);
        $delivered = $this->deliveredUnitIds($ids);

        $result = [];
        foreach ($headers as $shipmentId => $header) {
            // Un envío CERRADO como entregado está entregado por completo (el cierre por «cliente manda su
            // camión», o un POD de envío entero, no deja estado por bulto en ejecución): todos sus bultos
            // cuentan como entregados. En cualquier otro estado el entregado se deriva por bulto (OLA 0.1).
            $fullyDelivered = strtoupper($header['status']) === 'DELIVERED';

            // Acumulador por SKU: nombre + conteos. El orden de aparición de los bultos fija el orden de SKUs.
            /** @var array<string, array{sku: string, name: string, total: int, delivered: int}> $bySku */
            $bySku = [];
            $totalUnits = 0;
            $deliveredUnits = 0;

            foreach ($units[$shipmentId] ?? [] as $unit) {
                $meta = $lineMeta[$unit['line_id']] ?? null;
                if ($meta === null) {
                    continue;
                }

                $sku = $meta['sku'];
                $bySku[$sku] ??= ['sku' => $sku, 'name' => $meta['name'], 'total' => 0, 'delivered' => 0];
                $bySku[$sku]['total']++;
                $totalUnits++;

                if ($fullyDelivered || isset($delivered[$shipmentId][$unit['id']])) {
                    $bySku[$sku]['delivered']++;
                    $deliveredUnits++;
                }
            }

            $lines = [];
            foreach ($bySku as $entry) {
                $lines[] = new ShipmentBalanceLineView(
                    $entry['sku'],
                    $entry['name'],
                    $entry['total'],
                    $entry['delivered'],
                    $entry['total'] - $entry['delivered'],
                );
            }

            $result[$shipmentId] = new ShipmentBalanceView(
                $shipmentId,
                $header['order_reference'],
                $header['status'],
                $totalUnits,
                $deliveredUnits,
                $totalUnits - $deliveredUnits,
                $lines,
            );
        }

        return $result;
    }

    /**
     * Cabecera de cada envío: referencia de la orden (o external_id) y estado.
     *
     * @param  list<string>                                                  $ids
     * @return array<string, array{order_reference: string, status: string}>
     */
    private function headers(array $ids): array
    {
        try {
            $rows = $this->connection->table('shipments')
                ->whereIn('id', $ids)
                ->get(['id', 'order_reference', 'external_id', 'status']);
        } catch (Throwable) {
            return [];
        }

        $result = [];
        foreach ($rows as $row) {
            /** @var \stdClass $row */
            $id = self::str($row->id ?? null);
            if ($id === null) {
                continue;
            }
            $result[$id] = [
                'order_reference' => self::str($row->order_reference ?? null) ?? self::str($row->external_id ?? null) ?? $id,
                'status' => self::str($row->status ?? null) ?? '',
            ];
        }

        return $result;
    }

    /**
     * SKU y nombre de producto por id de línea (para etiquetar cada bulto con su producto).
     *
     * @param  list<string>                                    $ids
     * @return array<string, array{sku: string, name: string}>
     */
    private function lineMeta(array $ids): array
    {
        try {
            $rows = $this->connection->table('shipment_lines')
                ->whereIn('shipment_id', $ids)
                ->get(['id', 'sku', 'product_name']);
        } catch (Throwable) {
            return [];
        }

        $result = [];
        foreach ($rows as $row) {
            /** @var \stdClass $row */
            $lineId = self::str($row->id ?? null);
            if ($lineId === null) {
                continue;
            }
            $result[$lineId] = [
                'sku' => self::str($row->sku ?? null) ?? '',
                'name' => self::str($row->product_name ?? null) ?? '',
            ];
        }

        return $result;
    }

    /**
     * Bultos de cada envío: lista de {id, line_id} (orden estable por id, como el agregado).
     *
     * @param  list<string>                                            $ids
     * @return array<string, list<array{id: string, line_id: string}>>
     */
    private function units(array $ids): array
    {
        try {
            $rows = $this->connection->table('shipment_units')
                ->whereIn('shipment_id', $ids)
                ->orderBy('id')
                ->get(['id', 'shipment_id', 'line_id']);
        } catch (Throwable) {
            return [];
        }

        $result = [];
        foreach ($rows as $row) {
            /** @var \stdClass $row */
            $shipmentId = self::str($row->shipment_id ?? null);
            $unitId = self::str($row->id ?? null);
            $lineId = self::str($row->line_id ?? null);
            if ($shipmentId === null || $unitId === null || $lineId === null) {
                continue;
            }
            $result[$shipmentId][] = ['id' => $unitId, 'line_id' => $lineId];
        }

        return $result;
    }

    /**
     * Conjunto de ids de bultos YA entregados por envío (unión de delivered_unit_ids de sus entregas).
     * Tolerante: si la tabla/columna no está disponible, devuelve vacío (todo pendiente).
     *
     * @param  list<string>                       $ids
     * @return array<string, array<string, true>>
     */
    private function deliveredUnitIds(array $ids): array
    {
        try {
            $rows = $this->connection->table('execution_deliveries')
                ->whereIn('shipment_id', $ids)
                ->whereNotNull('delivered_unit_ids')
                ->get(['shipment_id', 'delivered_unit_ids']);
        } catch (Throwable) {
            return [];
        }

        $result = [];
        foreach ($rows as $row) {
            /** @var \stdClass $row */
            $shipmentId = self::str($row->shipment_id ?? null);
            if ($shipmentId === null) {
                continue;
            }

            $raw = $row->delivered_unit_ids;
            if (is_string($raw)) {
                $raw = json_decode($raw, true);
            }
            if (!is_array($raw)) {
                continue;
            }

            foreach ($raw as $unitId) {
                $unitId = self::str($unitId);
                if ($unitId !== null) {
                    $result[$shipmentId][$unitId] = true;
                }
            }
        }

        return $result;
    }

    /** Normaliza a string no vacío o null. */
    private static function str(mixed $value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
