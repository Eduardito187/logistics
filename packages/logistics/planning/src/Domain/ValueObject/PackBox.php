<?php

declare(strict_types=1);

namespace Logistics\Planning\Domain\ValueObject;

use Logistics\Planning\Domain\Exception\PlanningException;

/**
 * Una caja física a cargar, vista por el empaque volumétrico: sus medidas L×A×H en centímetros y cuántas
 * unidades iguales hay. Las medidas son OPCIONALES (null): una caja sin alguna medida no se puede empacar
 * geométricamente y obliga a degradar a la heurística kg/m3 (ver VolumetricPacker).
 *
 * Dato puro, inmutable. Lo aporta quien conoce el bulto (dimensiones del catálogo); planificación no
 * consulta otros contextos desde el dominio.
 */
final readonly class PackBox
{
    private function __construct(
        public ?float $lengthCm,
        public ?float $widthCm,
        public ?float $heightCm,
        public int $quantity,
    ) {}

    public static function of(
        ?float $lengthCm = null,
        ?float $widthCm = null,
        ?float $heightCm = null,
        int $quantity = 1,
    ): self {
        if ($quantity < 1) {
            throw PlanningException::because("la cantidad de la caja debe ser al menos 1: {$quantity}");
        }
        foreach (['largo' => $lengthCm, 'ancho' => $widthCm, 'alto' => $heightCm] as $nombre => $valor) {
            if ($valor !== null && $valor <= 0.0) {
                throw PlanningException::because("dimensión de caja inválida ({$nombre}): {$valor}");
            }
        }

        return new self($lengthCm, $widthCm, $heightCm, $quantity);
    }

    /**
     * ¿La caja trae sus tres medidas? Solo entonces se puede empacar geométricamente.
     */
    public function isComplete(): bool
    {
        return $this->lengthCm !== null && $this->widthCm !== null && $this->heightCm !== null;
    }
}
