<?php

declare(strict_types=1);

namespace Logistics\Service\Database\Seeders;

use Illuminate\Database\Seeder;
use Logistics\Service\Infrastructure\Persistence\Eloquent\Model\ServiceOrderRecord;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Siembra órdenes de servicio de demo (OLA 5.1). Idempotente y UUID-estable: usa el código legible como
 * clave estable (firstOrCreate), nunca regenera ids en re-run (ver [[no-destructive-db-ops]]).
 *
 * Cubre los distintos tipos y estados del ciclo para poblar el admin en un docker nuevo.
 */
final class ServiceDemoSeeder extends Seeder
{
    public function run(): void
    {
        $samples = [
            ['code' => 'SVC-900001', 'type' => 'install', 'customer' => 'Ana Gutierrez', 'window' => 'morning', 'status' => 'scheduled', 'days' => 1],
            ['code' => 'SVC-900002', 'type' => 'repair', 'customer' => 'Carlos Mendez', 'window' => 'afternoon', 'status' => 'scheduled', 'days' => 2],
            ['code' => 'SVC-900003', 'type' => 'deliver', 'customer' => 'Lucia Rojas', 'window' => 'morning', 'status' => 'rescheduled', 'days' => 3],
            ['code' => 'SVC-900004', 'type' => 'dispatch', 'customer' => 'Pedro Suarez', 'window' => 'evening', 'status' => 'cancelled', 'days' => 1],
        ];

        foreach ($samples as $sample) {
            ServiceOrderRecord::query()->firstOrCreate(
                ['code' => $sample['code']],
                [
                    'id' => Uuid::generate()->value,
                    'type' => $sample['type'],
                    'customer_name' => $sample['customer'],
                    'customer_id' => null,
                    'address' => 'Av. Siempre Viva '.random_int(100, 999).', Santa Cruz',
                    'origin_kind' => null,
                    'origin_reference' => null,
                    'technician_id' => null,
                    'scheduled_date' => now()->addDays($sample['days'])->format('Y-m-d'),
                    'window' => $sample['window'],
                    'status' => $sample['status'],
                    'evidence_photos' => null,
                ],
            );
        }
    }
}
