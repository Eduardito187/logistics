<?php

declare(strict_types=1);

namespace Logistics\Planning\Infrastructure\Adapter;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Logistics\Planning\Application\Contract\TruckLoadDataProvider;
use Logistics\Planning\Application\ReadModel\TruckLoadData;
use Logistics\Planning\Domain\ValueObject\LoadItem;
use Throwable;

/**
 * Implementación del puerto TruckLoadDataProvider leyendo, de solo lectura y en LOTE, los contextos que
 * conoce la Infrastructure: Flota (`fleet_vehicles`), Planificación (`planning_plans`,
 * `planning_plan_stops`), Envíos (`shipment_lines`) y Catálogo (`commerce_products`).
 *
 * Qué arma: la foto del cajón del vehículo + los bultos del plan de ese día agrupados por SKU (una caja por
 * producto, con la cantidad total), con sus medidas L×A×H y su peso leídos del catálogo. Contrato
 * cross-context solo por nombres de tabla/columna (sin composer require), igual que ShipmentBoxReader.
 *
 * Tolerante en cada paso (try/catch → degrada): si una tabla no existe o una consulta falla, ese dato
 * queda vacío y la página no se rompe. Un bulto sin medidas en el catálogo queda sin dimensiones y el
 * planificador lo marca como "no colocado". Devuelve null solo si el vehículo no existe.
 */
final class DbTruckLoadDataProvider implements TruckLoadDataProvider
{
    /** Tope de ids por consulta whereIn. */
    private const CHUNK_SIZE = 500;

    public function forVehicleAndDate(string $vehicleId, string $planDate): ?TruckLoadData
    {
        $vehicle = $this->vehicle($vehicleId);
        if ($vehicle === null) {
            return null;
        }

        $planId = $this->planId($vehicleId, $planDate);
        $planExists = $planId !== null;

        $items = $planId === null ? [] : $this->itemsForPlan($planId);

        return new TruckLoadData(
            plate: $vehicle['plate'],
            cargoLengthCm: $vehicle['cargo_l'],
            cargoWidthCm: $vehicle['cargo_w'],
            cargoHeightCm: $vehicle['cargo_h'],
            capacityKg: $vehicle['capacity_kg'],
            capacityM3: $vehicle['capacity_m3'],
            items: $items,
            planExists: $planExists,
        );
    }

    /**
     * Foto del cajón del vehículo. Null si no existe o la consulta falla.
     *
     * @return array{plate: string, cargo_l: float|null, cargo_w: float|null, cargo_h: float|null, capacity_kg: float, capacity_m3: float}|null
     */
    private function vehicle(string $vehicleId): ?array
    {
        if (trim($vehicleId) === '') {
            return null;
        }

        try {
            $row = DB::table('fleet_vehicles')
                ->where('id', $vehicleId)
                ->first(['plate', 'capacity_kg', 'capacity_m3', 'cargo_length_cm', 'cargo_width_cm', 'cargo_height_cm']);
        } catch (Throwable) {
            return null;
        }

        if ($row === null) {
            return null;
        }

        $data = (array) $row;

        return [
            'plate' => isset($data['plate']) && is_scalar($data['plate']) ? (string) $data['plate'] : '',
            'cargo_l' => $this->floatOrNull($data['cargo_length_cm'] ?? null),
            'cargo_w' => $this->floatOrNull($data['cargo_width_cm'] ?? null),
            'cargo_h' => $this->floatOrNull($data['cargo_height_cm'] ?? null),
            'capacity_kg' => $this->floatOrNull($data['capacity_kg'] ?? null) ?? 0.0,
            'capacity_m3' => $this->floatOrNull($data['capacity_m3'] ?? null) ?? 0.0,
        ];
    }

    /**
     * Id del plan de ese camión para ese día (unique por plan_date + vehicle_id). Null si no hay o falla.
     */
    private function planId(string $vehicleId, string $planDate): ?string
    {
        try {
            $row = DB::table('planning_plans')
                ->where('vehicle_id', $vehicleId)
                ->whereDate('plan_date', $planDate)
                ->first(['id']);
        } catch (Throwable) {
            return null;
        }

        if ($row === null) {
            return null;
        }

        $data = (array) $row;

        return isset($data['id']) && is_scalar($data['id']) ? (string) $data['id'] : null;
    }

