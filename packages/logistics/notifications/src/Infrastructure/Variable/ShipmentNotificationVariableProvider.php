<?php

declare(strict_types=1);

namespace Logistics\Notifications\Infrastructure\Variable;

use DateTimeImmutable;
use Illuminate\Container\Container;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Database\ConnectionResolverInterface;
use Logistics\Notifications\Domain\Contract\NotificationVariableProvider;
use Logistics\Notifications\Domain\ValueObject\MessageType;
use stdClass;
use Throwable;

/**
 * Implementación del proveedor de variables: arma el mapa de interpolación desde los datos reales del
 * envío y del tracking, leyendo por nombre de tabla con el query builder (no acopla contra los modelos
 * Eloquent de otros packages).
 *
 * - {{order}}      ← shipments.external_id (referencia humana del pedido); si falta, la referencia de la
 *                    orden. NUNCA el UUID interno del envío (si no hay referencia humana, la clave se omite).
 * - {{order_reference}} ← shipments.order_reference, o tracking_shipments.order_reference, o la parte de
 *                    external_id antes de '#n:' (multishipping). Se omite si no hay referencia humana.
 * - {{customer}}   ← shipments.customer_name.
 * - {{address}}    ← shipments.address_text (+ address_reference entre paréntesis si existe).
 * - {{stops}}      ← tracking_shipments.remaining_stops (paradas que faltan antes de la entrega).
 * - {{eta}}        ← tracking_shipments.eta (hora estimada, formateada legible).
 * - {{tracking_url}} ← URL ABSOLUTA de la página pública de seguimiento (/t/{token}, ruta
 *                    `tracking.public.page`). El token opaco solo aparece DENTRO de la URL.
 * - {{city}}       ← shipments.city (ciudad de destino, para el aviso de coordinación de llegada).
 * - {{carrier_name}}    ← carriers.contact_name (o carriers.name si no hay contacto); solo en el aviso de
 *                    coordinación de llegada (ArrivedAtCityCoordination). El carrier se resuelve por el
 *                    tramo third_party del itinerario o por el viaje del transportista del envío.
 * - {{carrier_contact}} ← carriers.contact_phone (teléfono para coordinar la entrega), mismas reglas.
 *
 * Es tolerante y degrada sin romper: si una tabla no existe o la consulta falla, deja las claves
 * correspondientes vacías para no filtrar marcadores ni cortar el envío. El tipo de mensaje se recibe
 * para poder variar el set de variables en el futuro (p. ej. no resolver tracking en mensajes previos
 * a la ruta), pero hoy todas las claves se arman igual porque las ausentes quedan vacías.
 */
