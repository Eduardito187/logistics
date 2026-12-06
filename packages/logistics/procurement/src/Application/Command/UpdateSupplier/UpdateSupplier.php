<?php

declare(strict_types=1);

namespace Logistics\Procurement\Application\Command\UpdateSupplier;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de actualizar los datos editables de un proveedor (el NIT no cambia).
 */
final readonly class UpdateSupplier implements Command
{
    public function __construct(
        public string $supplierId,
        public string $legalName,
        public string $country,
        public string $currency,
        public string $defaultIncoterm,
        public string $contactName,
        public string $email,
        public ?string $phone = null,
    ) {}
}
