<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Filament\Pages\NetworkGraph;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Logistics\Tracking\Domain\ValueObject\VisibleStatus;

// NET-001 + NET-003: la página "Network graph" monta (mount + getViewData, que consultan el QueryBus por el
// grafo de la red y el flujo de estados) y renderiza para un rol de oficina. Es solo oficina: un chofer no
// debe poder acceder.

beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);
});

it('renders the network graph page for an office user', function (): void {
    Livewire::test(NetworkGraph::class)->assertOk();
});

it('maps every visible status code to an English label', function (): void {
    $labels = NetworkGraph::stateLabels();

    // Debe cubrir todos los casos del enum para que el diagrama no caiga al humanizado por defecto.
    foreach (VisibleStatus::cases() as $status) {
        expect($labels)->toHaveKey($status->value);
    }
});

it('is office-only: a driver cannot access it', function (): void {
    $driver = User::factory()->create();
    $driver->assignRole(Role::Chofer);
    $this->actingAs($driver);

    expect(NetworkGraph::canAccess())->toBeFalse();
});
