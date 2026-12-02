<?php

declare(strict_types=1);

namespace Logistics\Shipments\Application\Contract;

use Logistics\Shipments\Application\ReadModel\ShipmentBalanceView;

/**
 * Lado de LECTURA del saldo «x de n» (backorder) de los envíos: entregado vs pendiente por SKU/bulto.
 *
 * Contrato de Application; la implementación lee en solo lectura las tablas de bultos/líneas de shipments y
 * los bultos ya entregados de ejecución (cross-context tolerante). Resuelve la página COMPLETA en un número
 * fijo de consultas por lote (whereIn), nunca una por envío (sin N+1).
 */
interface ShipmentBalanceReader
{
    /**
     * Saldo de cada envío pedido, indexado por id. Un envío sin bultos no aparece en el resultado.
     *
     * @param  list<string>                       $shipmentIds
     * @return array<string, ShipmentBalanceView>
     */
    public function forShipmentIds(array $shipmentIds): array;

    /**
     * Ids de los envíos de una cuenta B2B (por `business_account_id`), más recientes primero. Devuelve []
     * si el id no tiene forma de UUID o la cuenta no tiene envíos (no lanza por un id mal formado: 22P02).
     *
     * @return list<string>
     */
    public function shipmentIdsForBusinessAccount(string $accountId): array;
}
