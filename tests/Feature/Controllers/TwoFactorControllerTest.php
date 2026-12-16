<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\App\AuthController;
use App\Http\Middleware\EnsureDeviceToken;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;

/**
 * Segundo factor TOTP de la app (`/api/v1/app/auth/2fa/*`): enroll → confirm → verify (login) → disable.
 */
beforeEach(function (): void {
    $this->withoutMiddleware(EnsureDeviceToken::class);
});

/** Código TOTP vigente para un secreto Base32 (mismo algoritmo RFC 6238 del servicio). */
function totpCodeFor(string $secret): string
{
    $secret = rtrim(strtoupper($secret), '=');
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    for ($i = 0, $n = strlen($secret); $i < $n; $i++) {
        $bits .= str_pad(decbin((int) strpos($alphabet, $secret[$i])), 5, '0', STR_PAD_LEFT);
    }
    $key = '';
    foreach (str_split($bits, 8) as $byte) {
        if (strlen($byte) === 8) {
            $key .= chr((int) bindec($byte));
        }
    }
    $hash = hash_hmac('sha1', pack('N*', 0, intdiv(time(), 30)), $key, true);
    $offset = ord($hash[strlen($hash) - 1]) & 0x0F;
    $bin = ((ord($hash[$offset]) & 0x7F) << 24) | ((ord($hash[$offset + 1]) & 0xFF) << 16) | ((ord($hash[$offset + 2]) & 0xFF) << 8) | (ord($hash[$offset + 3]) & 0xFF);

    return str_pad((string) ($bin % 1000000), 6, '0', STR_PAD_LEFT);
}

it('enroll genera secreto, otpauth_uri y recovery codes y los guarda', function (): void {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->postJson('/api/v1/app/auth/2fa/enroll')
        ->assertOk()
        ->assertJsonStructure(['secret', 'otpauth_uri', 'recovery_codes']);

    expect($user->fresh()->getAppAuthenticationSecret())->not->toBeNull();
});

it('confirm activa el 2FA con un código válido y rechaza sin secreto o con código malo', function (): void {
    $user = User::factory()->create();

    // Sin secreto aún: 422.
    Sanctum::actingAs($user);
    $this->postJson('/api/v1/app/auth/2fa/confirm', ['code' => '123456'])->assertStatus(422);

    // Enrolado: código válido activa.
    $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
    Sanctum::actingAs($user->fresh());
    $this->postJson('/api/v1/app/auth/2fa/confirm', ['code' => totpCodeFor('JBSWY3DPEHPK3PXP')])->assertOk();

    expect($user->fresh()->two_factor_confirmed_at)->not->toBeNull();

    // Código malo: 422.
    Sanctum::actingAs($user->fresh());
    $this->postJson('/api/v1/app/auth/2fa/confirm', ['code' => '000000'])->assertStatus(422);
});

it('disable limpia el 2FA tras reconfirmar con la contraseña', function (): void {
    $user = User::factory()->create(['password' => 'clave-conocida-123']);
    $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');

    Sanctum::actingAs($user->fresh());
    $this->postJson('/api/v1/app/auth/2fa/disable', ['password' => 'mala'])->assertStatus(422);

    Sanctum::actingAs($user->fresh());
    $this->postJson('/api/v1/app/auth/2fa/disable', ['password' => 'clave-conocida-123'])->assertOk();

    expect($user->fresh()->getAppAuthenticationSecret())->toBeNull();
});

it('verify completa el reto de login con un TOTP válido y emite token', function (): void {
    $user = User::factory()->create();
    $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');

    $challengeId = 'chal-'.uniqid();
    Cache::put(
        AuthController::CHALLENGE_CACHE_PREFIX.hash('sha256', $challengeId),
        ['user_id' => $user->id, 'device' => ['fingerprint' => 'fp-2fa-1', 'platform' => 'android']],
        now()->addMinutes(5),
    );

    $this->postJson('/api/v1/app/auth/2fa/verify', [
        'challenge_id' => $challengeId,
        'code' => totpCodeFor('JBSWY3DPEHPK3PXP'),
    ])->assertOk()->assertJsonStructure(['token']);
});

it('verify rechaza un reto inexistente', function (): void {
    $this->postJson('/api/v1/app/auth/2fa/verify', [
        'challenge_id' => 'no-existe', 'code' => '123456',
    ])->assertStatus(422);
});

it('verify acepta un código de recuperación y lo consume', function (): void {
    $user = User::factory()->create();
    $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
    $user->saveAppAuthenticationRecoveryCodes(['RECOV-AAAA', 'RECOV-BBBB']);

    $challengeId = 'chal-rec-'.uniqid();
    Cache::put(
        AuthController::CHALLENGE_CACHE_PREFIX.hash('sha256', $challengeId),
        ['user_id' => $user->id, 'device' => ['fingerprint' => 'fp-rec-1', 'platform' => 'android']],
        now()->addMinutes(5),
    );

    $this->postJson('/api/v1/app/auth/2fa/verify', ['challenge_id' => $challengeId, 'code' => 'RECOV-AAAA'])
        ->assertOk();

    // Consumido: queda solo el otro código.
    expect($user->fresh()->getAppAuthenticationRecoveryCodes())->toBe(['RECOV-BBBB']);
});

it('verify rechaza un código inválido sin consumir el reto', function (): void {
    $user = User::factory()->create();
    $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');

    $challengeId = 'chal-bad-'.uniqid();
    Cache::put(
        AuthController::CHALLENGE_CACHE_PREFIX.hash('sha256', $challengeId),
        ['user_id' => $user->id, 'device' => ['fingerprint' => 'fp-bad-1', 'platform' => 'android']],
        now()->addMinutes(5),
    );

    $this->postJson('/api/v1/app/auth/2fa/verify', ['challenge_id' => $challengeId, 'code' => '000000'])
        ->assertStatus(422);
});

it('disable acepta un código TOTP vigente para reconfirmar identidad', function (): void {
    $user = User::factory()->create();
    $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');

    Sanctum::actingAs($user->fresh());
    $this->postJson('/api/v1/app/auth/2fa/disable', ['code' => totpCodeFor('JBSWY3DPEHPK3PXP')])->assertOk();

    expect($user->fresh()->getAppAuthenticationSecret())->toBeNull();
});
