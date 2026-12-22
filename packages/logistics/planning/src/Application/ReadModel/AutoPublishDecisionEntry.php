<?php

declare(strict_types=1);

namespace Logistics\Planning\Application\ReadModel;

use DateTimeImmutable;

/**
 * Un asiento de la BITÁCORA de auto-publicación (B1): la foto de la decisión tomada sobre UN plan propuesto
 * en una corrida de auto-publish. Forma primitiva (sin objetos de dominio) para persistir/consultar y medir
 * auto vs manual. Inmutable.
 *
 * - `published`: true si el plan pasó el gate y se auto-publicó; false si quedó RETENIDO para revisión.
 * - `confidence`: score de confianza calculado (0..1).
 * - `minConfidence`: umbral vigente en la corrida (0..1), para saber contra qué se comparó.
 * - `components`: desglose de señales (stops/vehicle/occupancy), cada una 0..1.
 * - `reasons`: motivos de retención (vacío si se publicó).
 *
 * @phpstan-type ConfidenceComponents array{stops: float, vehicle: float, occupancy: float}
 */
final readonly class AutoPublishDecisionEntry
{
    /**
     * @param ConfidenceComponents $components
     * @param list<string>         $reasons
     */
    public function __construct(
        public string $planId,
        public string $planDate,
        public string $vehicleId,
        public bool $published,
        public float $confidence,
        public float $minConfidence,
        public array $components,
        public array $reasons,
        public DateTimeImmutable $decidedAt,
    ) {}
}
