<?php

declare(strict_types=1);

use App\Auth\PasswordOtp\PasswordOtpMail;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

/**
 * Endpoints públicos de reseteo por OTP de la app (`/api/v1/app/auth/password/*`): respuesta genérica
 * (no enumera correos) y 422 si el código no sirve.
 */
beforeEach(function (): void {
    $this->withoutMiddleware(); // omite el throttle del endpoint público
});

it('forgot responde genérico y emite el OTP si el usuario existe', function (): void {
    Mail::fake();
    User::factory()->create(['email' => 'fp@dismac.test']);

    $this->postJson('/api/v1/app/auth/password/forgot', ['email' => 'fp@dismac.test'])
        ->assertOk()
        ->assertJsonStructure(['message']);

    Mail::assertQueued(PasswordOtpMail::class);
});

it('forgot responde genérico sin emitir si el usuario no existe', function (): void {
    Mail::fake();

    $this->postJson('/api/v1/app/auth/password/forgot', ['email' => 'nadie@dismac.test'])
        ->assertOk();

    Mail::assertNothingOutgoing();
});

it('forgot valida el email', function (): void {
    $this->postJson('/api/v1/app/auth/password/forgot', [])->assertStatus(422);
});

it('reset cambia la contraseña con un código válido', function (): void {
    User::factory()->create(['email' => 'rst@dismac.test']);
    DB::table('password_reset_otps')->insert([
        'email' => 'rst@dismac.test',
        'code_hash' => Hash::make('123456'),
        'expires_at' => Carbon::now()->addMinutes(10),
        'attempts' => 0,
        'created_at' => Carbon::now(),
    ]);

    $this->postJson('/api/v1/app/auth/password/reset', [
        'email' => 'rst@dismac.test', 'code' => '123456', 'password' => 'clave-nueva-123',
    ])->assertOk();

    $user = User::query()->where('email', 'rst@dismac.test')->first();
    expect(Hash::check('clave-nueva-123', (string) $user->password))->toBeTrue();
});

it('reset devuelve 422 si el código es inválido', function (): void {
    User::factory()->create(['email' => 'rst2@dismac.test']);

    $this->postJson('/api/v1/app/auth/password/reset', [
        'email' => 'rst2@dismac.test', 'code' => '000000', 'password' => 'clave-nueva-123',
    ])->assertStatus(422);
});
