<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Features\FeatureFlags;
use App\Filament\Resources\FeatureFlagResource;
use App\Filament\Resources\FeatureFlagResource\Pages\CreateFeatureFlag;
use App\Filament\Resources\FeatureFlagResource\Pages\EditFeatureFlag;
use App\Filament\Resources\FeatureFlagResource\Pages\ListFeatureFlags;
use App\Models\FeatureFlag;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;

/**
 * Feature del store runtime de feature flags (ADR 013): resolución contra la base real y el admin Filament.
 */
it('seeds the known catalog disabled by default', function (): void {
    $flag = FeatureFlag::query()->where('name', 'demand_forecast')->first();

    expect($flag)->not->toBeNull();
    expect($flag->enabled)->toBeFalse();
    expect($flag->rollout_percentage)->toBe(0);

    // Un flag SEMBRADO pero apagado es un kill-switch maestro: queda OFF pase lo que pase el `$default`
    // (el default del gate solo aplica a un flag INEXISTENTE; ver el caso 'nope' en el test de abajo).
    $flags = app(FeatureFlags::class);
    expect($flags->active('demand_forecast'))->toBeFalse();
    expect($flags->active('demand_forecast', null, true))->toBeFalse();
})->skip(env('DB_CONNECTION') !== 'pgsql', 'Requiere PostgreSQL (base logistics_test).');

it('resolves an enabled flag at 100% and an unknown flag to its default', function (): void {
    FeatureFlag::query()->create(['name' => 'full_on', 'enabled' => true, 'rollout_percentage' => 100]);

    $flags = app(FeatureFlags::class);

    expect($flags->active('full_on'))->toBeTrue();
    // Flag inexistente ⇒ default.
    expect($flags->active('nope'))->toBeFalse();
    expect($flags->active('nope', null, true))->toBeTrue();
})->skip(env('DB_CONNECTION') !== 'pgsql', 'Requiere PostgreSQL (base logistics_test).');

it('reflects a toggle immediately: saving invalidates the read cache', function (): void {
    $flags = app(FeatureFlags::class);

    $flag = FeatureFlag::query()->create(['name' => 'ramp', 'enabled' => false, 'rollout_percentage' => 100]);
    expect($flags->active('ramp'))->toBeFalse();

    // Togglear guarda ⇒ el modelo invalida la caché ⇒ efecto inmediato (sin esperar al TTL).
    $flag->update(['enabled' => true]);
    expect($flags->active('ramp'))->toBeTrue();
})->skip(env('DB_CONNECTION') !== 'pgsql', 'Requiere PostgreSQL (base logistics_test).');

it('renders the admin resource (list, create, edit) for an admin', function (): void {
    Filament::setCurrentPanel('admin');
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);
    $this->withoutVite();

    $flag = FeatureFlag::query()->create(['name' => 'ui_flag', 'enabled' => true, 'rollout_percentage' => 50]);

    Livewire::test(ListFeatureFlags::class)->assertOk();
    Livewire::test(CreateFeatureFlag::class)->assertOk();
    Livewire::test(EditFeatureFlag::class, ['record' => $flag->getKey()])->assertOk();
})->skip(env('DB_CONNECTION') !== 'pgsql', 'Requiere PostgreSQL (base logistics_test).');

it('is admin-only: a supervisor cannot access the resource', function (): void {
    $supervisor = User::factory()->create();
    $supervisor->assignRole(Role::Supervisor);
    Auth::login($supervisor);

    expect(FeatureFlagResource::canAccess())->toBeFalse();

    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    Auth::login($admin);

    expect(FeatureFlagResource::canAccess())->toBeTrue();
})->skip(env('DB_CONNECTION') !== 'pgsql', 'Requiere PostgreSQL (base logistics_test).');
