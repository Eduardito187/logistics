<?php

declare(strict_types=1);

namespace Logistics\Planning\Domain\ValueObject;

use Logistics\Planning\Domain\Exception\PlanningException;

/**
 * Un ítem a cargar en el camión visto por el planificador de carga 3D (TruckLoadPlanner): una caja física
 * con su SKU, su etiqueta legible (nombre del producto), sus medidas L×A×H en CENTÍMETROS, su peso por
 * unidad en kilos y cuántas unidades iguales hay.
 *
 * Las medidas y el peso son OPCIONALES (null): un ítem sin las tres medidas no se puede ubicar en 3D y
 * cae a "no colocado" (sin dimensiones). Es un dato puro, inmutable; las medidas las aporta quien conoce
 * el bulto (catálogo), nunca el dominio.
 *
 * Para la estiba LIFO por ruta (TR-003) y multi-destino (TR-004) lleva la PARADA de entrega a la que
 * pertenece: `stopSequence` (1 = primera parada en entregarse; null si no está planificada) y
 * `destinationLabel` (texto legible del destino, p. ej. el cliente). Para las restricciones físicas
 * (TR-002) lleva banderas de estiba con defaults seguros cuando el catálogo no las informa: `fragile`
 * (no soporta peso encima), `stackable` (se puede apilar algo encima), `rotatable` (se puede girar 90° en
 * el plano) y `maxStackWeightKg` (carga máxima que admite encima; null = sin límite conocido).
 */
final readonly class LoadItem
{
    private function __construct(
        public string $sku,
        public string $label,
        public ?float $lengthCm,
        public ?float $widthCm,
        public ?float $heightCm,
        public ?float $weightKg,
        public int $quantity,
        public ?int $stopSequence,
        public string $destinationLabel,
        public bool $fragile,
        public bool $stackable,
        public bool $rotatable,
        public ?float $maxStackWeightKg,
    ) {}

    public static function of(
        string $sku,
        string $label,
        ?float $lengthCm = null,
        ?float $widthCm = null,
        ?float $heightCm = null,
        ?float $weightKg = null,
        int $quantity = 1,
        ?int $stopSequence = null,
        string $destinationLabel = '',
        bool $fragile = false,
        bool $stackable = true,
        bool $rotatable = true,
        ?float $maxStackWeightKg = null,
    ): self {
        if ($quantity < 1) {
            throw PlanningException::because("la cantidad del ítem debe ser al menos 1: {$quantity}");
        }
        foreach (['largo' => $lengthCm, 'ancho' => $widthCm, 'alto' => $heightCm] as $nombre => $valor) {
            if ($valor !== null && $valor <= 0.0) {
                throw PlanningException::because("dimensión del ítem inválida ({$nombre}): {$valor}");
            }
        }
        if ($weightKg !== null && $weightKg < 0.0) {
            throw PlanningException::because("peso del ítem inválido (no puede ser negativo): {$weightKg}");
        }
        if ($maxStackWeightKg !== null && $maxStackWeightKg < 0.0) {
            throw PlanningException::because("carga máxima apilable inválida (no puede ser negativa): {$maxStackWeightKg}");
        }
        if ($stopSequence !== null && $stopSequence < 1) {
            throw PlanningException::because("la secuencia de parada debe ser al menos 1: {$stopSequence}");
        }

        return new self(
            trim($sku),
            trim($label),
            $lengthCm,
            $widthCm,
            $heightCm,
            $weightKg,
            $quantity,
            $stopSequence,
            trim($destinationLabel),
            $fragile,
            $stackable,
            $rotatable,
            $maxStackWeightKg,
        );
    }

    /**
     * ¿El ítem trae sus tres medidas L×A×H? Solo entonces se puede ubicar geométricamente en 3D.
     */
    public function hasDimensions(): bool
    {
        return $this->lengthCm !== null && $this->widthCm !== null && $this->heightCm !== null;
    }

    /**
     * Volumen de UNA unidad en cm³ (0 si falta alguna medida).
     */
    public function unitVolumeCm3(): float
    {
        if (!$this->hasDimensions()) {
            return 0.0;
        }

        return (float) $this->lengthCm * (float) $this->widthCm * (float) $this->heightCm;
    }
}
