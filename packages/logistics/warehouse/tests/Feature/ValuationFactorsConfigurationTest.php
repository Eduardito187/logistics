<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Logistics\Settings\Presentation\Filament\Pages\Configuration;

/**
 * La sección «Valuation factors» (catálogo configurable de factores de valorización, OLA 5.2) vive en la
 * pantalla «Configuration» estilo Magento. Montar la página en esa sección la renderiza con los factores por
 * defecto. Corre contra logistics_test; skip sin PostgreSQL.
 */
beforeEach(function (): void {
    if (env('DB_CONNECTION') !== 'pgsql') {
        return;
    }
    Filament::setCurrentPanel('admin');
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('renderiza la sección de factores de valorización con los valores por defecto', function (): void {
    Livewire::withQueryParams(['section' => 'warehouse-valuation-factors'])
        ->test(Configuration::class)
        ->assertOk()
        ->assertSee(__('Valuation factors'));
});
