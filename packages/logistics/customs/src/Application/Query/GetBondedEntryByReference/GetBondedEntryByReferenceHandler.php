<?php

declare(strict_types=1);

namespace Logistics\Customs\Application\Query\GetBondedEntryByReference;

use Logistics\Customs\Application\ReadModel\BondedEntryView;
use Logistics\Customs\Domain\Contract\BondedEntryRepository;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;

/**
 * Devuelve una entrada en depósito por su referencia humana, o null si no existe.
 *
 * @implements QueryHandler<GetBondedEntryByReference, BondedEntryView|null>
 */
final readonly class GetBondedEntryByReferenceHandler implements QueryHandler
{
    public function __construct(
        private BondedEntryRepository $entries,
    ) {}

    public function handle(Query $query): ?BondedEntryView
    {
        assert($query instanceof GetBondedEntryByReference);

        $entry = $this->entries->findByReference($query->reference);

        return $entry !== null ? BondedEntryView::fromDomain($entry) : null;
    }
}
