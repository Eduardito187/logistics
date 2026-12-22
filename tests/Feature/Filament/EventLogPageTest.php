<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Filament\Pages\EventLog;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Logistics\Outbox\Domain\ValueObject\OutboxStatus;
use Logistics\Outbox\Infrastructure\Persistence\Eloquent\OutboxMessageRecord;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Página Event Log del admin (D4): busca una entidad por tipo + id y muestra su timeline del outbox. Solo
 * lectura, admin-only. Corre contra PostgreSQL (logistics_test) como el resto del outbox.
 */
beforeEach(function (): void {
    if (env('DB_CONNECTION') !== 'pgsql') {
        $this->markTestSkipped('Requiere PostgreSQL (logistics_test).');
    }

    Filament::setCurrentPanel('admin');
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);
    $this->withoutVite();
});

it('muestra el timeline de una entidad al elegir tipo + id', function (): void {
    $id = Uuid::generate()->value;
    OutboxMessageRecord::factory()->create([
        'id' => Uuid::generate()->value,
        'event_id' => Uuid::generate()->value,
        'aggregate_type' => 'shipments.shipment',
        'aggregate_id' => $id,
        'event_name' => 'shipments.shipment_delivered',
        'payload' => ['order' => 'DM-100245'],
        'status' => OutboxStatus::Dispatched->value,
    ]);

    Livewire::test(EventLog::class)
        ->assertOk()
        ->set('aggregateType', 'shipments.shipment')
        ->set('aggregateId', $id)
        ->assertSee('Shipment delivered')
        ->assertSee('DM-100245');
});

it('arranca sin entidad seleccionada y sin romper', function (): void {
    Livewire::test(EventLog::class)
        ->assertOk()
        ->assertSee('Event log');
});
