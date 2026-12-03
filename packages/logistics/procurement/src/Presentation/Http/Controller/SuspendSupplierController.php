<?php

declare(strict_types=1);

namespace Logistics\Procurement\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Procurement\Application\Command\SuspendSupplier\SuspendSupplier;
use Logistics\Procurement\Presentation\Http\ApiController;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Suspende a un proveedor despachando SuspendSupplier al bus CQRS.
 */
final class SuspendSupplierController extends ApiController
{
    public function __construct(
        private readonly CommandBus $commands,
    ) {}

    public function __invoke(string $supplierId): JsonResponse
    {
        return $this->guard(function () use ($supplierId): JsonResponse {
            $this->commands->dispatch(new SuspendSupplier($supplierId));

            return $this->accepted(['supplier_id' => $supplierId]);
        });
    }
}
