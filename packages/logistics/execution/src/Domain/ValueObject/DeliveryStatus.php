<?php

declare(strict_types=1);

namespace Logistics\Execution\Domain\ValueObject;

use Logistics\Shared\Domain\Enum\CaseInsensitiveEnum;

/**
 * Estado de la entrega a lo largo de su ejecución en terreno. Las transiciones las gobierna el
 * agregado Delivery: cada escaneo válido mueve (o confirma) el estado.
 */
enum DeliveryStatus: string
{
    use CaseInsensitiveEnum;

    /** Creada, todavía sin preparar. */
    case Pending = 'PENDING';

    /** Al menos un bulto preparado (EAN → etiqueta → carril). */
    case Prepared = 'PREPARED';

    /** Cargada al vehículo. */
    case Loaded = 'LOADED';

    /** En ruta, eventualmente con pasos por nodos. */
    case InTransit = 'IN_TRANSIT';

    /** Entrega parcial: se entregaron algunos bultos, quedan pendientes para re-entrega. */
    case PartiallyDelivered = 'PARTIALLY_DELIVERED';

    /** Entregada al cliente con prueba de entrega (todos los bultos). */
    case Delivered = 'DELIVERED';

    /** Intento de entrega fallido (ausente, rechazo, dirección incorrecta…). */
    case Failed = 'FAILED';

    /**
     * ¿El estado admite recibir otra prueba de entrega (otro lote de bultos)?
     * Solo PartiallyDelivered: quedan bultos por entregar.
     */
    public function allowsAnotherPod(): bool
    {
        return $this === self::PartiallyDelivered;
    }
}
