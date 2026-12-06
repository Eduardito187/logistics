<?php

declare(strict_types=1);

namespace Logistics\Customs\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Customs\Application\Query\GetBondedEntry\GetBondedEntry;
use Logistics\Customs\Application\ReadModel\BondedEntryView;
use Logistics\Customs\Presentation\Http\ApiController;
use Logistics\Shared\Application\Query\QueryBus;

/**
 * Devuelve una entrada en depósito transitorio por su id (404 si no existe).
 */
final class GetBondedEntryController extends ApiController
{
    public function __construct(
        private readonly QueryBus $queries,
    ) {}

    public function __invoke(string $bondedEntryId): JsonResponse
    {
        return $this->guard(function () use ($bondedEntryId): JsonResponse {
            /** @var BondedEntryView|null $entry */
            $entry = $this->queries->ask(new GetBondedEntry($bondedEntryId));

            if ($entry === null) {
                return $this->error('not_found', 'Bonded entry not found.', 404);
            }

            return $this->data($entry->toArray());
        });
    }
}
