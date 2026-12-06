<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Database\Seeders;

use Illuminate\Database\Seeder;
use Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Model\CollectionOrderRecord;
use Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Model\SupplyOrderRecord;

/**
 * Seeder propio del contexto Replenishment con datos de demo realistas.
 *
 * Idempotente y UUID-estable ([[no-destructive-db-ops]]): `firstOrCreate` por clave estable (referencia de
 * la orden) y UUIDs v7 fijos, de modo que un segundo run no duplica ni regenera ids. Siembra directamente
 * la proyección de lectura (records Eloquent): no depende del outbox.
 *
 * Una orden de abastecimiento (reposición CD→tienda) y una de recojo multi-origen (2 orígenes → 1 nodo de
 * consolidación), ambas en borrador, para que el admin y los listados tengan ambos agregados poblados.
 */
final class ReplenishmentDemoSeeder extends Seeder
{
    /** Nodos de demo (UUIDs estables, solo hex; alineados con los de otros seeders de la red). */
    private const CD_NODE_ID = '01935000-0000-7000-8000-0000000c0001';

    private const STORE_NODE_ID = '01935000-0000-7000-8000-0000000c0002';

    private const PICKUP_A_ID = '01935000-0000-7000-8000-0000000c00a1';

    private const PICKUP_B_ID = '01935000-0000-7000-8000-0000000c00a2';

    private const CONSOLIDATION_NODE_ID = '01935000-0000-7000-8000-0000000c00c0';

    public function run(): void
    {
        SupplyOrderRecord::query()->firstOrCreate(
            ['reference' => 'REP-000001'],
            [
                'id' => '01935000-0000-7000-8000-000000005e01',
                'origin_node_id' => self::CD_NODE_ID,
                'destination_node_id' => self::STORE_NODE_ID,
                'lines' => [
                    ['sku' => 'DIS-WASH-900', 'quantity' => 12],
                    ['sku' => 'DIS-FRIDGE-350', 'quantity' => 8],
                ],
                'status' => 'draft',
            ],
        );

        CollectionOrderRecord::query()->firstOrCreate(
            ['reference' => 'COL-000001'],
            [
                'id' => '01935000-0000-7000-8000-00000000c01e',
                'pickups' => [
                    ['node_id' => self::PICKUP_A_ID, 'lat' => -17.783, 'lng' => -63.182, 'address' => 'Av. Cristo Redentor 100'],
                    ['node_id' => self::PICKUP_B_ID, 'lat' => -17.776, 'lng' => -63.197, 'address' => 'Av. Banzer 2500'],
                ],
                'consolidation_node_id' => self::CONSOLIDATION_NODE_ID,
                'status' => 'draft',
                'vehicle_id' => null,
                'date' => null,
            ],
        );
    }
}
