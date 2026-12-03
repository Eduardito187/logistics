<?php

declare(strict_types=1);

namespace Logistics\Procurement\Application\Command\RegisterSupplier;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de dar de alta un proveedor nuevo.
 */
final readonly class RegisterSupplier implements Command
{
    public function __construct(
        public string $legalName,
        public string $taxId,
        public string $country,
        public string $currency,
        public string $defaultIncoterm,
        public string $contactName,
        public string $email,
        public ?string $phone = null,
    ) {}
}
