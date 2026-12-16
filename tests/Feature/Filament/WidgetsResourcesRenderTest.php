<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Filament\Pages\CustomerProfile;
use App\Filament\Resources\AppOutboxFailureResource\Pages\ListAppOutboxFailures;
use App\Filament\Resources\StoreUserResource\Pages\ListStoreUsers;
use App\Filament\Widgets\AutoPlanRunsWidget;
use App\Filament\Widgets\DeliveriesTodayWidget;
use App\Filament\Widgets\FailedDeliveriesTodayWidget;
use App\Filament\Widgets\LicensesDocumentsExpiringWidget;
use App\Filament\Widgets\NotificationsTodayWidget;
use App\Filament\Widgets\OutboxHealthWidget;
use App\Filament\Widgets\PlatformStatsWidget;
use App\Filament\Widgets\QueueHealthWidget;
use App\Filament\Widgets\UnacknowledgedTelemetryAlertsWidget;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Logistics\Shipments\Infrastructure\Persistence\Eloquent\ShipmentRecord;

/**
 * Render-smoke de widgets, resources (list) y la ficha 360 del cliente del panel admin: montar cada uno
 * ejecuta sus lecturas del cockpit (consultas, conteos, series), cubriendo su lógica server-side.
 */
beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);
    $this->withoutVite();
});

it('renderiza cada widget del admin', function (string $widget): void {
    Livewire::test($widget)->assertOk();
})->with([
    'AutoPlanRunsWidget' => AutoPlanRunsWidget::class,
    'DeliveriesTodayWidget' => DeliveriesTodayWidget::class,
    'FailedDeliveriesTodayWidget' => FailedDeliveriesTodayWidget::class,
    'LicensesDocumentsExpiringWidget' => LicensesDocumentsExpiringWidget::class,
    'NotificationsTodayWidget' => NotificationsTodayWidget::class,
    'OutboxHealthWidget' => OutboxHealthWidget::class,
    'PlatformStatsWidget' => PlatformStatsWidget::class,
    'QueueHealthWidget' => QueueHealthWidget::class,
    'UnacknowledgedTelemetryAlertsWidget' => UnacknowledgedTelemetryAlertsWidget::class,
]);

it('renderiza la lista de usuarios de tienda y de fallas del outbox', function (): void {
    Livewire::test(ListStoreUsers::class)->assertOk();
    Livewire::test(ListAppOutboxFailures::class)->assertOk();
});

it('renderiza la ficha 360 de un cliente', function (): void {
    ShipmentRecord::factory()->create(['external_id' => 'CPROF-1', 'customer_name' => 'CPROF Cliente', 'customer_phone' => '+59170000000']);

    Livewire::withQueryParams(['customer' => 'CPROF Cliente'])
        ->test(CustomerProfile::class)
        ->assertOk();
});
