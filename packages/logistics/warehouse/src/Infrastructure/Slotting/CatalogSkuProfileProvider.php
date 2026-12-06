<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Slotting;

use Illuminate\Support\Facades\DB;
use Logistics\Inventory\Application\Query\GetSkuVelocity\GetSkuVelocity;
use Logistics\Inventory\Application\ReadModel\SkuVelocityView;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Warehouse\Domain\Contract\SkuProfileProvider;
use Logistics\Warehouse\Domain\ValueObject\SkuProfile;
use Throwable;

/**
 * Adaptador del perfil de SKU para el slotting (OLA VI, F11.3). Reúne, de solo lectura y sin acoplar dominios:
 *   - del catálogo (`commerce_products`, por `canonical_sku`): la prioridad operativa (hot/normal) y las
 *     medidas físicas (volumen unitario derivado de L×A×H/1e6);
 *   - de inventory (vía QueryBus → GetSkuVelocity): la clase de rotación ABC (A/B/C) real, calculada del
 *     ledger de salidas con el MISMO corte Pareto del dashboard (A ≤ 80% acumulado, B ≤ 95%, C el resto).
 *
 * TOLERANTE y degradable: cada fuente va en su propio try/catch. Si el catálogo no está → prioridad Normal y
 * sin dims; si inventory no está, falla o el SKU no se movió en el rango → clase null. El slotting nunca se
 * bloquea por falta de datos (regla (a) de cercanía se omite si no hay clase ni flag caliente).
 *
 * Rendimiento: se llama por sugerencia de put-away (un SKU a la vez), así una lectura de velocity por llamada
 * es aceptable; no hay bucle N+1.
 */
final class CatalogSkuProfileProvider implements SkuProfileProvider
{
    public function __construct(
        private readonly QueryBus $queryBus,
    ) {}

    public function profileFor(string $sku, ?string $nodeId = null): SkuProfile
    {
        $sku = trim($sku);
        if ($sku === '') {
            return SkuProfile::normal();
        }

        [$priority, $unitVolumeM3, $unitWeightKg] = $this->catalogFacts($sku);

        return SkuProfile::of(
            $priority,
            $this->velocityClass($sku, $nodeId),
            $unitVolumeM3,
            $unitWeightKg,
        );
    }

    /**
     * Prioridad y medidas unitarias desde el catálogo. Degrada a (normal, null, null) si no hay fila o la
     * lectura falla (tabla ausente, base no disponible en una prueba pura, etc.).
     *
     * @return array{0: string, 1: ?float, 2: ?float} [priority, unitVolumeM3, unitWeightKg]
     */
    private function catalogFacts(string $sku): array
    {
        try {
            $row = DB::table('commerce_products')
                ->where('canonical_sku', $sku)
                ->first(['priority', 'weight_kg', 'length_cm', 'width_cm', 'height_cm']);
        } catch (Throwable) {
            return [SkuProfile::PRIORITY_NORMAL, null, null];
        }

        if ($row === null) {
            return [SkuProfile::PRIORITY_NORMAL, null, null];
        }

        return [
            is_string($row->priority ?? null) ? $row->priority : SkuProfile::PRIORITY_NORMAL,
            $this->unitVolumeM3($row->length_cm ?? null, $row->width_cm ?? null, $row->height_cm ?? null),
            $this->toFloat($row->weight_kg ?? null),
        ];
    }

    /**
     * Clase de rotación ABC real del SKU (A/B/C) desde inventory, o null si inventory no está, la query falla
     * o el SKU no tuvo salida en el rango por defecto. Acota al nodo (= almacén de inventory) cuando se pasa.
     * No reclasifica: consume `abcClass` tal como lo calcula GetSkuVelocity (corte Pareto del dashboard).
     */
    private function velocityClass(string $sku, ?string $nodeId): ?string
    {
        try {
            $views = $this->queryBus->ask(new GetSkuVelocity(warehouseId: $nodeId));
        } catch (Throwable) {
            return null;
        }

        if (!is_array($views)) {
            return null;
        }

        foreach ($views as $view) {
            if ($view instanceof SkuVelocityView && $view->sku === $sku) {
                return $view->abcClass;
            }
        }

        return null;
    }

    /**
     * Volumen unitario en m³ (L×A×H/1e6) si están las tres dimensiones (cm); null si falta alguna.
     */
    private function unitVolumeM3(mixed $lengthCm, mixed $widthCm, mixed $heightCm): ?float
    {
        $l = $this->toFloat($lengthCm);
        $w = $this->toFloat($widthCm);
        $h = $this->toFloat($heightCm);
        if ($l === null || $w === null || $h === null) {
            return null;
        }

        return $l * $w * $h / 1_000_000;
    }

    /**
     * Convierte un valor de columna decimal (string/num) a float positivo, o null si no es un número > 0.
     */
    private function toFloat(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            $number = (float) $value;
        } elseif (is_string($value) && is_numeric($value)) {
            $number = (float) $value;
        } else {
            return null;
        }

        return $number > 0.0 ? $number : null;
    }
}
