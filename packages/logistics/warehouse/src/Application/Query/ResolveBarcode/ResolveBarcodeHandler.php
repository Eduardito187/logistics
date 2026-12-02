<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\ResolveBarcode;

use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Warehouse\Domain\Contract\WarehouseQueryStore;
use Logistics\Warehouse\Domain\Model\ProductBarcode;

/**
 * Devuelve el SKU al que apunta un código de barras, o null si ese código no está mapeado. Lee del lado de
 * lectura (SQL directo, sin cargar el agregado) y normaliza el código igual que el dominio para que la
 * resolución no dependa de la caja de lo escaneado.
 *
 * @implements QueryHandler<ResolveBarcode, ?string>
 */
final readonly class ResolveBarcodeHandler implements QueryHandler
{
    public function __construct(
        private WarehouseQueryStore $store,
    ) {}

    public function handle(Query $query): ?string
    {
        assert($query instanceof ResolveBarcode);

        return $this->store->resolveBarcode(ProductBarcode::normalizeBarcode($query->barcode));
    }
}
