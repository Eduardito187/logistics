<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use App\Models\UserRole;
use Filament\Facades\Filament;
use Logistics\Carriers\Infrastructure\Persistence\Eloquent\Model\CarrierRecord;
use Logistics\Network\Domain\ValueObject\Department;
use Logistics\Network\Infrastructure\Persistence\Eloquent\NodeRecord;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Modelo User: 2FA de app (secreto/códigos cifrados por cast), identidad server-side de nodo/transportista,
 * y acceso al panel admin.
 */
it('guarda y lee el secreto TOTP, el holder y los códigos de recuperación', function (): void {
    $user = User::factory()->create(['email' => 'u2fa@dismac.test']);

    expect($user->getAppAuthenticationSecret())->toBeNull();

    $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
    $user->saveAppAuthenticationRecoveryCodes(['AAAA-BBBB', 'CCCC-DDDD']);

    $fresh = User::query()->find($user->id);
    expect($fresh->getAppAuthenticationSecret())->toBe('JBSWY3DPEHPK3PXP')
        ->and($fresh->getAppAuthenticationHolderName())->toBe('u2fa@dismac.test')
        ->and($fresh->getAppAuthenticationRecoveryCodes())->toBe(['AAAA-BBBB', 'CCCC-DDDD']);

    // null desactiva / limpia.
    $fresh->saveAppAuthenticationSecret(null);
    expect($fresh->getAppAuthenticationSecret())->toBeNull();
});

it('assignedNode devuelve el nodo en forma primitiva o null', function (): void {
    $node = NodeRecord::factory()->distributionCenter()->inDepartment(Department::SantaCruz)->create(['code' => 'CD-UM-01']);

    $withNode = User::factory()->create(['node_id' => $node->id]);
    $withoutNode = User::factory()->create(['node_id' => null]);
    $danglingNode = User::factory()->create(['node_id' => Uuid::generate()->value]);

    expect($withNode->assignedNode())->toMatchArray(['code' => 'CD-UM-01'])
        ->and($withoutNode->assignedNode())->toBeNull()
        ->and($danglingNode->assignedNode())->toBeNull();
});

it('assignedCarrier solo aplica al rol Transportista', function (): void {
    $carrier = CarrierRecord::factory()->create(['name' => 'Trans UM']);

    $carrierUser = User::factory()->create(['carrier_id' => $carrier->id]);
    UserRole::create(['user_id' => $carrierUser->id, 'role' => Role::Transportista]);

    $otherUser = User::factory()->create(['carrier_id' => $carrier->id]);
    UserRole::create(['user_id' => $otherUser->id, 'role' => Role::Chofer]);

    // Transportista cuyo carrier ya no existe: vínculo válido pero fila ausente → null.
    $dangling = User::factory()->create(['carrier_id' => Uuid::generate()->value]);
    UserRole::create(['user_id' => $dangling->id, 'role' => Role::Transportista]);

    expect($carrierUser->assignedCarrier())->toMatchArray(['name' => 'Trans UM'])
        ->and($otherUser->assignedCarrier())->toBeNull()
        ->and($dangling->assignedCarrier())->toBeNull();
});

it('devices es una relación HasMany', function (): void {
    $user = User::factory()->create();

    expect($user->devices()->get())->toHaveCount(0);
});

it('canAccessPanel permite a los roles de staff y bloquea a quien no tiene rol habilitado', function (): void {
    $admin = User::factory()->create();
    UserRole::create(['user_id' => $admin->id, 'role' => Role::Admin]);

    // Tripulante (ayudante) NO está en la lista de acceso al panel; sin rol tampoco.
    $tripulante = User::factory()->create();
    UserRole::create(['user_id' => $tripulante->id, 'role' => Role::Tripulante]);

    $sinRol = User::factory()->create();

    $panel = Filament::getPanel('admin');

    expect($admin->canAccessPanel($panel))->toBeTrue()
        ->and($tripulante->canAccessPanel($panel))->toBeFalse()
        ->and($sinRol->canAccessPanel($panel))->toBeFalse();
});
