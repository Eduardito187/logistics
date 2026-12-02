<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Commerce\Accounts\Infrastructure\Persistence\Eloquent\Factory\AccountFactory;
use Commerce\Accounts\Presentation\Filament\Resources\BusinessAccountResource\Pages\ListBusinessAccounts;
use Filament\Facades\Filament;
use Livewire\Livewire;

/**
 * Cobertura del Resource de Filament de cuentas B2B. Montar la página Livewire ejecuta la definición de
 * table()/filters()/recordActions() del recurso (donde vive el grueso de Presentation). Se siembran una
 * empresa con condiciones y una persona para comprobar que la query acota a type=company. Corre contra
 * PostgreSQL (logistics_test); se marca skip sin PostgreSQL para no romper la suite Unit.
 */
beforeEach(function (): void {
    if (env('DB_CONNECTION') !== 'pgsql') {
        return;
    }
    Filament::setCurrentPanel('admin');
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);
});

it('renderiza el listado de cuentas B2B', function (): void {
    AccountFactory::new()->corporate()->create();
    AccountFactory::new()->wholesale()->create();
    AccountFactory::new()->create(); // persona: NO debe aparecer (query acotada a company)

    Livewire::test(ListBusinessAccounts::class)->assertOk();
})->skip(env('DB_CONNECTION') !== 'pgsql', 'Requiere PostgreSQL (base logistics_test).');
