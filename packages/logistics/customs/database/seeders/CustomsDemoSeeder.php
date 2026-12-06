<?php

declare(strict_types=1);

namespace Logistics\Customs\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Logistics\Customs\Infrastructure\Persistence\Eloquent\Model\BondedEntryRecord;

/**
 * Seeder propio del contexto Customs con datos de demo realistas.
 *
 * Idempotente y UUID-estable ([[no-destructive-db-ops]]): `firstOrCreate` por clave estable (referencia
 * de la entrada) y UUIDs v7 fijos, de modo que un segundo run no duplica ni regenera ids. Siembra
 * directamente la proyección de lectura (records Eloquent): no depende del outbox.
 *
 * Dos entradas: una POR VENCER (plazo a 5 días) y otra con holgura (plazo a 35 días), para que el
 * barrido de plazos y los badges del admin tengan ambos casos.
 */
final class CustomsDemoSeeder extends Seeder
{
    /** Nodo de depósito transitorio y almacén destino de demo (UUIDs estables). */
    private const BONDED_NODE_ID = '01935000-0000-7000-8000-0000000cb001';

    private const DESTINATION_WAREHOUSE_ID = '01935000-0000-7000-8000-0000000cb0d0';

    public function run(): void
    {
        $entries = [
            [
                'id' => '01935000-0000-7000-8000-0000000cb0a1',
                'reference' => 'BOND-000001',
                'deadline' => Carbon::now()->addDays(5)->format('Y-m-d'),
                'incoterm' => 'CIF',
                'purchase_order_number' => 'PO-000001',
                'lines' => [
                    ['sku' => 'DIS-WASH-900', 'quantity' => 12, 'unit_cost_cents' => 123450],
                    ['sku' => 'DIS-FRIDGE-350', 'quantity' => 8, 'unit_cost_cents' => 289900],
                ],
                'documents' => [
                    ['type' => 'dui', 'reference' => 'DUI-2026-114477', 'issued_at' => Carbon::now()->subDays(20)->format('Y-m-d')],
                    ['type' => 'manifiesto', 'reference' => 'MAN-7781', 'issued_at' => null],
                ],
            ],
            [
                'id' => '01935000-0000-7000-8000-0000000cb0a2',
                'reference' => 'BOND-000002',
                'deadline' => Carbon::now()->addDays(35)->format('Y-m-d'),
                'incoterm' => 'FOB',
                'purchase_order_number' => null,
                'lines' => [
                    ['sku' => 'DIS-TV-55', 'quantity' => 20, 'unit_cost_cents' => 415000],
                ],
                'documents' => [
                    ['type' => 'poliza', 'reference' => 'POL-559020', 'issued_at' => Carbon::now()->subDays(3)->format('Y-m-d')],
                ],
            ],
        ];

        foreach ($entries as $entry) {
            BondedEntryRecord::query()->firstOrCreate(
                ['reference' => $entry['reference']],
                [
                    'id' => $entry['id'],
                    'bonded_node_id' => self::BONDED_NODE_ID,
                    'supplier_id' => null,
                    'purchase_order_number' => $entry['purchase_order_number'],
                    'currency' => 'BOB',
                    'incoterm' => $entry['incoterm'],
                    'destination_warehouse_id' => self::DESTINATION_WAREHOUSE_ID,
                    'deadline' => $entry['deadline'],
                    'lines' => $entry['lines'],
                    'documents' => $entry['documents'],
                    'status' => 'in_bond',
                ],
            );
        }
    }
}
