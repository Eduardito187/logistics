<?php

declare(strict_types=1);

namespace Commerce\Accounts\Domain\ValueObject;

use Logistics\Shared\Domain\Enum\CaseInsensitiveEnum;

/**
 * Segmento de un cliente B2B (empresa). "Mayorista y corporativo son similares" (roadmap R4/D3): un mismo
 * cliente B2B; el segmento solo matiza el perfil comercial, no bifurca el flujo.
 *
 * - Wholesale: mayorista (compra por volumen, parcialidad a escala 80 de 100).
 * - Corporate: corporativo (habilita la dedicación de camión por costos, OLA 1.2).
 */
enum BusinessSegment: string
{
    use CaseInsensitiveEnum;

    case Wholesale = 'wholesale';
    case Corporate = 'corporate';
}
