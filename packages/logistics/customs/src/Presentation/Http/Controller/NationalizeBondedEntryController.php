<?php

declare(strict_types=1);

namespace Logistics\Customs\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Customs\Application\Command\NationalizeBondedEntry\NationalizeBondedEntry;
use Logistics\Customs\Presentation\Http\ApiController;
use Logistics\Customs\Presentation\Http\Request\NationalizeBondedEntryRequest;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Nacionaliza una entrada en depósito despachando NationalizeBondedEntry al bus CQRS. Emite el evento
 * PIN que inventory consume para crear stock propio.
 */
final class NationalizeBondedEntryController extends ApiController
{
    public function __construct(
        private readonly CommandBus $commands,
    ) {}

    public function __invoke(NationalizeBondedEntryRequest $request, string $bondedEntryId): JsonResponse
    {
        return $this->guard(function () use ($request, $bondedEntryId): JsonResponse {
            $warehouseId = $request->input('warehouse_id');

            $this->commands->dispatch(new NationalizeBondedEntry(
                bondedEntryId: $bondedEntryId,
                warehouseIdOverride: is_string($warehouseId) && $warehouseId !== '' ? $warehouseId : null,
            ));

            return $this->accepted(['bonded_entry_id' => $bondedEntryId]);
        });
    }
}
