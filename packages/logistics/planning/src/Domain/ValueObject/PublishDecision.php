<?php

declare(strict_types=1);

namespace Logistics\Planning\Domain\ValueObject;

/**
 * Resultado de la PUERTA DE PUBLICACIÓN (PublishGate): si un plan propuesto puede publicarse solo, o si se
 * RETIENE para revisión humana con la lista de motivos legibles. Dato puro e inmutable.
 *
 * Lleva además el SCORE de confianza calculado (0..1) y el desglose por componente (señales de calidad del
 * plan), para poder registrar y MEDIR cada decisión (auto vs manual) sin recalcular nada afuera.
 *
 * @phpstan-type ConfidenceComponents array{stops: float, vehicle: float, occupancy: float}
 */
final readonly class PublishDecision
{
    /**
     * @param list<string>         $reasons
     * @param ConfidenceComponents $components
     */
    private function __construct(
        public bool $publishable,
        public array $reasons,
        public float $confidence,
        public array $components,
    ) {}

    /**
     * El plan pasa el gate: se publica sin intervención.
     *
     * @param ConfidenceComponents $components
     */
    public static function publish(float $confidence, array $components): self
    {
        return new self(true, [], $confidence, $components);
    }

    /**
     * El plan NO pasa: queda propuesto y se alerta al planificador con los motivos.
     *
     * @param list<string>         $reasons
     * @param ConfidenceComponents $components
     */
    public static function hold(array $reasons, float $confidence, array $components): self
    {
        return new self(false, array_values($reasons), $confidence, $components);
    }
}
