<?php

declare(strict_types=1);

namespace Logistics\Tracking\Domain\ValueObject;

use Logistics\Shared\Domain\Enum\CaseInsensitiveEnum;

/**
 * Estado visible del pedido tal como lo ve el cliente en la página pública de rastreo: un ciclo de vida
 * único y ordenado, desde que ingresa la orden hasta que se entrega (o se devuelve).
 *
 * Es un vocabulario propio y simplificado del contexto de seguimiento: NO es el estado interno del envío
 * ni el de ejecución, sino su proyección legible. Se alimenta de los hechos reales del sistema (pago,
 * etiqueta, carga, salida, entrega, cancelación, devolución) vía los reactores del outbox.
 *
 * Define además la MÁQUINA DE ESTADOS: `allowedNext()`/`canTransitionTo()` fijan las transiciones válidas
 * para que `ShipmentTracking::applyStatus()` rechace saltos no admitidos en el flujo.
 */
enum VisibleStatus: string
{
    use CaseInsensitiveEnum;

    /** Orden ingresada, esperando el pago. Todavía sin etiqueta. INICIAL. */
    case Pending = 'PENDING';

    /** Pago confirmado; en preparación. Todavía sin etiqueta. */
    case Processing = 'PROCESSING';

    /** En curso: se generó la etiqueta del pedido. */
    case InProgress = 'IN_PROGRESS';

    /** Cargada: el bulto ya está en el camión. */
    case Loaded = 'LOADED';

    /** En camino: el camión salió hacia el destino (absorbe "llegando"). */
    case OnTheWay = 'ON_THE_WAY';

    /**
     * Entregado a la transportadora: la carga salió del origen en manos de un transportista (viaje de
     * larga distancia entre corredores). NO es terminal: desde acá el pedido sigue hasta «en camino» en el
     * destino, se entrega, falla, se reprograma o se anula. Lo dispara `carriers.carrier_trip_started`.
     */
    case HandedToCarrier = 'HANDED_TO_CARRIER';

    /**
     * En destino, en coordinación: la carga del transportista llegó a la ciudad de destino y el proveedor
     * coordinará la entrega final con el cliente. NO es terminal: desde acá se entrega, falla o se
     * reprograma. Lo dispara `carriers.carrier_trip_arrived`.
     */
    case AtDestinationCoordinating = 'AT_DESTINATION_COORDINATING';

    /** Entrega parcial: se entregaron algunos bultos, quedan pendientes. No terminal. */
    case PartiallyDelivered = 'PARTIALLY_DELIVERED';

    /** Entregado al cliente (todos los bultos). */
    case Delivered = 'DELIVERED';

    /** Intento de entrega fallido (ausente, rechazo, dirección incorrecta…); admite reintento. */
    case Failed = 'FAILED';

    /** Anulada (sin pago, o anulada tras el pago antes de entregar). Terminal. */
    case Cancelled = 'CANCELLED';

    /** Reprogramada: cambió la fecha/lugar de entrega; vuelve al flujo por «procesando». */
    case Rescheduled = 'RESCHEDULED';

    /** Devuelta por el cliente tras la entrega. Terminal. */
    case Returned = 'RETURNED';

