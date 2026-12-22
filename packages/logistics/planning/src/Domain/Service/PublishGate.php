<?php

declare(strict_types=1);

namespace Logistics\Planning\Domain\Service;

use Logistics\Planning\Domain\ValueObject\PlanStatus;
use Logistics\Planning\Domain\ValueObject\PublishDecision;
use Logistics\Planning\Domain\ValueObject\PublishThresholds;

/**
 * PUERTA DE PUBLICACIÓN automática (Fase 3.2, R3.4): decide si un plan PROPUESTO puede publicarse sin
 * intervención, o si se retiene para que el planificador lo revise. Servicio de dominio PURO: recibe los
 * hechos ya resueltos (estado, paradas, ocupación, aptitud del vehículo) y los umbrales; no hace I/O ni
 * conoce otros contextos. Así es trivialmente testeable y determinista.
 *
 * La decisión es conservadora: cualquier motivo que no se cumpla RETIENE el plan (ADR 012: el auto-planner
 * asiste, no reemplaza al humano). Acumula TODOS los motivos para que la alerta sea accionable de una vez.
 *
 * CONFIANZA (B1): además de los cortes duros, la puerta calcula un SCORE de confianza del plan (0..1) a
 * partir de las señales ya disponibles y solo auto-publica si alcanza `minConfidence`. El score es
 * determinista y está documentado en {@see confidence()}: es el MÍNIMO entre las sub-señales (la dimensión
 * más débil gobierna), criterio deliberadamente conservador. El score y su desglose viajan en la
 * PublishDecision para poder registrarse y medir auto vs manual.
 */
