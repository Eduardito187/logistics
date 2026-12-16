<?php

declare(strict_types=1);

use App\Models\Device;
use App\Models\User;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Modelo Device (binding usuario↔equipo): bucket de sesión, nombre legible, revocación/desalojo y
 * última actividad con ventana.
 */
function makeDevice(array $attrs = []): Device
{
    $user = User::factory()->create();

    return Device::create(array_merge([
        'uuid' => Uuid::generate()->value,
        'user_id' => $user->id,
        'fingerprint' => 'fp-'.Uuid::generate()->value,
        'platform' => 'android',
    ], $attrs));
}

it('resolveBucket deriva web/app por client_kind o plataforma', function (): void {
    expect(Device::resolveBucket('android', 'web'))->toBe('web')   // override explícito
        ->and(Device::resolveBucket('android', 'app'))->toBe('app')
        ->and(Device::resolveBucket('desktop', null))->toBe('web')
        ->and(Device::resolveBucket('browser', null))->toBe('web')
        ->and(Device::resolveBucket('android', null))->toBe('app')
        ->and(Device::resolveBucket(null, null))->toBe('app');
});

it('displayName prefiere el nombre del usuario, luego el modelo, luego la plataforma', function (): void {
    expect(makeDevice(['name' => 'Mi Tablet', 'model' => 'SM-T500'])->displayName())->toBe('Mi Tablet')
        ->and(makeDevice(['name' => Device::GENERIC_NAME, 'model' => 'SM-G991'])->displayName())->toBe('SM-G991');
});

it('displayName da una etiqueta legible por plataforma', function (): void {
    expect(makeDevice(['platform' => 'android', 'name' => null, 'model' => null])->displayName())->toBe('Android device')
        ->and(makeDevice(['platform' => 'ios', 'name' => null, 'model' => null])->displayName())->toBe('iOS device')
        ->and(makeDevice(['platform' => 'web', 'name' => null, 'model' => null])->displayName())->toBe('Web browser')
        ->and(makeDevice(['platform' => '', 'name' => null, 'model' => null])->displayName())->toBe('Unknown device')
        ->and(makeDevice(['platform' => 'linux', 'name' => null, 'model' => null])->displayName())->toBe('Linux device');
});

it('isRevoked / isActive reflejan revoked_at', function (): void {
    $device = makeDevice();

    expect($device->isRevoked())->toBeFalse()
        ->and($device->isActive())->toBeTrue();

    $device->forceFill(['revoked_at' => now()])->save();
    expect($device->isRevoked())->toBeTrue()
        ->and($device->isActive())->toBeFalse();
});

it('touchLastSeen marca la actividad y respeta la ventana', function (): void {
    $device = makeDevice(['last_seen_at' => null]);

    $device->touchLastSeen();
    expect($device->last_seen_at)->not->toBeNull();

    $first = $device->last_seen_at;
    $device->touchLastSeen(); // dentro de la ventana: no reescribe
    expect($device->last_seen_at->equalTo($first))->toBeTrue();
});

it('revoke borra tokens y marca revocado; supersede desaloja y es idempotente', function (): void {
    $device = makeDevice();
    $device->revoke();
    expect($device->isRevoked())->toBeTrue();

    $other = makeDevice();
    $other->supersede();
    expect($other->isRevoked())->toBeTrue()
        ->and($other->revoked_reason)->toBe(Device::REVOKED_REASON_SUPERSEDED);

    // Idempotente: volver a desalojar uno ya revocado no lanza.
    $other->supersede();
    expect($other->isRevoked())->toBeTrue();
});

it('expone las relaciones user y tokens', function (): void {
    $device = makeDevice();

    expect($device->user)->toBeInstanceOf(User::class)
        ->and($device->tokens()->get())->toHaveCount(0);
});