    /**
     * Transiciones admitidas desde este estado (la máquina de estados del ciclo de vida del pedido).
     * Regla del negocio: tras el pago y antes de entregar se puede reprogramar o anular; tras entregar,
     * devolver; una entrega fallida puede reintentarse (vuelve a «en camino») o reprogramarse.
     *
     * La ENTREGA y el FALLO se admiten desde cualquier estado EN CURSO —procesando, preparado, cargado, en
     * camino, reprogramado y hasta fallido (un reintento que entrega)—, NO desde PENDIENTE. Razón: el hecho de
     * entrega es la VERDAD del negocio (lo graba execution con su POD); el estado visible puede haber quedado
     * atrás porque un evento intermedio (preparado/cargado/salida) se perdió o llegó fuera de orden —el outbox se
     * congeló, o el inicio de ruta no emitió OnTheWay—. Verificado en terreno (2026-11-13): había entregas
     * DELIVERED en execution con el tracking atascado en PROCESSING/ON_THE_WAY porque la guardia vieja exigía la
     * secuencia estricta y descartaba el `ShipmentDelivered` en silencio (envío «Cargada»). PENDIENTE sí sigue
     * estricto a propósito: un pedido sin pago/procesamiento no puede figurar entregado; un «entregado desde
     * pendiente» es un dato ANÓMALO que se saltea (no un evento tardío de un flujo real). Solo los terminales
     * (Cancelada/Devuelta) bloquean todo. Recuperación de los ya atascados: `logistics:tracking:reconcile-from-execution`.
     *
     * @return list<self>
     */
    public function allowedNext(): array
    {
        return match ($this) {
            self::Pending => [self::Processing, self::Cancelled],
            self::Processing => [self::InProgress, self::HandedToCarrier, self::PartiallyDelivered, self::Delivered, self::Failed, self::Cancelled, self::Rescheduled],
            self::InProgress => [self::Loaded, self::OnTheWay, self::HandedToCarrier, self::PartiallyDelivered, self::Delivered, self::Failed, self::Cancelled, self::Rescheduled],
            self::Loaded => [self::OnTheWay, self::HandedToCarrier, self::PartiallyDelivered, self::Delivered, self::Failed, self::Cancelled, self::Rescheduled],
            self::OnTheWay => [self::HandedToCarrier, self::PartiallyDelivered, self::Delivered, self::Failed, self::Cancelled, self::Rescheduled],
            self::HandedToCarrier => [self::OnTheWay, self::AtDestinationCoordinating, self::PartiallyDelivered, self::Delivered, self::Failed, self::Rescheduled, self::Cancelled],
            self::AtDestinationCoordinating => [self::Delivered, self::Failed, self::Rescheduled],
            self::PartiallyDelivered => [self::Delivered, self::Failed, self::Rescheduled, self::Cancelled],
            self::Failed => [self::OnTheWay, self::PartiallyDelivered, self::Delivered, self::Rescheduled, self::Cancelled],
            self::Rescheduled => [self::Processing, self::PartiallyDelivered, self::Delivered, self::Failed],
            self::Delivered => [self::Returned],
            self::Cancelled, self::Returned => [],
        };
    }

    /** ¿Es válido pasar de este estado al dado? (idempotencia: igual→igual la decide el agregado). */
    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedNext(), true);
    }

    /**
     * Traduce el tipo de un evento de ejecución normalizado al estado visible correspondiente.
     *
     * Devuelve null cuando el evento no afecta el estado visible: la proyección simplemente lo ignora,
     * en vez de fallar, porque el read model solo refleja los hechos que le interesan.
     */
    public static function fromExecutionEvent(string $executionEventType): ?self
    {
        return match ($executionEventType) {
            'execution.shipment_prepared', 'execution.prepared' => self::InProgress,
            'execution.shipment_loaded' => self::Loaded,
            // El camión salió: hecho propio (lo dispara el chofer al iniciar la ruta) ⇒ en camino.
            // "arriving" se fusiona en en-camino (no es un estado separado del ciclo).
            'execution.shipment_departed', 'execution.shipment_dispatched', 'execution.dispatched', 'execution.on_the_way', 'execution.shipment_arriving', 'execution.arriving' => self::OnTheWay,
            'execution.shipment_partially_delivered' => self::PartiallyDelivered,
            'execution.shipment_delivered', 'execution.delivered' => self::Delivered,
            'execution.delivery_failed', 'execution.failed' => self::Failed,
            default => null,
        };
    }

    /**
     * Un estado terminal ya no cambia: el pedido llegó a su fin (anulado o devuelto). Entregado NO es
     * terminal (puede pasar a devuelto) ni fallido (puede reintentarse).
     */
    public function isTerminal(): bool
    {
        return $this === self::Cancelled || $this === self::Returned;
    }

    /**
     * Etiqueta corta del estado, de cara al CLIENTE. Va en ESPAÑOL a propósito: es copy orientado al
     * cliente boliviano (la página pública de rastreo y los avisos), NO texto de admin.
     */
    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendiente de pago',
            self::Processing => 'En preparación',
            self::InProgress => 'En preparación',
            self::Loaded => 'Cargado en el camión',
            self::OnTheWay => 'En camino',
            self::HandedToCarrier => 'Entregado a la transportadora',
            self::AtDestinationCoordinating => 'En destino, en coordinación',
            self::PartiallyDelivered => 'Entrega parcial',
            self::Delivered => 'Entregado',
            self::Failed => 'Entrega fallida',
            self::Cancelled => 'Anulado',
            self::Rescheduled => 'Reprogramado',
            self::Returned => 'Devuelto',
        };
    }
}
