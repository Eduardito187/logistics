<?php

declare(strict_types=1);

namespace Commerce\Accounts\Domain\ValueObject;

use Logistics\Shared\Domain\Enum\CaseInsensitiveEnum;

/**
 * Término de pago acordado con un cliente B2B. Es una condición comercial de la cuenta; aquí solo se
 * modela la preferencia. El cobro/financiamiento real lo resuelven `orders`/`payments` aguas abajo.
 *
 * - Prepaid: pago por adelantado (contado).
 * - Net15 / Net30 / Net60: crédito a 15/30/60 días.
 */
enum PaymentTerm: string
{
    use CaseInsensitiveEnum;

    case Prepaid = 'prepaid';
    case Net15 = 'net_15';
    case Net30 = 'net_30';
    case Net60 = 'net_60';
}
