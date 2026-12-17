<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Logistics\SapConnector\Domain\ValueObject\SapNotificationStatus;
use Logistics\SapConnector\Infrastructure\Persistence\Eloquent\SapNotificationRecord;
use Logistics\SapConnector\Presentation\Filament\Resources\SapNotificationResource\Pages\ListSapNotifications;

/**
 * Cobertura del recurso Filament de la bitácora de avisos a SAP (Patrón B del brief): montar el listado
 * ejecuta table()/getTabs() y los closures de formato/color por estado y la visibilidad de la acción de
 * reintento. Con filas en cada estado se evalúan todas las ramas de statusLabel/statusColor. Es solo
 * lectura: no toca SAP.
 *
 * Corre contra logistics_test; se marca skip sin PostgreSQL.
 */
beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

function seedSapNotification(string $status, int $attempts = 1, ?string $lastError = null): SapNotificationRecord
{
    return SapNotificationRecord::query()->create([
        'id' => (string) Str::uuid7(),
        'event_id' => (string) Str::uuid7(),
        'event_name' => 'shipments.shipment_delivered',
        'aggregate_id' => (string) Str::uuid7(),
        'payload' => ['shipment_id' => (string) Str::uuid7()],
        'status' => $status,
        'attempts' => $attempts,
        'last_error' => $lastError,
    ]);
}

it('renderiza el listado de avisos a SAP vacío', function (): void {
    Livewire::test(ListSapNotifications::class)->assertOk();
});

it('renderiza el listado de avisos a SAP con filas en cada estado', function (): void {
    seedSapNotification(SapNotificationStatus::Pending->value);
    seedSapNotification(SapNotificationStatus::Sent->value, 1);
    seedSapNotification(SapNotificationStatus::Failed->value, 3, 'Timeout contra SAP');
    seedSapNotification(SapNotificationStatus::Skipped->value);

    Livewire::test(ListSapNotifications::class)->assertOk();
});

it('muestra la acción de reintento sobre un aviso fallido', function (): void {
    $record = seedSapNotification(SapNotificationStatus::Failed->value, 3, 'Boom');

    Livewire::test(ListSapNotifications::class)
        ->assertTableActionVisible('retry', $record->getKey());
});
