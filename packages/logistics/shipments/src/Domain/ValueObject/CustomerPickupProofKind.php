<?php

declare(strict_types=1);

namespace Logistics\Shipments\Domain\ValueObject;

use Logistics\Shared\Domain\Enum\CaseInsensitiveEnum;

/**
 * Tipo de prueba que deja el CLIENTE al retirar con su propio camión: foto o firma. Es el equivalente, en
 * el modo `customer_pickup_own_vehicle`, de la prueba de entrega del chofer (ver EvidenceKind en ejecución),
 * pero la captura y firma el cliente que carga, no el chofer.
 */
enum CustomerPickupProofKind: string
{
    use CaseInsensitiveEnum;

    /** Foto de la carga en el vehículo del cliente (la prueba por defecto). */
    case Photo = 'photo';

    /** Firma del cliente que retira (conforme de recepción de la carga). */
    case Signature = 'signature';
}
