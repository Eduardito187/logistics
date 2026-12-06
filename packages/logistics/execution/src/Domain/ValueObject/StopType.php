<?php

declare(strict_types=1);

namespace Logistics\Execution\Domain\ValueObject;

use Logistics\Shared\Domain\Enum\CaseInsensitiveEnum;

/**
 * Tipo de parada de la ruta del chofer. Por defecto `Delivery`: el comportamiento histórico (dejar un envío
 * en un destino). `Pickup` es una parada de RECOJO: el chofer pasa por un comercio de origen a levantar
 * mercadería que luego consolida en un nodo destino (casuística de abastecimiento / logística inversa).
 *
 * Es un CONTRATO: lo consume también el abastecimiento (replenishment). Usa `CaseInsensitiveEnum`.
 */
enum StopType: string
{
    use CaseInsensitiveEnum;

    /** Entrega: el chofer deja el envío en el destino (comportamiento por defecto). */
    case Delivery = 'delivery';

    /** Recojo: el chofer levanta mercadería en un comercio de origen para consolidarla. */
    case Pickup = 'pickup';

    /** Tipo por defecto cuando no se especifica (paradas de entrega de siempre). */
    public static function default(): self
    {
        return self::Delivery;
    }
}
