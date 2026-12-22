<?php

declare(strict_types=1);

namespace Logistics\Outbox\Application\EventLog;

/**
 * Traduce el `event_name` técnico de un evento de dominio (p. ej. `shipments.shipment_delivered`) a una
 * etiqueta legible en inglés para el Event Log de soporte (p. ej. "Shipment delivered").
 *
 * Funciona en dos pasos: un mapa curado para los eventos más frecuentes y, para todo lo demás, un
 * humanizador por convención — toma el último segmento tras el punto, reemplaza `_` por espacio y capitaliza
 * la primera letra. Así cualquier evento nuevo sale legible sin tocar este mapa.
 *
 * PHP puro, sin estado: no memoriza nada (octane-safe).
 */
final class EventNameLabeler
{
    /**
     * Mapa curado evento → etiqueta en inglés. Lo no listado cae al humanizador por convención.
     *
     * @var array<string, string>
     */
    private const LABELS = [
        'network.node_registered' => 'Node registered',
        'shipments.shipment_accepted' => 'Shipment accepted',
        'shipments.shipment_delivered' => 'Shipment delivered',
        'execution.shipment_prepared' => 'Shipment prepared',
        'execution.delivery_issue_reported' => 'Delivery issue reported',
        'execution.proof_of_delivery_recorded' => 'Proof of delivery recorded',
        'execution.delivery_failed' => 'Delivery failed',
        'execution.node_reception_reconciled' => 'Node reception reconciled',
        'planning.plan_generated' => 'Delivery plan generated',
        'planning.auto_plan_requested' => 'Auto-planning requested',
        'planning.plan_published' => 'Plan published',
        'tracking.shipment_placed_on_route' => 'Placed on route',
        'tracking.status_changed' => 'Tracking status changed',
        'tracking.shipment_corrected' => 'Status manually corrected',
        'tracking.tracking_opened' => 'Tracking opened',
        'labels.labels_emitted' => 'Labels emitted',
        'fleet.vehicle_status_changed' => 'Vehicle status changed',
        'fleet.crew_assembled' => 'Crew assembled',
        'fleet.crew_vehicle_changed' => 'Crew vehicle changed',
        'fleet.crew_disbanded' => 'Crew disbanded',
        'inventory.stock_received' => 'Stock received',
        'notifications.notification_queued' => 'Notification queued',
        'promise.promise_expired' => 'Delivery promise expired',
        'sap.stock_transfer_posted' => 'Stock transfer posted to SAP',
        'telemetry.alert_raised' => 'Telemetry alert raised',
        'telemetry.trip_started' => 'Trip started',
        'telemetry.trip_completed' => 'Trip completed',
    ];

    public function label(string $eventName): string
    {
        $eventName = trim($eventName);
        if ($eventName === '') {
            return 'Event';
        }

        if (isset(self::LABELS[$eventName])) {
            return self::LABELS[$eventName];
        }

        return $this->humanize($eventName);
    }

    /**
     * Humaniza por convención: último segmento tras el punto, `_` → espacio, primera letra en mayúscula.
     */
    private function humanize(string $eventName): string
    {
        $last = $eventName;
        $pos = strrpos($eventName, '.');
        if ($pos !== false) {
            $last = substr($eventName, $pos + 1);
        }

        return ucfirst(str_replace('_', ' ', $last));
    }
}
