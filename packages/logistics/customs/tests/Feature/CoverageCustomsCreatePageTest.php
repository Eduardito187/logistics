<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Logistics\Customs\Presentation\Filament\Resources\BondedEntryResource\Pages\CreateBondedEntry;

/**
 * Smoke de render de la página de alta de entradas en depósito del admin: montar el componente Livewire
 * ejecuta el form() del recurso (schema de alta). No se maneja el envío del formulario (los forms v4 no
 * son driveables de forma fiable en test). Contra PostgreSQL (logistics_test); skip sin PostgreSQL.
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

it('renderiza la página de alta de una entrada en depósito', function (): void {
    Livewire::test(CreateBondedEntry::class)->assertOk();
});
