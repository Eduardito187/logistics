<?php

declare(strict_types=1);

namespace Logistics\Procurement\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Procurement\Application\Command\UpdateSupplier\UpdateSupplier;
use Logistics\Procurement\Presentation\Http\ApiController;
use Logistics\Procurement\Presentation\Http\Request\UpdateSupplierRequest;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Actualiza los datos editables de un proveedor despachando UpdateSupplier al bus CQRS.
 */
final class UpdateSupplierController extends ApiController
{
    public function __construct(
        private readonly CommandBus $commands,
    ) {}

    public function __invoke(UpdateSupplierRequest $request, string $supplierId): JsonResponse
    {
        return $this->guard(function () use ($request, $supplierId): JsonResponse {
            $phone = $request->string('phone')->toString();

            $this->commands->dispatch(new UpdateSupplier(
                supplierId: $supplierId,
                legalName: $request->string('legal_name')->toString(),
                country: $request->string('country')->toString(),
                currency: $request->string('currency')->toString(),
                defaultIncoterm: $request->string('default_incoterm')->toString(),
                contactName: $request->string('contact_name')->toString(),
                email: $request->string('email')->toString(),
                phone: $phone !== '' ? $phone : null,
            ));

            return $this->accepted(['supplier_id' => $supplierId]);
        });
    }
}
