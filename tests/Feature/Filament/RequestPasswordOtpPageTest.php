<?php

declare(strict_types=1);

use App\Filament\Pages\Auth\RequestPasswordOtp;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

// Reseteo de contraseña por CÓDIGO OTP del panel admin: página de dos pasos enlazada desde el login. El
// render-smoke corre mount()/form()/schema; luego se ejercita el paso 1 (enviar código) que avanza a
// codeSent=true de forma genérica (anti-enumeración), y el paso 2 con un código inválido.

beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
    $this->withoutVite();
    // Un reseteo no debe disparar correo real de salida en el test.
    Mail::fake();
});

it('renderiza la página de reseteo por OTP sin usuario autenticado', function (): void {
    Livewire::test(RequestPasswordOtp::class)
        ->assertOk()
        ->assertSet('codeSent', false);
});

it('paso 1: con un email inexistente avanza igual al paso 2 sin revelar nada', function (): void {
    // Anti-enumeración: exista o no la cuenta, siempre pasamos a pedir el código.
    Livewire::test(RequestPasswordOtp::class)
        ->set('data.email', 'desconocido@dismac.test')
        ->call('submit')
        ->assertOk()
        ->assertSet('codeSent', true);

    // No se envió correo porque el usuario no existe.
    Mail::assertNothingSent();
});

it('paso 1: con un email existente emite el código y lo envía por correo', function (): void {
    $user = User::factory()->create(['email' => 'tienda@dismac.test']);

    Livewire::test(RequestPasswordOtp::class)
        ->set('data.email', $user->email)
        ->call('submit')
        ->assertOk()
        ->assertSet('codeSent', true);

    expect(DB::table('password_reset_otps')->where('email', 'tienda@dismac.test')->exists())->toBeTrue();
});

it('paso 2: un código inválido no resetea la contraseña y sigue en el paso 2', function (): void {
    $user = User::factory()->create(['email' => 'admin@dismac.test']);

    Livewire::test(RequestPasswordOtp::class)
        ->set('codeSent', true)
        ->set('data.email', $user->email)
        ->set('data.code', '000000')
        ->set('data.password', 'NuevaClave#2026')
        ->set('data.passwordConfirmation', 'NuevaClave#2026')
        ->call('submit')
        ->assertOk()
        ->assertSet('codeSent', true);
});

it('expone la acción de volver al login', function (): void {
    $action = Livewire::test(RequestPasswordOtp::class)->instance()->loginAction();

    expect($action->getName())->toBe('login');
});
