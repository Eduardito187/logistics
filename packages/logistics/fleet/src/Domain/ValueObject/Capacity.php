<?php

declare(strict_types=1);

namespace Logistics\Fleet\Domain\ValueObject;

use Logistics\Fleet\Domain\Exception\FleetException;

/**
 * Capacidad de carga de un vehículo: peso en kilogramos y volumen en metros cúbicos.
 *
 * El peso se guarda como entero de kilogramos (no admite fracciones de kilo) para que las sumas de
 * capacidad sean exactas; el volumen es decimal con tres decimales (hasta el litro). Ambos no pueden
 * ser negativos. El dominio no decide qué carga entra en el camión; eso es de planning.
 *
 * Opcionalmente lleva las dimensiones INTERIORES del cajón de carga (L×A×H, en centímetros), que usa el
 * empaque volumétrico (F11.5). Son nullable: los vehículos sin medidas declaradas siguen válidos y el
 * empaque degrada a la heurística kg/m³. Si vienen, deben ser positivas.
 */
final readonly class Capacity
{
    private function __construct(
        public int $kilograms,
        public float $cubicMeters,
        public ?float $cargoLengthCm = null,
        public ?float $cargoWidthCm = null,
        public ?float $cargoHeightCm = null,
    ) {}

    /**
     * @param int        $kilograms     peso máximo en kilogramos (entero, >= 0)
     * @param float      $cubicMeters   volumen máximo en metros cúbicos (>= 0)
     * @param float|null $cargoLengthCm largo interior del cajón en cm (> 0 si se declara)
     * @param float|null $cargoWidthCm  ancho interior del cajón en cm (> 0 si se declara)
     * @param float|null $cargoHeightCm alto interior del cajón en cm (> 0 si se declara)
     */
    public static function of(
        int $kilograms,
        float $cubicMeters,
        ?float $cargoLengthCm = null,
        ?float $cargoWidthCm = null,
        ?float $cargoHeightCm = null,
    ): self {
        if ($kilograms < 0) {
            throw FleetException::because("La capacidad en kg no puede ser negativa: {$kilograms}.");
        }
        if ($cubicMeters < 0.0) {
            throw FleetException::because("La capacidad en m³ no puede ser negativa: {$cubicMeters}.");
        }
        // Las dimensiones del cajón son opcionales; si se declaran, deben ser positivas.
        foreach (['largo' => $cargoLengthCm, 'ancho' => $cargoWidthCm, 'alto' => $cargoHeightCm] as $nombre => $valor) {
            if ($valor !== null && $valor <= 0.0) {
                throw FleetException::because("La dimensión del cajón ({$nombre}) debe ser positiva: {$valor}.");
            }
        }

        return new self(
            $kilograms,
            round($cubicMeters, 3),
            $cargoLengthCm !== null ? round($cargoLengthCm, 2) : null,
            $cargoWidthCm !== null ? round($cargoWidthCm, 2) : null,
            $cargoHeightCm !== null ? round($cargoHeightCm, 2) : null,
        );
    }

    /**
     * Capacidad cero: útil como punto de partida al sumar o para vehículos sin carga declarada.
     */
    public static function zero(): self
    {
        return new self(0, 0.0);
    }

    /**
     * @return array{kg: int, m3: float}
     */
    public function toArray(): array
    {
        return ['kg' => $this->kilograms, 'm3' => $this->cubicMeters];
    }
}
