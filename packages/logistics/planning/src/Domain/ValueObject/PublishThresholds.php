<?php

declare(strict_types=1);

namespace Logistics\Planning\Domain\ValueObject;

use Logistics\Planning\Domain\Exception\PlanningException;

/**
 * Umbrales de la PUERTA DE PUBLICACIÓN automática (PublishGate, Fase 3.2): bajo qué condiciones un plan
 * PROPUESTO puede publicarse sin intervención humana. Dato puro e inmutable derivado de la configuración
 * (sección «Planning › Automation»), para que la decisión sea testeable sin leer config dentro del dominio.
 *
 * - `maxOccupancy`: ocupación máxima admitida (ratio carga/capacidad, 1.0 = 100 %); por encima el camión
 *   está sobrecargado y el plan se RETIENE para revisión. 0 o menos desactiva la verificación.
 * - `minOccupancy`: ocupación mínima para publicar (ratio); por debajo el plan se RETIENE (camión casi
 *   vacío, probablemente conviene consolidar). 0 lo desactiva (comportamiento por defecto).
 * - `requireVehicleAvailable`: exige que el vehículo del plan siga DISPONIBLE/APTO para la fecha; si no,
 *   el plan se retiene (el camión salió de servicio, venció un documento, etc.).
 *
 * CONFIANZA (B1, roadmap 2026): además de los cortes duros de arriba, la puerta calcula un SCORE de
 * confianza del plan (0..1) y solo auto-publica si alcanza `minConfidence`. Esto sube la barra del
 * auto-publish: no basta con "no violar ninguna regla", el plan tiene que ser LO BASTANTE bueno.
 *
 * - `minConfidence`: confianza mínima (ratio 0..1) para auto-publicar. El DEFAULT de configuración es
 *   > 1.0 (inalcanzable), de modo que la confianza NUNCA habilita el auto-publish hasta que el dueño baje
 *   el umbral a propósito (auto-publish conservador por defecto, ADR 012).
 * - `idealOccupancy`: ocupación "ideal" (ratio) donde la confianza por carga vale 1.0; la confianza
 *   decae en rampa hacia los bordes de la banda de ocupación (camión muy vacío o al borde de la sobrecarga
 *   bajan la confianza). Se recorta dentro de la banda activa.
 * - `unknownOccupancyConfidence`: confianza de la dimensión ocupación cuando NO se conoce la capacidad del
 *   camión (no se puede medir el llenado); valor neutro configurable (default 0.5).
 */
final readonly class PublishThresholds
{
    private function __construct(
        public float $maxOccupancy,
        public float $minOccupancy,
        public bool $requireVehicleAvailable,
        public float $minConfidence,
        public float $idealOccupancy,
        public float $unknownOccupancyConfidence,
    ) {}

    /**
     * Construye los umbrales validando los rangos. La ocupación mínima no puede superar a la máxima cuando
     * ambas están activas (sería imposible publicar nada). La confianza mínima y la confianza de ocupación
     * desconocida se validan como ratios no negativos; la confianza de ocupación desconocida se recorta a
     * [0, 1] (no tiene sentido fuera de ese rango).
     */
    public static function of(
        float $maxOccupancy,
        float $minOccupancy,
        bool $requireVehicleAvailable,
        float $minConfidence = 1.01,
        float $idealOccupancy = 0.85,
        float $unknownOccupancyConfidence = 0.5,
    ): self {
        if ($minOccupancy < 0.0) {
            throw PlanningException::because('la ocupación mínima no puede ser negativa');
        }
        if ($maxOccupancy > 0.0 && $minOccupancy > 0.0 && $minOccupancy > $maxOccupancy) {
            throw PlanningException::because('la ocupación mínima no puede superar a la máxima');
        }
        if ($minConfidence < 0.0) {
            throw PlanningException::because('la confianza mínima no puede ser negativa');
        }
        if ($idealOccupancy < 0.0) {
            throw PlanningException::because('la ocupación ideal no puede ser negativa');
        }

        return new self(
            $maxOccupancy,
            $minOccupancy,
            $requireVehicleAvailable,
            $minConfidence,
            $idealOccupancy,
            max(0.0, min(1.0, $unknownOccupancyConfidence)),
        );
    }
}
