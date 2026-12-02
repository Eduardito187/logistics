<?php

declare(strict_types=1);

namespace Logistics\Service\Application\Command\CreateServiceOrder;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de agendar una orden de servicio técnico.
 *
 * `type` es el valor del enum ServiceType (install|deliver|dispatch|repair). `originKind`/`originReference`
 * son opcionales: con valor, la orden NACE de un pedido/envío; sin valor, es independiente. `technicianId`
 * opcional: se puede asignar el técnico al agendar o después.
 */
final readonly class CreateServiceOrder implements Command
{
    public function __construct(
        public string $type,
        public string $customerName,
        public string $address,
        public string $scheduledDate,
        public string $window,
        public ?string $customerId = null,
        public ?string $originKind = null,
        public ?string $originReference = null,
        public ?string $technicianId = null,
    ) {}
}