final readonly class PublishGate
{
    /**
     * Evalúa un plan contra los umbrales. La ocupación (ratio carga/capacidad por kg y por m3) llega null
     * cuando no se conoce la capacidad del camión: en ese caso no se puede verificar y no retiene por eso.
     */
    public function evaluate(
        PlanStatus $status,
        int $stopCount,
        ?float $occupancyKg,
        ?float $occupancyM3,
        bool $vehicleAvailable,
        PublishThresholds $thresholds,
    ): PublishDecision {
        $reasons = [];

        if ($status !== PlanStatus::Proposed) {
            $reasons[] = "el plan no está propuesto (estado actual: {$status->value})";
        }

        if ($stopCount <= 0) {
            $reasons[] = 'el plan no tiene paradas asignadas';
        }

        $vehicleOk = !$thresholds->requireVehicleAvailable || $vehicleAvailable;
        if (!$vehicleOk) {
            $reasons[] = 'el vehículo del plan ya no está disponible o apto para la fecha';
        }

        $occupancy = $this->peakOccupancy($occupancyKg, $occupancyM3);
        if ($occupancy !== null) {
            if ($thresholds->maxOccupancy > 0.0 && $occupancy > $thresholds->maxOccupancy) {
                $reasons[] = sprintf(
                    'el camión está sobrecargado (ocupación %.0f %% supera el máximo %.0f %%)',
                    $occupancy * 100,
                    $thresholds->maxOccupancy * 100,
                );
            }
            if ($thresholds->minOccupancy > 0.0 && $occupancy < $thresholds->minOccupancy) {
                $reasons[] = sprintf(
                    'el camión va por debajo de la ocupación mínima (%.0f %% < %.0f %%)',
                    $occupancy * 100,
                    $thresholds->minOccupancy * 100,
                );
            }
        }

        // Score de confianza y su desglose (determinista). Se calcula SIEMPRE, incluso cuando hay cortes
        // duros, para poder registrar la señal de calidad del plan.
        $components = $this->components($stopCount, $occupancy, $vehicleOk, $thresholds);
        $confidence = min($components['stops'], $components['vehicle'], $components['occupancy']);

        // Corte por confianza: aunque no haya ningún motivo duro, el plan solo se auto-publica si el score
        // alcanza el mínimo configurado (por defecto inalcanzable → auto-publish conservador).
        if ($confidence < $thresholds->minConfidence) {
            $reasons[] = sprintf(
                'la confianza del plan (%.0f %%) no alcanza el mínimo para auto-publicar (%.0f %%)',
                $confidence * 100,
                $thresholds->minConfidence * 100,
            );
        }

        return $reasons === []
            ? PublishDecision::publish($confidence, $components)
            : PublishDecision::hold($reasons, $confidence, $components);
    }

    /**
     * Desglose de confianza por dimensión, cada una en [0, 1]:
     *
     * - `stops`: 1.0 si el plan tiene al menos una parada asignada; 0.0 si no.
     * - `vehicle`: 1.0 si el vehículo está apto (o la regla no lo exige); 0.0 si se exige y no lo está.
     * - `occupancy`: calidad del llenado del camión (ver {@see occupancyConfidence()}).
     *
     * @return array{stops: float, vehicle: float, occupancy: float}
     */
    private function components(
        int $stopCount,
        ?float $occupancy,
        bool $vehicleOk,
        PublishThresholds $thresholds,
    ): array {
        return [
            'stops' => $stopCount > 0 ? 1.0 : 0.0,
            'vehicle' => $vehicleOk ? 1.0 : 0.0,
            'occupancy' => $this->occupancyConfidence($occupancy, $thresholds),
        ];
    }

    /**
     * Confianza por OCUPACIÓN (ratio carga/capacidad), en [0, 1] y determinista:
     *
     * - Si no se conoce la capacidad (ocupación null): se usa `unknownOccupancyConfidence` (valor neutro
     *   configurable), porque no se puede medir el llenado.
     * - Si se conoce: rampa triangular dentro de la banda activa [lower, upper], con pico 1.0 en la
     *   ocupación "ideal" (`idealOccupancy`, recortada a la banda) y caída lineal hacia cada borde:
     *     · lower = minOccupancy si está activa (>0), si no 0.0.
     *     · upper = maxOccupancy si está activa (>0), si no 1.0.
     *   Un camión en el ideal da 1.0; muy vacío (hacia lower) o al borde de la sobrecarga (hacia upper)
     *   da menos confianza; en o fuera de los bordes da 0.0. Así premia el llenado sano y desconfía de los
     *   extremos, de forma transparente y tuneable por configuración.
     */
    private function occupancyConfidence(?float $occupancy, PublishThresholds $thresholds): float
    {
        if ($occupancy === null) {
            return $thresholds->unknownOccupancyConfidence;
        }

        $lower = $thresholds->minOccupancy > 0.0 ? $thresholds->minOccupancy : 0.0;
        $upper = $thresholds->maxOccupancy > 0.0 ? $thresholds->maxOccupancy : 1.0;

        // Banda degenerada (no hay rango útil): no se puede discriminar, confianza plena por ocupación.
        if ($upper <= $lower) {
            return 1.0;
        }

        if ($occupancy <= $lower || $occupancy >= $upper) {
            return 0.0;
        }

        $ideal = max($lower, min($upper, $thresholds->idealOccupancy));

        if ($occupancy <= $ideal) {
            $span = $ideal - $lower;

            return $span > 0.0 ? ($occupancy - $lower) / $span : 1.0;
        }

        $span = $upper - $ideal;

        return $span > 0.0 ? ($upper - $occupancy) / $span : 1.0;
    }

    /**
     * Ocupación de referencia del camión: la MAYOR entre la de kg y la de m3 (la dimensión que más llena el
     * camión manda). Null si no se conoce ninguna.
     */
    private function peakOccupancy(?float $occupancyKg, ?float $occupancyM3): ?float
    {
        $values = array_values(array_filter(
            [$occupancyKg, $occupancyM3],
            static fn (?float $value): bool => $value !== null,
        ));

        if ($values === []) {
            return null;
        }

        return max($values);
    }
}
