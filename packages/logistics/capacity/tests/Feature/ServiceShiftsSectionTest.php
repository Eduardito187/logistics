<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Logistics\Capacity\Application\Contract\ShiftCatalog;
use Logistics\Capacity\Presentation\Filament\Configuration\DeliveryShiftsSection;
use Logistics\Settings\Presentation\Filament\Pages\Configuration;

/**
 * Sección «Delivery shifts» de la pestaña Capacity: render de la pantalla «Configuration» (Livewire) y
 * guardado que publica el catálogo de turnos por municipio vía el bus CQRS, releíble por ShiftCatalog.
 * Contra PostgreSQL (base logistics_test).
 */
beforeEach(function (): void {
    if (env('DB_CONNECTION') !== 'pgsql') {
        return;
    }
    cache()->flush();
    Filament::setCurrentPanel('admin');
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('renderiza la sección de turnos de entrega con sus campos', function (): void {
    Livewire::withQueryParams(['section' => 'capacity-delivery-shifts'])
        ->test(Configuration::class)
        ->assertOk()
        ->assertSee(array_map(__(...), ['Delivery shifts', 'Municipalities']));
});

it('guarda el catálogo de turnos por municipio y lo relee por ShiftCatalog', function (): void {
    $municipalityId = 'muni-scz-01';

    app(DeliveryShiftsSection::class)->save([
        'municipalities' => [
            [
                'municipality_id' => $municipalityId,
                'shifts' => [
                    ['id' => '', 'name' => 'Afternoon', 'starts_at' => '14:00', 'ends_at' => '18:00'],
                    ['id' => '', 'name' => 'Morning', 'starts_at' => '09:00', 'ends_at' => '13:00'],
                ],
            ],
        ],
    ]);

    $shifts = app(ShiftCatalog::class)->shiftsFor($municipalityId, 'delivery');

    expect($shifts)->toHaveCount(2)
        ->and($shifts[0]->name)->toBe('Morning')
        ->and($shifts[0]->startsAt)->toBe('09:00')
        ->and($shifts[0]->id)->not->toBe('')
        ->and($shifts[1]->name)->toBe('Afternoon');

    // El ámbito transportadora es independiente: no comparte lo guardado para entregas.
    expect(app(ShiftCatalog::class)->shiftsFor($municipalityId, 'carrier'))->toBe([]);
});
