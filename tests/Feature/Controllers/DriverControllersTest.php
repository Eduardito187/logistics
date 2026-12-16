<?php

declare(strict_types=1);

use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * App de campo del chofer (Vue+Inertia, sesión web): login/logout ligado a driver_id, «mi ruta de hoy» y
 * confirmar entrega (POD por el dominio).
 */
beforeEach(function (): void {
    $this->withoutVite();
});

function driverAccount(): User
{
    return User::factory()->create([
        'email' => 'chofer@dismac.test',
        'password' => 'clave-chofer-123',
        'driver_id' => Uuid::generate()->value,
    ]);
}

// --- DriverAuthController -----------------------------------------------------------------------------

it('la página de login del chofer renderiza cuando no hay sesión', function (): void {
    $this->get('/app/login')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Driver/Login', false));
});

it('un chofer ya logueado es redirigido a su ruta', function (): void {
    $this->actingAs(driverAccount())->get('/app/login')->assertRedirect('/app/driver');
});

it('login válido de un chofer redirige a su ruta', function (): void {
    driverAccount();

    $this->post('/app/login', ['email' => 'chofer@dismac.test', 'password' => 'clave-chofer-123'])
        ->assertRedirect('/app/driver');
});

it('login rechaza credenciales inválidas y cuentas que no son de chofer', function (): void {
    driverAccount();
    $this->post('/app/login', ['email' => 'chofer@dismac.test', 'password' => 'mala'])
        ->assertSessionHasErrors('email');

    // Cuenta válida pero sin driver_id: no entra a la app de campo.
    User::factory()->create(['email' => 'oficina@dismac.test', 'password' => 'clave-123', 'driver_id' => null]);
    $this->post('/app/login', ['email' => 'oficina@dismac.test', 'password' => 'clave-123'])
        ->assertSessionHasErrors('email');
});

it('logout redirige al login', function (): void {
    $this->actingAs(driverAccount())->post('/app/logout')->assertRedirect('/app/login');
});

// --- DriverRouteController ----------------------------------------------------------------------------

it('«mi ruta» muestra hasRoute=false cuando el chofer no tiene ruta', function (): void {
    $this->actingAs(driverAccount())
        ->get('/app/driver')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Driver/Today', false)->where('hasRoute', false));
});

it('iniciar ruta sin ruta asignada vuelve con error', function (): void {
    $this->actingAs(driverAccount())
        ->post('/app/driver/route/start')
        ->assertRedirect()
        ->assertSessionHas('error');
});

// --- DriverDeliveryController -------------------------------------------------------------------------

it('confirmar entrega valida la confirmación', function (): void {
    $this->actingAs(driverAccount())
        ->post('/app/driver/stops/'.Uuid::generate()->value.'/deliver', [])
        ->assertSessionHasErrors('confirmation');
});

it('confirmar entrega de un envío sin productos vuelve con error', function (): void {
    $this->actingAs(driverAccount())
        ->post('/app/driver/stops/'.Uuid::generate()->value.'/deliver', ['confirmation' => 'Juan Perez'])
        ->assertRedirect()
        ->assertSessionHas('error');
});