    /**
     * Bultos del plan agrupados por PARADA + SKU (una caja por producto y destino, con su cantidad total),
     * con medidas y peso del catálogo, y la parada de entrega a la que pertenecen (para la estiba LIFO y la
     * cobertura por destino). Lee las paradas → envíos → líneas en lote y une con el catálogo por
     * canonical_sku.
     *
     * @return list<LoadItem>
     */
    private function itemsForPlan(string $planId): array
    {
        $stops = $this->stops($planId);
        if ($stops === []) {
            return [];
        }

        // Las claves numéricas se vuelven int en PHP: se normalizan a string para las consultas por lote.
        $shipmentIds = array_values(array_unique(array_map(
            static fn (int | string $id): string => (string) $id,
            array_keys($stops),
        )));

        // Líneas de los envíos del plan, agregadas por PARADA + SKU: cantidad y un nombre legible por SKU.
        // La clave combina la secuencia de parada y el SKU para no mezclar el mismo producto de dos destinos.
        /** @var array<string, array{sku: string, name: string, sequence: int|null, destination: string, qty: int}> $byStopSku */
        $byStopSku = [];
        foreach (array_chunk($shipmentIds, self::CHUNK_SIZE) as $chunk) {
            foreach ($this->lines($chunk) as $line) {
                $sku = $line['sku'];
                if ($sku === '') {
                    continue;
                }
                $stop = $stops[$line['shipment_id']] ?? ['sequence' => null, 'destination' => ''];
                $key = ($stop['sequence'] ?? 0).'|'.$sku;
                if (!isset($byStopSku[$key])) {
                    $byStopSku[$key] = [
                        'sku' => $sku,
                        'name' => $line['name'],
                        'sequence' => $stop['sequence'],
                        'destination' => $stop['destination'],
                        'qty' => 0,
                    ];
                }
                $byStopSku[$key]['qty'] += $line['qty'];
                if ($byStopSku[$key]['name'] === '' && $line['name'] !== '') {
                    $byStopSku[$key]['name'] = $line['name'];
                }
            }
        }

        if ($byStopSku === []) {
            return [];
        }

        /** @var array<string, true> $skuSet */
        $skuSet = [];
        foreach ($byStopSku as $agg) {
            $skuSet[$agg['sku']] = true;
        }
        // Las claves numéricas se vuelven int en PHP: se normalizan a string para el catálogo.
        $specs = $this->catalogSpecs(array_map(static fn (int | string $sku): string => (string) $sku, array_keys($skuSet)));

        $items = [];
        foreach ($byStopSku as $agg) {
            if ($agg['qty'] < 1) {
                continue;
            }
            $sku = $agg['sku'];
            $spec = $specs[$sku] ?? null;
            // Nombre del catálogo primero; si no, el nombre de la línea; nunca vacío (cae al propio SKU).
            $name = $spec['name'] ?? '';
            if ($name === '') {
                $name = $agg['name'];
            }
            if ($name === '') {
                $name = $sku;
            }

            $items[] = LoadItem::of(
                sku: $sku,
                label: $name,
                lengthCm: $spec['length_cm'] ?? null,
                widthCm: $spec['width_cm'] ?? null,
                heightCm: $spec['height_cm'] ?? null,
                weightKg: $spec['weight_kg'] ?? null,
                quantity: $agg['qty'],
                stopSequence: $agg['sequence'],
                destinationLabel: $agg['destination'],
                fragile: $spec['fragile'] ?? false,
                stackable: $spec['stackable'] ?? true,
                rotatable: $spec['rotatable'] ?? true,
                maxStackWeightKg: $spec['max_stack_weight_kg'] ?? null,
            );
        }

        // Orden estable por parada + etiqueta para que la lista no dependa del orden del hash del agrupado.
        // usort conserva la lista (claves 0..n), así que no hace falta array_values.
        usort($items, static fn (LoadItem $a, LoadItem $b): int => [$a->stopSequence ?? 0, $a->label, $a->sku] <=> [$b->stopSequence ?? 0, $b->label, $b->sku]);

        return $items;
    }

    /**
     * Paradas del plan: map shipment_id → {secuencia de entrega, destino legible}. El destino es el nombre
     * del cliente o, en su defecto, la referencia del pedido (nunca un UUID). Tolerante: vacío si falla.
     *
     * @return array<string, array{sequence: int|null, destination: string}>
     */
    private function stops(string $planId): array
    {
        try {
            $rows = DB::table('planning_plan_stops')
                ->where('plan_id', $planId)
                ->get(['shipment_id', 'sequence', 'customer_name', 'order_reference']);
        } catch (Throwable) {
            return [];
        }

        /** @var array<string, array{sequence: int|null, destination: string}> $stops */
        $stops = [];
        foreach ($rows as $row) {
            $data = (array) $row;
            $shipmentId = isset($data['shipment_id']) && is_scalar($data['shipment_id']) ? (string) $data['shipment_id'] : '';
            if ($shipmentId === '') {
                continue;
            }
            $customer = isset($data['customer_name']) && is_scalar($data['customer_name']) ? trim((string) $data['customer_name']) : '';
            $reference = isset($data['order_reference']) && is_scalar($data['order_reference']) ? trim((string) $data['order_reference']) : '';
            $stops[$shipmentId] = [
                'sequence' => isset($data['sequence']) && is_numeric($data['sequence']) ? (int) $data['sequence'] : null,
                'destination' => $customer !== '' ? $customer : $reference,
            ];
        }

        return $stops;
    }

