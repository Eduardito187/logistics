<?php

declare(strict_types=1);

namespace Logistics\Treasury\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Logistics\Treasury\Infrastructure\Persistence\Eloquent\Model\CashSessionRecord;

/**
 * Seeder propio del contexto Treasury con datos de demo realistas.
 *
 * Idempotente y UUID-estable ([[no-destructive-db-ops]]): `firstOrCreate` por clave estable (la clave
 * natural `actor_id` + `session_date`) y UUIDs v7 fijos, de modo que un segundo run no duplica ni regenera
 * ids. Siembra directamente la proyección de lectura (records Eloquent): no depende del outbox.
 *
 * Dos sesiones: una ABIERTA (para conciliar desde el cockpit) y otra CONCILIADA con diferencia
 * (variance ≠ 0), para que el badge del admin muestre ambos casos.
 */
final class TreasuryDemoSeeder extends Seeder
{
    /** Actores de demo (ids de usuario). */
    private const DRIVER_ACTOR_ID = '9001';

    private const COUNTER_ACTOR_ID = '9002';

    public function run(): void
    {
        $today = Carbon::now()->format('Y-m-d');

        $sessions = [
            [
                'id' => '01936000-0000-7000-8000-0000000ca001',
                'actor_id' => self::DRIVER_ACTOR_ID,
                'session_date' => $today,
                'collected_cents' => 185000,
                'entries' => [
                    ['delivery_id' => '01936000-0000-7000-8000-0000000cd001', 'shipment_id' => '01936000-0000-7000-8000-0000000ce001', 'method' => 'cash', 'amount_cents' => 120000, 'currency' => 'BOB', 'occurred_at' => Carbon::now()->subHours(4)->toAtomString()],
                    ['delivery_id' => '01936000-0000-7000-8000-0000000cd002', 'shipment_id' => '01936000-0000-7000-8000-0000000ce002', 'method' => 'qr', 'amount_cents' => 65000, 'currency' => 'BOB', 'occurred_at' => Carbon::now()->subHours(2)->toAtomString()],
                ],
                'status' => 'open',
                'declared_cents' => null,
                'variance_cents' => null,
                'reconciled_by' => null,
                'reconciled_at' => null,
            ],
            [
                'id' => '01936000-0000-7000-8000-0000000ca002',
                'actor_id' => self::COUNTER_ACTOR_ID,
                'session_date' => $today,
                'collected_cents' => 240000,
                'entries' => [
                    ['delivery_id' => '01936000-0000-7000-8000-0000000cd003', 'shipment_id' => '01936000-0000-7000-8000-0000000ce003', 'method' => 'cash', 'amount_cents' => 240000, 'currency' => 'BOB', 'occurred_at' => Carbon::now()->subHours(6)->toAtomString()],
                ],
                'status' => 'reconciled',
                'declared_cents' => 239500,
                'variance_cents' => -500,
                'reconciled_by' => 'office',
                'reconciled_at' => Carbon::now()->subHour()->format('Y-m-d H:i:sP'),
            ],
        ];

        foreach ($sessions as $session) {
            CashSessionRecord::query()->firstOrCreate(
                ['actor_id' => $session['actor_id'], 'session_date' => $session['session_date']],
                [
                    'id' => $session['id'],
                    'currency' => 'BOB',
                    'collected_cents' => $session['collected_cents'],
                    'entries' => $session['entries'],
                    'status' => $session['status'],
                    'declared_cents' => $session['declared_cents'],
                    'variance_cents' => $session['variance_cents'],
                    'reconciled_by' => $session['reconciled_by'],
                    'reconciled_at' => $session['reconciled_at'],
                ],
            );
        }
    }
}
