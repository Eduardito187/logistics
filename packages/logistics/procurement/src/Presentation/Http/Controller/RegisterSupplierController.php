<?php

declare(strict_types=1);

namespace Logistics\Procurement\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Procurement\Application\Command\RegisterSupplier\RegisterSupplier;
use Logistics\Procurement\Presentation\Http\ApiController;
use Logistics\Procurement\Presentation\Http\Request\RegisterSupplierRequest;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Da de alta un proveedor despachando RegisterSupplier al bus CQRS (el id lo genera el dominio).
 */
final class RegisterSupplierController extends ApiController
{
    public function __construct(
        private readonly CommandBus $commands,
    ) {}

    public function __invoke(RegisterSupplierRequest $request): JsonResponse
    {
        return $this->guard(function () use ($request): JsonResponse {
            $phone = $request->string('phone')->toString();

            $this->commands->dispatch(new RegisterSupplier(
                legalName: $request->string('legal_name')->toString(),
                taxId: $request->string('tax_id')->toString(),
                country: $request->string('country')->toString(),
                currency: $request->string('currency')->toString(),
                defaultIncoterm: $request->string('default_incoterm')->toString(),
                contactName: $request->string('contact_name')->toString(),
                email: $request->string('email')->toString(),
                phone: $phone !== '' ? $phone : null,
            ));

            return $this->accepted([
                'legal_name' => $request->string('legal_name')->toString(),
                'tax_id' => $request->string('tax_id')->toString(),
            ]);
        });
    }
}