    /**
     * Líneas (envío, sku, nombre, cantidad) de un lote de envíos. Tolerante: vacío si falla.
     *
     * @param  list<string>                                                          $shipmentIds
     * @return list<array{shipment_id: string, sku: string, name: string, qty: int}>
     */
    private function lines(array $shipmentIds): array
    {
        try {
            $rows = DB::table('shipment_lines')
                ->whereIn('shipment_id', $shipmentIds)
                ->get(['shipment_id', 'sku', 'product_name', 'quantity']);
        } catch (Throwable) {
            return [];
        }

        $lines = [];
        foreach ($rows as $row) {
            $data = (array) $row;
            $lines[] = [
                'shipment_id' => isset($data['shipment_id']) && is_scalar($data['shipment_id']) ? (string) $data['shipment_id'] : '',
                'sku' => isset($data['sku']) && is_scalar($data['sku']) ? trim((string) $data['sku']) : '',
                'name' => isset($data['product_name']) && is_scalar($data['product_name']) ? trim((string) $data['product_name']) : '',
                'qty' => isset($data['quantity']) && is_numeric($data['quantity']) ? (int) $data['quantity'] : 0,
            ];
        }

        return $lines;
    }

    /**
     * Medidas físicas, nombre y banderas de estiba del catálogo por canonical_sku, en lote. Tolerante:
     * vacío si el catálogo no está desplegado o la consulta falla (los bultos quedan sin dimensiones → no
     * colocados). Las banderas de estiba (fragile/stackable/rotatable/max_stack_weight_kg) son OPCIONALES:
     * solo se leen si la columna existe en el catálogo; si no, el planificador usa defaults seguros
     * (no frágil, apilable, rotable, sin límite de carga encima).
     *
     * @param  list<string>                                                                                                                                                                                                    $skus
     * @return array<string, array{name: string, length_cm: float|null, width_cm: float|null, height_cm: float|null, weight_kg: float|null, fragile: bool, stackable: bool, rotatable: bool, max_stack_weight_kg: float|null}>
     */
    private function catalogSpecs(array $skus): array
    {
        // Columnas de estiba opcionales que puede o no tener el catálogo (TR-002). Se detectan una vez.
        $hasFragile = $this->catalogHasColumn('fragile');
        $hasStackable = $this->catalogHasColumn('stackable');
        $hasRotatable = $this->catalogHasColumn('rotatable');
        $hasMaxStack = $this->catalogHasColumn('max_stack_weight_kg');

        $columns = ['canonical_sku', 'name', 'length_cm', 'width_cm', 'height_cm', 'weight_kg'];
        if ($hasFragile) {
            $columns[] = 'fragile';
        }
        if ($hasStackable) {
            $columns[] = 'stackable';
        }
        if ($hasRotatable) {
            $columns[] = 'rotatable';
        }
        if ($hasMaxStack) {
            $columns[] = 'max_stack_weight_kg';
        }

        $specs = [];
        foreach (array_chunk($skus, self::CHUNK_SIZE) as $chunk) {
            try {
                $rows = DB::table('commerce_products')
                    ->whereIn('canonical_sku', $chunk)
                    ->get($columns);
            } catch (Throwable) {
                return $specs;
            }

            foreach ($rows as $row) {
                $data = (array) $row;
                $sku = isset($data['canonical_sku']) && is_scalar($data['canonical_sku']) ? (string) $data['canonical_sku'] : '';
                if ($sku === '') {
                    continue;
                }
                $specs[$sku] = [
                    'name' => isset($data['name']) && is_scalar($data['name']) ? trim((string) $data['name']) : '',
                    'length_cm' => $this->floatOrNull($data['length_cm'] ?? null),
                    'width_cm' => $this->floatOrNull($data['width_cm'] ?? null),
                    'height_cm' => $this->floatOrNull($data['height_cm'] ?? null),
                    'weight_kg' => $this->floatOrNull($data['weight_kg'] ?? null),
                    'fragile' => $hasFragile && $this->boolFlag($data['fragile'] ?? null),
                    'stackable' => !$hasStackable || $this->boolFlag($data['stackable'] ?? null, true),
                    'rotatable' => !$hasRotatable || $this->boolFlag($data['rotatable'] ?? null, true),
                    'max_stack_weight_kg' => $hasMaxStack ? $this->floatOrNull($data['max_stack_weight_kg'] ?? null) : null,
                ];
            }
        }

        return $specs;
    }

    /**
     * ¿El catálogo tiene esta columna opcional de estiba? Tolerante: false si la tabla no existe o falla.
     */
    private function catalogHasColumn(string $column): bool
    {
        try {
            return Schema::hasColumn('commerce_products', $column);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Interpreta una bandera booleana del catálogo (1/0, true/false, "1"/"0"). Con valor nulo usa el default.
     */
    private function boolFlag(mixed $value, bool $default = false): bool
    {
        if ($value === null) {
            return $default;
        }
        if (is_bool($value)) {
            return $value;
        }
        if (is_numeric($value)) {
            return (int) $value === 1;
        }

        return $default;
    }

    private function floatOrNull(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }
}
