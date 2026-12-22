<?php

declare(strict_types=1);

namespace Logistics\Tracking\Application\ReadModel;

use DateInterval;
use DateTimeImmutable;
use Logistics\Tracking\Domain\Model\ShipmentTracking;
use Logistics\Tracking\Domain\ValueObject\VisibleStatus;

/**
 * Modelo de lectura de la página PÚBLICA de rastreo (acceso por token).
 *
 * NO expone datos personales ni claves internas: nada de id de seguimiento, id de envío, token,
 * nombre o dirección del cliente. Solo lo que puede ver cualquiera con el enlace: estado, paradas
 * restantes, posición del envío en la ruta, ETA, última posición del camión, si ya llegó a la tienda de
 * retiro y un mensaje legible ("Tu pedido está a N paradas"). Si se cachea, se cachea su toArray() (regla 7).
 *
 * El mensaje va en ESPAÑOL a propósito: es copy orientado al cliente boliviano, no texto de admin.
 */
final readonly class PublicTrackingView
{
    /** Mensaje al cliente cuando su pedido con retiro en tienda ya llegó (reemplaza al del estado). */
    public const string READY_FOR_PICKUP_MESSAGE = 'Tu pedido ya está en la tienda. Puedes pasar a recogerlo.';

    /**
     * @param array{lat: float, lng: float, reported_at: string}|null $lastPosition
     * @param array{from: string, to: string}|null                    $etaWindow
     */
    public function __construct(
        public string $status,
        public int $remainingStops,
        public ?int $routePosition,
        public ?string $eta,
        public ?array $lastPosition,
        public string $stopsMessage,
        // ¿La última posición es "en vivo" (fresca dentro de la ventana) o solo la última conocida?
        // Null cuando no hay posición. Lo decide el QueryHandler con el Clock de la app.
        public ?bool $positionIsLive = null,
        // Momento (ISO 8601) en que el pedido llegó a su tienda de retiro; null si no llegó o no aplica.
        public ?string $atStoreAt = null,
        // ¿El cliente ya puede pasar a recogerlo? (llegó a la tienda y no está entregado/anulado/devuelto).
        public bool $readyForPickup = false,
        // Ventana de llegada legible (L1), derivada de la ETA predictiva de C3: { from, to } en ISO 8601
        // (± la ventana de incertidumbre alrededor de la hora estimada). Null si no hay ETA (fail-open).
        public ?array $etaWindow = null,
        // Procedencia de la ETA, SIN revelar el método interno: "predicted" (consciente de tráfico, C3),
        // "planned" (geométrica de respaldo) o null (sin ETA).
        public ?string $etaSource = null,
    ) {}

    public static function fromTracking(
        ShipmentTracking $tracking,
        ?bool $positionIsLive = null,
        ?ReadableEta $readableEta = null,
    ): self {
        $readyForPickup = $tracking->isReadyForPickup();

        // La ETA predictiva (C3) tiene prioridad sobre la ETA geométrica que el agregado pudiera traer:
        // si el lector la devuelve, manda; si no, se cae a la del agregado (hoy null en la mayoría) —
        // fail-open: sin ninguna de las dos, `eta`/`eta_window`/`eta_source` quedan en null.
        $eta = $readableEta !== null
            ? $readableEta->at->format(DateTimeImmutable::ATOM)
            : $tracking->eta()?->toIso8601();

        return new self(
            $tracking->status()->value,
            $tracking->remainingStops(),
            $tracking->routePosition()?->value,
            $eta,
            $tracking->lastPosition()?->toArray(),
            // Con el pedido ya en la tienda, el mensaje del estado (cargado, en camino…) deja de servirle
            // al cliente: manda el de retiro.
            $readyForPickup
                ? self::READY_FOR_PICKUP_MESSAGE
                : self::buildStopsMessage($tracking->status(), $tracking->remainingStops()),
            $tracking->lastPosition() === null ? null : $positionIsLive,
            $tracking->atStoreAt()?->format(DateTimeImmutable::ATOM),
            $readyForPickup,
            self::windowFrom($readableEta),
            $readableEta === null ? null : ($readableEta->trafficAware ? 'predicted' : 'planned'),
        );
    }

    /**
     * Ventana de llegada { from, to } (ISO 8601) a partir de la ETA legible: ± `windowMinutes` alrededor
     * de la hora estimada. Null si no hay ETA.
     *
     * @return array{from: string, to: string}|null
     */
    private static function windowFrom(?ReadableEta $readableEta): ?array
    {
        if ($readableEta === null) {
            return null;
        }

        $halfWidth = max(0, $readableEta->windowMinutes);
        $interval = new DateInterval('PT'.$halfWidth.'M');

        return [
            'from' => $readableEta->at->sub($interval)->format(DateTimeImmutable::ATOM),
            'to' => $readableEta->at->add($interval)->format(DateTimeImmutable::ATOM),
        ];
    }

    /**
     * Reconstruye la vista desde su forma primitiva ({@see toArray()}), que es lo que se guarda en el
     * caché de lectura. Devuelve null si faltan los campos obligatorios o tienen otro tipo (entrada
     * corrupta o de otra versión): el llamador descarta la entrada y relee de la base.
     *
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): ?self
    {
        $status = $data['status'] ?? null;
        $remainingStops = $data['remaining_stops'] ?? null;
        $stopsMessage = $data['stops_message'] ?? null;

        if (!is_string($status) || !is_int($remainingStops) || !is_string($stopsMessage)) {
            return null;
        }

        $routePosition = $data['route_position'] ?? null;
        $eta = $data['eta'] ?? null;
        $positionIsLive = $data['position_is_live'] ?? null;
        // Campos agregados después: una foto cacheada previa no los trae y se lee como «no llegó a la
        // tienda» (el guardado que marca la llegada invalida esa foto).
        $atStoreAt = $data['at_store_at'] ?? null;
        $readyForPickup = $data['ready_for_pickup'] ?? null;
        // Campos L1 (ETA legible): una foto cacheada previa no los trae y se lee como "sin ETA" (null),
        // hasta que la próxima relectura (TTL del caché) los repueble. No rompe el shape.
        $etaSource = $data['eta_source'] ?? null;

        return new self(
            $status,
            $remainingStops,
            is_int($routePosition) ? $routePosition : null,
            is_string($eta) ? $eta : null,
            self::positionFromArray($data['last_position'] ?? null),
            $stopsMessage,
            is_bool($positionIsLive) ? $positionIsLive : null,
            is_string($atStoreAt) && $atStoreAt !== '' ? $atStoreAt : null,
            $readyForPickup === true,
            self::windowFromArray($data['eta_window'] ?? null),
            is_string($etaSource) && $etaSource !== '' ? $etaSource : null,
        );
    }

    /**
     * Ventana de llegada desde su forma primitiva, o null si no vino o está incompleta.
     *
     * @return array{from: string, to: string}|null
     */
    private static function windowFromArray(mixed $window): ?array
    {
        if (!is_array($window)) {
            return null;
        }

        $from = $window['from'] ?? null;
        $to = $window['to'] ?? null;

        if (!is_string($from) || !is_string($to) || $from === '' || $to === '') {
            return null;
        }

        return ['from' => $from, 'to' => $to];
    }

    /**
     * Última posición desde su forma primitiva, o null si no vino o está incompleta.
     *
     * @return array{lat: float, lng: float, reported_at: string}|null
     */
    private static function positionFromArray(mixed $position): ?array
    {
        if (!is_array($position)) {
            return null;
        }

        $lat = $position['lat'] ?? null;
        $lng = $position['lng'] ?? null;
        $reportedAt = $position['reported_at'] ?? null;

        if (!is_numeric($lat) || !is_numeric($lng) || !is_string($reportedAt)) {
            return null;
        }

        return ['lat' => (float) $lat, 'lng' => (float) $lng, 'reported_at' => $reportedAt];
    }

    /**
     * Arma el mensaje al cliente según el estado y las paradas restantes. En español (copy de cliente).
     */
    private static function buildStopsMessage(VisibleStatus $status, int $remainingStops): string
    {
        return match ($status) {
            VisibleStatus::Pending => 'Recibimos tu pedido. Estamos esperando la confirmación del pago.',
            VisibleStatus::Processing => 'Pago confirmado. Estamos preparando tu pedido.',
            VisibleStatus::InProgress => 'Tu pedido está en preparación y pronto saldrá en ruta.',
            VisibleStatus::Loaded => 'Tu pedido ya está cargado en el camión.',
            VisibleStatus::HandedToCarrier => 'Tu pedido fue entregado a la transportadora para su envío al destino.',
            VisibleStatus::AtDestinationCoordinating => 'Tu pedido llegó a tu ciudad; el proveedor te contactará para coordinar la entrega.',
            VisibleStatus::OnTheWay => self::onTheWayMessage($remainingStops),
            VisibleStatus::Delivered => 'Tu pedido fue entregado.',
            VisibleStatus::PartiallyDelivered => 'Entregamos parte de tu pedido. El resto se entregará pronto.',
            VisibleStatus::Failed => 'No pudimos entregar tu pedido. Nos pondremos en contacto contigo.',
            VisibleStatus::Rescheduled => 'Tu entrega fue reprogramada. Te avisaremos la nueva fecha.',
            VisibleStatus::Cancelled => 'Tu pedido fue anulado.',
            VisibleStatus::Returned => 'Registramos la devolución de tu pedido.',
        };
    }

    /**
     * Mensaje de "en camino" en función de cuántas paradas faltan antes de la del cliente.
     */
    private static function onTheWayMessage(int $remainingStops): string
    {
        return match (true) {
            $remainingStops <= 0 => 'Tu pedido es la próxima parada.',
            $remainingStops === 1 => 'Tu pedido está a 1 parada.',
            default => "Tu pedido está a {$remainingStops} paradas.",
        };
    }

    /**
     * Etiqueta de estado legible para humanos (L1), en INGLÉS: es el texto fuente del vocabulario de
     * estados (y a la vez la clave es.json EN→ES que el admin/app traducen). Siempre presente (se deriva
     * del `status`), estable por estado. El payload sigue llevando `status` (código máquina) para que cada
     * cliente localice por su lado; esta etiqueta es la referencia canónica.
     *
     * NO se confunde con `stops_message` (copy de cliente, en español): aquella es la frase contextual
     * ("Tu pedido está a N paradas"), esta es el nombre corto del estado.
     */
    private static function statusLabel(string $status): string
    {
        return match ($status) {
            'PENDING' => 'Awaiting payment',
            'PROCESSING', 'IN_PROGRESS' => 'Preparing',
            'LOADED' => 'Loaded on the truck',
            'ON_THE_WAY' => 'On the way',
            'HANDED_TO_CARRIER' => 'Handed to carrier',
            'AT_DESTINATION_COORDINATING' => 'Arrived in your city',
            'PARTIALLY_DELIVERED' => 'Partially delivered',
            'DELIVERED' => 'Delivered',
            'FAILED' => 'Delivery failed',
            'CANCELLED' => 'Cancelled',
            'RESCHEDULED' => 'Rescheduled',
            'RETURNED' => 'Returned',
            // Estado desconocido (foto de otra versión): se devuelve el código tal cual, nunca se rompe.
            default => $status,
        };
    }

    /**
     * @return array{status: string, status_label: string, remaining_stops: int, route_position: int|null, eta: string|null, eta_window: array{from: string, to: string}|null, eta_source: string|null, last_position: array{lat: float, lng: float, reported_at: string}|null, position_is_live: bool|null, stops_message: string, at_store_at: string|null, ready_for_pickup: bool}
     */
    public function toArray(): array
    {
        return [
            'status' => $this->status,
            'status_label' => self::statusLabel($this->status),
            'remaining_stops' => $this->remainingStops,
            'route_position' => $this->routePosition,
            'eta' => $this->eta,
            'eta_window' => $this->etaWindow,
            'eta_source' => $this->etaSource,
            'last_position' => $this->lastPosition,
            'position_is_live' => $this->positionIsLive,
            'stops_message' => $this->stopsMessage,
            'at_store_at' => $this->atStoreAt,
            'ready_for_pickup' => $this->readyForPickup,
        ];
    }
}