final readonly class ShipmentNotificationVariableProvider implements NotificationVariableProvider
{
    public function __construct(
        private ConnectionResolverInterface $db,
        private string $etaFormat = 'Y-m-d H:i',
        private ?UrlGenerator $urls = null,
    ) {}

    public function variablesFor(string $shipmentId, MessageType $messageType): array
    {
        $variables = [];

        $shipment = $this->shipmentRow($shipmentId);
        $tracking = $this->trackingRow($shipmentId);

        $orderReference = $this->humanReference($shipment, $tracking);
        if ($orderReference !== null) {
            $variables['order_reference'] = $orderReference;
        }

        if ($shipment !== null) {
            // {{order}}: referencia humana del pedido; si falta, la referencia de la orden. Nunca un UUID
            // (texto de cara al cliente): se corta el sufijo de retiro '#n:{nodo}' que lleva el id del nodo.
            $rawExternalId = $this->stringOrNull($shipment->external_id ?? null);
            $externalId = $rawExternalId !== null
                ? $this->notUuid($this->stringOrNull(explode('#n:', $rawExternalId, 2)[0]))
                : null;
            $order = $externalId ?? $orderReference;
            if ($order !== null) {
                $variables['order'] = $order;
            }

            $customer = $this->stringOrNull($shipment->customer_name ?? null);
            if ($customer !== null) {
                $variables['customer'] = $customer;
            }

            $address = $this->composeAddress(
                $this->stringOrNull($shipment->address_text ?? null),
                $this->stringOrNull($shipment->address_reference ?? null),
            );
            if ($address !== null) {
                $variables['address'] = $address;
            }

            $city = $this->stringOrNull($shipment->city ?? null);
            if ($city !== null) {
                $variables['city'] = $city;
            }
        }

        if ($tracking !== null) {
            if (isset($tracking->remaining_stops) && is_numeric($tracking->remaining_stops)) {
                $variables['stops'] = (string) max(0, (int) $tracking->remaining_stops);
            }

            $eta = $this->formatEta($this->stringOrNull($tracking->eta ?? null));
            if ($eta !== null) {
                $variables['eta'] = $eta;
            }

            $token = $this->stringOrNull($tracking->token ?? null);
            $url = $token !== null ? $this->trackingUrl($token) : null;
            if ($url !== null) {
                $variables['tracking_url'] = $url;
            }
        }

        // Datos del transportista: solo para el aviso de coordinación de llegada (evita lecturas extra en
        // el resto de los avisos, que no los usan). Degrada a null si no se puede resolver el carrier.
        if ($messageType === MessageType::ArrivedAtCityCoordination) {
            $variables = array_merge($variables, $this->carrierVariables($shipmentId));
        }

        return $variables;
    }

    /**
     * Variables del transportista (contacto para coordinar la entrega) resueltas por lectura cruzada
     * tolerante: ubica el carrier del envío y lee su nombre de contacto y teléfono. Devuelve un mapa vacío
     * si no hay carrier o la consulta falla, para no filtrar marcadores ni cortar el envío.
     *
     * @return array<string, string>
     */
    private function carrierVariables(string $shipmentId): array
    {
        $carrierId = $this->carrierIdForShipment($shipmentId);
        if ($carrierId === null) {
            return [];
        }

        $carrier = $this->carrierRow($carrierId);
        if ($carrier === null) {
            return [];
        }

        $variables = [];

        // {{carrier_name}}: nombre de contacto del transportista; si falta, la razón social del carrier.
        $name = $this->stringOrNull($carrier->contact_name ?? null) ?? $this->stringOrNull($carrier->name ?? null);
        if ($name !== null) {
            $variables['carrier_name'] = $name;
        }

        $contact = $this->stringOrNull($carrier->contact_phone ?? null);
        if ($contact !== null) {
            $variables['carrier_contact'] = $contact;
        }

        return $variables;
    }

    /**
     * Resuelve el carrier del envío: primero por el tramo tercerizado (third_party) de su itinerario y, si
     * no hay, por el viaje del transportista al que está asignado. Null si no se puede resolver o falla.
     */
    private function carrierIdForShipment(string $shipmentId): ?string
    {
        return $this->carrierIdFromLeg($shipmentId) ?? $this->carrierIdFromTrip($shipmentId);
    }

    /**
     * Carrier del tramo tercerizado del envío (shipment_legs.haulage_mode = 'third_party'). Toma el de
     * menor `seq` (primer tramo tercerizado). Null si no existe o la consulta falla.
     */
    private function carrierIdFromLeg(string $shipmentId): ?string
    {
        try {
            /** @var stdClass|null $row */
            $row = $this->db->connection()
                ->table('shipment_legs')
                ->where('shipment_id', $shipmentId)
                ->where('haulage_mode', 'third_party')
                ->whereNotNull('carrier_id')
                ->orderBy('seq')
                ->first(['carrier_id']);

            return $row !== null ? $this->stringOrNull($row->carrier_id ?? null) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Carrier del viaje del transportista al que está asignado el envío (carrier_trip_shipments →
     * carrier_trips). Toma el viaje más reciente. Null si no existe o la consulta falla.
     */
    private function carrierIdFromTrip(string $shipmentId): ?string
    {
        try {
            /** @var stdClass|null $row */
            $row = $this->db->connection()
                ->table('carrier_trip_shipments')
                ->join('carrier_trips', 'carrier_trips.id', '=', 'carrier_trip_shipments.trip_id')
                ->where('carrier_trip_shipments.shipment_id', $shipmentId)
                ->orderByDesc('carrier_trips.scheduled_at')
                ->first(['carrier_trips.carrier_id as carrier_id']);

            return $row !== null ? $this->stringOrNull($row->carrier_id ?? null) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Lee la fila del transportista (nombre, contacto). Null si no existe o la consulta falla.
     *
     * @return stdClass|null
     */
    private function carrierRow(string $carrierId): ?object
    {
        try {
            /** @var stdClass|null $row */
            $row = $this->db->connection()
                ->table('carriers')
                ->where('id', $carrierId)
                ->first(['name', 'contact_name', 'contact_phone']);

            return $row;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Referencia humana de la orden (agrupa los envíos del multishipping): la del envío, la del
     * seguimiento o la parte de external_id antes de '#n:'. Null si no hay ninguna que no sea un UUID.
     *
     * Los rows salen de `->first([columnas])` (stdClass): el acceso a sus propiedades está exento en PHPStan.
     */
    private function humanReference(?stdClass $shipment, ?stdClass $tracking): ?string
    {
        $candidates = [
            $shipment !== null ? $shipment->order_reference : null,
            $tracking !== null ? $tracking->order_reference : null,
        ];

        $externalId = $this->stringOrNull($shipment !== null ? $shipment->external_id : null);
        if ($externalId !== null) {
            $candidates[] = explode('#n:', $externalId, 2)[0];
        }

        foreach ($candidates as $candidate) {
            $value = $this->notUuid($this->stringOrNull($candidate));
            if ($value !== null) {
                return $value;
            }
        }

        return null;
    }

    /**
     * URL absoluta de la página pública de seguimiento para el token. Usa la ruta con nombre del contexto
     * tracking; si no está registrada (contexto no cargado), arma la ruta conocida `/t/{token}`. La base
     * sale de APP_URL en workers/colas. Null si no se puede generar.
     */
    private function trackingUrl(string $token): ?string
    {
        $urls = $this->urlGenerator();
        if ($urls === null) {
            return null;
        }

        try {
            return $urls->route('tracking.public.page', ['token' => $token], true);
        } catch (Throwable) {
            return $this->fallbackTrackingUrl($urls, $token);
        }
    }

    /**
     * Generador de URLs inyectado o, si no hay, el del contenedor. Null si no se puede resolver.
     */
    private function urlGenerator(): ?UrlGenerator
    {
        try {
            return $this->urls ?? Container::getInstance()->make(UrlGenerator::class);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Ruta conocida `/t/{token}` cuando la ruta con nombre no está registrada. Null si tampoco se puede armar.
     */
    private function fallbackTrackingUrl(UrlGenerator $urls, string $token): ?string
    {
        try {
            return $urls->to('/t/'.rawurlencode($token));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Descarta valores con forma de UUID: nunca se muestran al cliente (regla del dueño).
     */
    private function notUuid(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) === 1
            ? null
            : $value;
    }

    /**
     * Lee la fila del envío (referencia, cliente, dirección). Null si no existe o la consulta falla.
     *
     * @return stdClass|null
     */
    private function shipmentRow(string $shipmentId): ?object
    {
        try {
            /** @var stdClass|null $row */
            $row = $this->db->connection()
                ->table('shipments')
                ->where('id', $shipmentId)
                ->first(['external_id', 'order_reference', 'customer_name', 'address_text', 'address_reference', 'city']);

            return $row;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Lee la fila de tracking del envío (paradas restantes, ETA, token público, referencia de la orden).
     * Null si no existe o la consulta falla.
     *
     * @return stdClass|null
     */
    private function trackingRow(string $shipmentId): ?object
    {
        try {
            /** @var stdClass|null $row */
            $row = $this->db->connection()
                ->table('tracking_shipments')
                ->where('shipment_id', $shipmentId)
                ->first(['remaining_stops', 'eta', 'token', 'order_reference']);

            return $row;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Compone la dirección legible: texto principal y, si hay referencia, la agrega entre paréntesis.
     */
    private function composeAddress(?string $text, ?string $reference): ?string
    {
        if ($text === null) {
            return $reference;
        }
        if ($reference === null) {
            return $text;
        }

        return "{$text} ({$reference})";
    }

    /**
     * Formatea la ETA a un texto legible. Tolera valores nulos, timestamps de base y strings sueltos:
     * si no se puede interpretar como fecha, devuelve el valor crudo; si está vacío, null.
     */
    private function formatEta(?string $eta): ?string
    {
        if ($eta === null) {
            return null;
        }

        try {
            return (new DateTimeImmutable($eta))->format($this->etaFormat);
        } catch (Throwable) {
            return $eta;
        }
    }

    /**
     * Normaliza un valor a string no vacío (trim) o null.
     */
    private function stringOrNull(mixed $value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
