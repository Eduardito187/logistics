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
    ) {}

    public static function of(
        string $sku,
        string $label,
        ?float $lengthCm = null,
        ?float $widthCm = null,
        ?float $heightCm = null,
        ?float $weightKg = null,
        int $quantity = 1,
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

        return new self(trim($sku), trim($label), $lengthCm, $widthCm, $heightCm, $weightKg, $quantity);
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
