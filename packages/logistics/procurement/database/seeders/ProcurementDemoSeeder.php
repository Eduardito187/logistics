<?php

declare(strict_types=1);

namespace Logistics\Procurement\Database\Seeders;

use Illuminate\Database\Seeder;
use Logistics\Procurement\Infrastructure\Persistence\Eloquent\Model\PurchaseOrderRecord;
use Logistics\Procurement\Infrastructure\Persistence\Eloquent\Model\SupplierRecord;

/**
 * Seeder propio del contexto Procurement con datos de demo realistas.
 *
 * Idempotente y UUID-estable ([[no-destructive-db-ops]]): `firstOrCreate` por clave estable (NIT del
 * proveedor, número de la orden) y UUIDs v7 fijos, de modo que un segundo run no duplica ni regenera ids.
 * Siembra directamente la proyección de lectura (records Eloquent): no depende del outbox.
 */
final class ProcurementDemoSeeder extends Seeder
{
    /**
     * @var list<array{id: string, legal_name: string, tax_id: string, country: string, currency: string, default_incoterm: string, status: string, contact_name: string, email: string, phone: string}>
     */
    private const SUPPLIERS = [
        [
            'id' => '01935000-0000-7000-8000-000000000001',
            'legal_name' => 'Industrias Metalúrgicas del Sur S.A.',
            'tax_id' => 'NIT-6001001',
            'country' => 'BO',
            'currency' => 'BOB',
            'default_incoterm' => 'EXW',
            'status' => 'active',
            'contact_name' => 'Ricardo Montaño',
            'email' => 'compras@imetalsur.bo',
            'phone' => '70022001',
        ],
        [
            'id' => '01935000-0000-7000-8000-000000000002',
            'legal_name' => 'Global Appliances Trading Ltd.',
            'tax_id' => 'NIT-6001002',
            'country' => 'CN',
            'currency' => 'USD',
            'default_incoterm' => 'FOB',
            'status' => 'active',
            'contact_name' => 'Wei Zhang',
            'email' => 'export@globalappliances.cn',
            'phone' => '70022002',
        ],
        [
            'id' => '01935000-0000-7000-8000-000000000003',
            'legal_name' => 'Distribuidora Andina de Insumos S.R.L.',
            'tax_id' => 'NIT-6001003',
            'country' => 'BO',
            'currency' => 'BOB',
            'default_incoterm' => 'DAP',
            'status' => 'suspended',
            'contact_name' => 'Patricia Cuéllar',
            'email' => 'ventas@andinainsumos.bo',
            'phone' => '70022003',
        ],
    ];

    /**
     * @var list<array{id: string, number: string, supplier_id: string, currency: string, incoterm: string, status: string, lines: list<array{sku: string, quantity: int, unit_cost_cents: int, received_quantity: int}>}>
     */
    private const ORDERS = [
        [
            'id' => '01935000-0000-7000-8000-0000000000a1',
            'number' => 'PO-000001',
            'supplier_id' => '01935000-0000-7000-8000-000000000001',
            'currency' => 'BOB',
            'incoterm' => 'EXW',
            'status' => 'approved',
            'lines' => [
                ['sku' => 'DIS-WASH-900', 'quantity' => 10, 'unit_cost_cents' => 123450, 'received_quantity' => 0],
                ['sku' => 'DIS-FRIDGE-350', 'quantity' => 6, 'unit_cost_cents' => 289900, 'received_quantity' => 0],
            ],
        ],
    ];

    public function run(): void
    {
        foreach (self::SUPPLIERS as $supplier) {
            SupplierRecord::query()->firstOrCreate(
                ['tax_id' => $supplier['tax_id']],
                [
                    'id' => $supplier['id'],
                    'legal_name' => $supplier['legal_name'],
                    'country' => $supplier['country'],
                    'currency' => $supplier['currency'],
                    'default_incoterm' => $supplier['default_incoterm'],
                    'status' => $supplier['status'],
                    'contact_name' => $supplier['contact_name'],
                    'contact_email' => $supplier['email'],
                    'contact_phone' => $supplier['phone'],
                ],
            );
        }

        foreach (self::ORDERS as $order) {
            PurchaseOrderRecord::query()->firstOrCreate(
                ['number' => $order['number']],
                [
                    'id' => $order['id'],
                    'supplier_id' => $order['supplier_id'],
                    'currency' => $order['currency'],
                    'incoterm' => $order['incoterm'],
                    'status' => $order['status'],
                    'lines' => $order['lines'],
                ],
            );
        }
    }
}
