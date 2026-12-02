<?php

declare(strict_types=1);

namespace Logistics\Notifications\Domain\ValueObject;

use Logistics\Shared\Domain\Enum\CaseInsensitiveEnum;

/**
 * Tipo de mensaje que origina una notificación al cliente. Cada tipo puede tener su propia cascada de
 * canales (ver NotificationRulesProvider) y su propia plantilla por canal (MessageTemplate).
 *
 * El catálogo cubre el ciclo de vida del pedido de punta a punta: desde la compra exitosa hasta la
 * entrega o el recojo en tienda, pasando por los hitos logísticos (centro de distribución,
 * preparación, carga, ruta) y las excepciones (fallida, reprogramado, requiere firma).
 */
enum MessageType: string
{
    use CaseInsensitiveEnum;

    /** La compra se registró y cobró correctamente (origen del pedido). */
    case PurchaseConfirmed = 'PURCHASE_CONFIRMED';

    /** El pedido fue recibido y normalizado por la plataforma logística. */
    case OrderReceived = 'ORDER_RECEIVED';

    /** El pedido llegó al centro de distribución (CD). */
    case AtDistributionCenter = 'AT_DISTRIBUTION_CENTER';

    /** El pedido está en preparación/picking en el nodo. */
    case InPreparation = 'IN_PREPARATION';

    /** El pedido fue cargado al vehículo. */
    case Loaded = 'LOADED';

    /** El envío salió en ruta hacia el cliente. */
    case EnRoute = 'EN_ROUTE';

    /** El envío está por llegar / llegando (ventana corta, con paradas restantes). */
    case Arriving = 'ARRIVING';

    /** El envío fue entregado. */
    case Delivered = 'DELIVERED';

    /** Se pide al cliente su firma/confirmación para completar la entrega. */
    case RequiresSignature = 'REQUIRES_SIGNATURE';

    /** El intento de entrega falló (ausente, rechazo, dirección incorrecta…). */
    case Failed = 'FAILED';

    /** La entrega fue reprogramada para otra fecha/ventana. */
    case Rescheduled = 'RESCHEDULED';

    /** El chofer saltó la parada (vuelve más tarde): aviso de demora al cliente. */
    case DeliverySkipped = 'DELIVERY_SKIPPED';

    /** El envío sigue en ruta pero llegará con retraso (p. ej. por un incidente leve del camión). */
    case DelayedEnRoute = 'DELAYED_EN_ROUTE';

    /** Aviso interno al SUPERVISOR por un incidente de camión (avería/accidente) en ruta. */
    case SupervisorIncident = 'SUPERVISOR_INCIDENT';

    /** El pedido está listo para recojo en tienda/punto. */
    case ReadyForPickup = 'READY_FOR_PICKUP';

    /** El pedido fue recogido por el cliente en tienda/punto. */
    case PickedUp = 'PICKED_UP';

    /** Se pide al cliente confirmar su ubicación (dirección de baja confianza). */
    case ConfirmLocation = 'CONFIRM_LOCATION';

    /**
     * El tramo tercerizado llegó a la ciudad de destino: el pedido queda en coordinación y la
     * transportadora contactará al cliente para acordar la entrega final (OLA 2 — 2.2, evento
     * `carriers.carrier_trip_arrived`).
     */
    case ArrivedAtCityCoordination = 'ARRIVED_AT_CITY_COORDINATION';

    // --- Comercio (EC-F0-11): hitos del checkout y del pago, previos al ciclo logístico del envío. ---

    /** Comercio: se registró el pedido en el checkout; queda pendiente de pago. */
    case OrderPlaced = 'ORDER_PLACED';

    /** Comercio: el pago del pedido fue confirmado (capturado); ya se prepara. */
    case PaymentConfirmed = 'PAYMENT_CONFIRMED';

    /** Comercio: la pasarela rechazó el cobro del pago del pedido. */
    case PaymentFailed = 'PAYMENT_FAILED';
}
