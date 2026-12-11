<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Service;

use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\ValueObject\BinLoad;

/**
 * Invariante de CAPACIDAD del bin (W-005/W-078): al sumar stock (put-away/ajuste/locate/transferencia), la
 * carga resultante no puede superar el peso ni el volumen máximos declarados del bin.
 *
 * PHP puro y DETERMINISTA. Política del dominio (decisión de negocio): el exceso es un AVISO DURO (lanza
 * excepción y aborta la operación), nunca un ajuste silencioso. Es conservadora y retrocompatible: sólo
 * bloquea cuando el bin DECLARA esa capacidad Y el incremento es medible (dimensión del catálogo conocida);
 * si falta cualquiera de los dos lados, no restringe (como el slotting, que sólo descarta un bin cuando
 * ambos lados se conocen). Un `epsilon` absorbe el ruido de punto flotante al comparar.
 */
final class BinCapacityGuard
{
    /** Tolerancia para comparaciones de punto flotante (kg y m³). */
    private const float EPSILON = 1e-6;

    /**
     * Verifica que agregar `$addedWeightKg` / `$addedVolumeM3` a la carga actual del bin no exceda su
     * capacidad. Lanza `WarehouseException` (RFC 7807 422) si la excede.
     */
    public function assertFits(BinLoad $load, ?float $addedWeightKg, ?float $addedVolumeM3): void
    {
        if ($load->maxWeightKg !== null && $addedWeightKg !== null
            && $load->usedWeightKg + $addedWeightKg > $load->maxWeightKg + self::EPSILON) {
            throw WarehouseException::because(sprintf(
                'El bin excedería su capacidad de peso: %.3f kg usados + %.3f kg = %.3f kg sobre un máximo de %.3f kg.',
                $load->usedWeightKg,
                $addedWeightKg,
                $load->usedWeightKg + $addedWeightKg,
                $load->maxWeightKg,
            ));
        }

        if ($load->maxVolumeM3 !== null && $addedVolumeM3 !== null
            && $load->usedVolumeM3 + $addedVolumeM3 > $load->maxVolumeM3 + self::EPSILON) {
            throw WarehouseException::because(sprintf(
                'El bin excedería su capacidad de volumen: %.4f m³ usados + %.4f m³ = %.4f m³ sobre un máximo de %.4f m³.',
                $load->usedVolumeM3,
                $addedVolumeM3,
                $load->usedVolumeM3 + $addedVolumeM3,
                $load->maxVolumeM3,
            ));
        }
    }
}
