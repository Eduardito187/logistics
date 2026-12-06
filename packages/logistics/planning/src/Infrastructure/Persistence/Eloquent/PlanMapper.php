<?php

declare(strict_types=1);

namespace Logistics\Planning\Infrastructure\Persistence\Eloquent;

use DateTimeImmutable;
use DateTimeInterface;
use Logistics\Planning\Domain\Model\DeliveryPlan;
use Logistics\Planning\Domain\Model\PlannedStop;
use Logistics\Planning\Domain\ValueObject\Eta;
use Logistics\Planning\Domain\ValueObject\LoadLane;
use Logistics\Planning\Domain\ValueObject\PlanDate;
use Logistics\Planning\Domain\ValueObject\PlanId;
use Logistics\Planning\Domain\ValueObject\PlannedStopId;
use Logistics\Planning\Domain\ValueObject\PlanStatus;
use Logistics\Planning\Domain\ValueObject\RouteGeometry;
use Logistics\Planning\Domain\ValueObject\ServiceLevel;
use Logistics\Planning\Domain\ValueObject\StopSequence;

/**
 * Traduce entre el agregado DeliveryPlan y sus filas Eloquent. Toda la conversión a/desde primitivos
 * vive acá, para que ni el dominio ni el repositorio conozcan la forma de las tablas.
 */
final class PlanMapper
{
    /**
     * @return array<string, mixed>
     */
    public function toPlanRow(DeliveryPlan $plan): array
    {
        $geometry = $plan->geometry();

        return [
            'id' => $plan->id()->toString(),
            'plan_date' => $plan->date()->toString(),
            'vehicle_id' => $plan->vehicleId(),
            'status' => $plan->status()->value,
            'route_geometry' => $geometry?->toArray(),
            'route_distance_meters' => $geometry?->distanceMeters,
            'route_duration_seconds' => $geometry?->durationSeconds,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toStopRow(DeliveryPlan $plan, PlannedStop $stop): array
    {
        $eta = $stop->eta();
        $lane = $stop->lane();

        return [
            'id' => $stop->id()->toString(),
            'plan_id' => $plan->id()->toString(),
            'shipment_id' => $stop->shipmentId(),
            'order_reference' => $stop->orderReference(),
            'customer_name' => $stop->customerName(),
            'address' => $stop->address(),
            'service_level' => $stop->serviceLevel()->value,
            'priority' => $stop->serviceLevel()->priority(),
            'sequence' => $stop->sequence()->value,
            'eta' => $eta?->arrivalAt->format(DateTimeInterface::ATOM),
            'eta_minutes' => $eta?->minutesFromDeparture,
            'lane' => $lane?->label,
        ];
    }

    /**
     * Reconstruye el agregado completo (con sus paradas) desde sus filas.
     */
    public function toDomain(PlanRecord $record): DeliveryPlan
    {
        $stops = [];
        foreach ($record->stops as $stopRecord) {
            $stops[] = $this->toStopDomain($stopRecord);
        }

        return DeliveryPlan::reconstitute(
            PlanId::fromString($record->id),
            PlanDate::fromString($record->plan_date),
            $record->vehicle_id,
            PlanStatus::fromLoose($record->status),
            $stops,
            $this->toGeometry($record),
        );
    }

    /**
     * Reconstruye la geometría de la ruta desde la columna jsonb, tolerando datos ausentes o mal formados
     * (devuelve null sin romper la lectura del plan).
     */
    private function toGeometry(PlanRecord $record): ?RouteGeometry
    {
        $geometry = $record->route_geometry;
        if (!is_array($geometry)) {
            return null;
        }

        return RouteGeometry::fromArray($geometry);
    }

    private function toStopDomain(PlannedStopRecord $record): PlannedStop
    {
        $eta = null;
        if ($record->eta !== null && $record->eta_minutes !== null) {
            $eta = Eta::at(new DateTimeImmutable($record->eta), $record->eta_minutes);
        }

        $lane = $record->lane !== null ? LoadLane::of($record->lane) : null;

        return PlannedStop::reconstitute(
            PlannedStopId::fromString($record->id),
            $record->shipment_id,
            StopSequence::of($record->sequence),
            $eta,
            $lane,
            $record->order_reference,
            $record->customer_name,
            $record->address,
            // Tolerante con las paradas viejas (sin columna o sin dato): caen en Standard.
            ServiceLevel::fromShipment($record->service_level),
        );
    }
}
