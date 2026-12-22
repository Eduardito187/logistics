<?php

declare(strict_types=1);

namespace Logistics\FleetOps\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Resumen del barrido de anomalías de combustible (C4): se detectaron cargas/tramos inusuales por regla. Se
 * emite un único evento al outbox; el relay lo entrega a notificaciones para avisar al supervisor (principio
 * 4: nada de I/O externo síncrono en el barrido). El barrido es DETECTIVE: no ajusta ni corrige nada.
 */
final readonly class FleetFuelAnomaliesDetected extends BaseDomainEvent
{
    /**
     * @param array<string, int>                                                                                                                $bySeverity conteo por severidad
     * @param list<array{vehicle_id: string, refuel_id: string|null, type: string, severity: string, reason: string, refueled_at: string|null}> $items
     */
    public function __construct(
        string $aggregateId,
        public string $asOf,
        public int $total,
        public array $bySeverity,
        public array $items,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'fleetops.fuel_anomalies_detected';
    }

    public function payload(): array
    {
        return [
            'as_of' => $this->asOf,
            'total' => $this->total,
            'by_severity' => $this->bySeverity,
            'items' => $this->items,
        ];
    }
}
