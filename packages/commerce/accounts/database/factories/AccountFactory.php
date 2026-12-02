<?php

declare(strict_types=1);

namespace Commerce\Accounts\Database\Factories;

use Commerce\Accounts\Infrastructure\Persistence\Eloquent\Model\AccountRecord;
use Illuminate\Database\Eloquent\Factories\Factory;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Fábrica de datos de prueba/demo para AccountRecord.
 *
 * @extends Factory<AccountRecord>
 */
final class AccountFactory extends Factory
{
    /**
     * @var class-string<AccountRecord>
     */
    protected $model = AccountRecord::class;

    public function definition(): array
    {
        return [
            'id' => Uuid::generate()->value,
            'type' => 'person',
            'user_id' => Uuid::generate()->value,
            'display_name' => $this->faker->name(),
            'tax_id' => null,
            'status' => 'active',
            'addresses' => [],
        ];
    }

    public function company(): self
    {
        return $this->state(fn (array $attributes): array => [
            'type' => 'company',
            'display_name' => $this->faker->company(),
            'tax_id' => (string) $this->faker->numerify('##########'),
        ]);
    }

    /**
     * Cuenta B2B corporativa con condiciones comerciales (habilita la dedicación de camión, OLA 1.2).
     */
    public function corporate(): self
    {
        return $this->company()->state(fn (array $attributes): array => [
            'business_segment' => 'corporate',
            'payment_term' => 'net_30',
            'default_transport_mode' => 'own_fleet',
        ]);
    }

    /**
     * Cuenta B2B mayorista con condiciones comerciales (parcialidad a escala, OLA 4.3).
     */
    public function wholesale(): self
    {
        return $this->company()->state(fn (array $attributes): array => [
            'business_segment' => 'wholesale',
            'payment_term' => 'prepaid',
            'default_transport_mode' => 'customer_pickup_own_vehicle',
        ]);
    }

    public function sellerPerson(): self
    {
        return $this->state(fn (array $attributes): array => ['type' => 'seller_person']);
    }

    public function suspended(): self
    {
        return $this->state(fn (array $attributes): array => ['status' => 'suspended']);
    }
}
