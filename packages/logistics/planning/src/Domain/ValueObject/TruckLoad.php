<?php

declare(strict_types=1);

namespace Logistics\Planning\Domain\ValueObject;

/**
 * Resultado del empaque para UN camión: el vehículo, el departamento al que quedó ligado y los pedidos
 * que le tocaron (todavía SIN rutear; el orden fino lo pone después el motor de rutas por cercanía).
 *
 * Es un dato puro de salida del DailyPlanComposer; el runner lo convierte en un DeliveryPlan.
 *
 * `packingMethod` reporta cómo se validó la carga: 'volumetric' si se usó el empaque geométrico real
 * (había medidas L×A×H del cajón y de todos los bultos) o 'heuristic' si se decidió por kg/m3. Es un dato
 * de reportería; por defecto 'heuristic' (comportamiento de siempre cuando no hay dimensiones).
 */
final readonly class TruckLoad
{
    /**
     * @param list<DeliveryCandidate> $candidates
     */
    public function __construct(
        public string $vehicleId,
        public ?string $departmentId,
        public array $candidates,
        public float $usedKg,
        public float $usedM3,
        public string $packingMethod = PackResult::METHOD_HEURISTIC,
    ) {}

    public function stopCount(): int
    {
        return count($this->candidates);
    }
}
