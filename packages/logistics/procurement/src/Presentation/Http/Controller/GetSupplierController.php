<?php

declare(strict_types=1);

namespace Logistics\Procurement\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Procurement\Application\Query\GetSupplier\GetSupplier;
use Logistics\Procurement\Application\ReadModel\SupplierView;
use Logistics\Procurement\Presentation\Http\ApiController;
use Logistics\Shared\Application\Query\QueryBus;

/**
 * Devuelve un proveedor por su id (404 si no existe).
 */
final class GetSupplierController extends ApiController
{
    public function __construct(
        private readonly QueryBus $queries,
    ) {}

    public function __invoke(string $supplierId): JsonResponse
    {
        return $this->guard(function () use ($supplierId): JsonResponse {
            /** @var SupplierView|null $supplier */
            $supplier = $this->queries->ask(new GetSupplier($supplierId));

            if ($supplier === null) {
                return $this->error('not_found', 'Supplier not found.', 404);
            }

            return $this->data($supplier->toArray());
        });
    }
}
