<?php

declare(strict_types=1);

namespace Logistics\Procurement\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Procurement\Application\Command\ActivateSupplier\ActivateSupplier;
use Logistics\Procurement\Presentation\Http\ApiController;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Activa (o reactiva) a un proveedor despachando ActivateSupplier al bus CQRS.
 */
final class ActivateSupplierController extends ApiController
{
    public function __construct(
        private readonly CommandBus $commands,
    ) {}

    public function __invoke(string $supplierId): JsonResponse
    {
        return $this->guard(function () use ($supplierId): JsonResponse {
            $this->commands->dispatch(new ActivateSupplier($supplierId));

            return $this->accepted(['supplier_id' => $supplierId]);
        });
    }
}
