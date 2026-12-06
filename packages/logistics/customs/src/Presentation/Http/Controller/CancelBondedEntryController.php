<?php

declare(strict_types=1);

namespace Logistics\Customs\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Customs\Application\Command\CancelBondedEntry\CancelBondedEntry;
use Logistics\Customs\Presentation\Http\ApiController;
use Logistics\Customs\Presentation\Http\Request\CancelBondedEntryRequest;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Anula una entrada en depósito transitorio despachando CancelBondedEntry al bus CQRS.
 */
final class CancelBondedEntryController extends ApiController
{
    public function __construct(
        private readonly CommandBus $commands,
    ) {}

    public function __invoke(CancelBondedEntryRequest $request, string $bondedEntryId): JsonResponse
    {
        return $this->guard(function () use ($request, $bondedEntryId): JsonResponse {
            $this->commands->dispatch(new CancelBondedEntry(
                bondedEntryId: $bondedEntryId,
                reason: $request->string('reason')->toString(),
            ));

            return $this->accepted(['bonded_entry_id' => $bondedEntryId]);
        });
    }
}
