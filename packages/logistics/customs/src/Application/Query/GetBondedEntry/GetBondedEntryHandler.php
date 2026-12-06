<?php

declare(strict_types=1);

namespace Logistics\Customs\Application\Query\GetBondedEntry;

use Logistics\Customs\Application\ReadModel\BondedEntryView;
use Logistics\Customs\Domain\Contract\BondedEntryRepository;
use Logistics\Customs\Domain\ValueObject\BondedEntryId;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;

/**
 * Devuelve una entrada en depósito por su id, o null si no existe.
 *
 * @implements QueryHandler<GetBondedEntry, BondedEntryView|null>
 */
final readonly class GetBondedEntryHandler implements QueryHandler
{
    public function __construct(
        private BondedEntryRepository $entries,
    ) {}

    public function handle(Query $query): ?BondedEntryView
    {
        assert($query instanceof GetBondedEntry);

        $entry = $this->entries->findById(BondedEntryId::fromString($query->bondedEntryId));

        return $entry !== null ? BondedEntryView::fromDomain($entry) : null;
    }
}
