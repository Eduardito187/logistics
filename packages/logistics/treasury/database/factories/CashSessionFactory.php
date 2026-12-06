<?php

declare(strict_types=1);

namespace Logistics\Treasury\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Treasury\Domain\ValueObject\CashSessionId;
use Logistics\Treasury\Infrastructure\Persistence\Eloquent\Model\CashSessionRecord;

/**
 * Fábrica de sesiones de caja (COD) para seeders de demo y pruebas Feature.
 *
 * @extends Factory<CashSessionRecord>
 */
final class CashSessionFactory extends Factory
{
    protected $model = CashSessionRecord::class;

    public function definition(): array
    {
        $amountA = $this->faker->numberBetween(10000, 80000);
        $amountB = $this->faker->numberBetween(10000, 80000);

        return [
            'id' => CashSessionId::generate()->toString(),
            'actor_id' => (string) $this->faker->numberBetween(1, 9999),
            'session_date' => now()->format('Y-m-d'),
            'currency' => 'BOB',
            'collected_cents' => $amountA + $amountB,
            'entries' => [
                [
                    'delivery_id' => Uuid::generate()->value,
                    'shipment_id' => Uuid::generate()->value,
                    'method' => 'cash',
                    'amount_cents' => $amountA,
                    'currency' => 'BOB',
                    'occurred_at' => now()->toAtomString(),
                ],
                [
                    'delivery_id' => Uuid::generate()->value,
                    'shipment_id' => Uuid::generate()->value,
                    'method' => 'qr',
                    'amount_cents' => $amountB,
                    'currency' => 'BOB',
                    'occurred_at' => now()->toAtomString(),
                ],
            ],
            'status' => 'open',
            'declared_cents' => null,
            'variance_cents' => null,
            'reconciled_by' => null,
            'reconciled_at' => null,
        ];
    }

    /**
     * Sesión ya conciliada (terminal), con una pequeña diferencia.
     */
    public function reconciled(): self
    {
        return $this->state(function (array $attributes): array {
            $collected = (int) ($attributes['collected_cents'] ?? 0);
            $declared = $collected - 500;

            return [
                'status' => 'reconciled',
                'declared_cents' => $declared,
                'variance_cents' => $declared - $collected,
                'reconciled_by' => 'office',
                'reconciled_at' => now()->format('Y-m-d H:i:sP'),
            ];
        });
    }
}
