<?php

declare(strict_types=1);

namespace Commerce\Accounts\Application\Command\SetBusinessTerms;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de fijar o actualizar las condiciones comerciales B2B de una cuenta de empresa: segmento
 * (mayorista/corporativo), término de pago y modalidad de transporte por defecto.
 */
final readonly class SetBusinessTerms implements Command
{
    public function __construct(
        public string $accountId,
        public string $segment,
        public string $paymentTerm,
        public string $defaultTransportMode,
    ) {}
}
