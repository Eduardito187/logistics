<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Http\Support\RoleCapabilities;

/**
 * Capacidades server-driven del menú de la app: set base por rol + opcionales por feature flag, sin
 * duplicados. Admin recibe el catálogo completo.
 */
it('devuelve un set de capacidades por cada rol (base, sin flags)', function (Role $role): void {
    $caps = RoleCapabilities::for($role);

    expect($caps)->toBeArray()
        ->and($caps)->toBe(array_values(array_unique($caps))); // sin duplicados
    foreach ($caps as $cap) {
        expect($cap)->toBeString()->toContain('.');
    }
})->with(Role::cases());

it('Admin recibe el catálogo completo (all)', function (): void {
    expect(RoleCapabilities::for(Role::Admin))->toBe(RoleCapabilities::all());
});

it('las capacidades opcionales solo aparecen con su bandera encendida', function (): void {
    $sinFlag = RoleCapabilities::for(Role::Chofer);
    $conFlag = RoleCapabilities::for(Role::Chofer, ['pod_signature' => true]);

    expect($sinFlag)->not->toContain(RoleCapabilities::DELIVERY_SIGNATURE)
        ->and($conFlag)->toContain(RoleCapabilities::DELIVERY_SIGNATURE)
        // La bandera en false no agrega la opcional.
        ->and(RoleCapabilities::for(Role::Chofer, ['pod_signature' => false]))->not->toContain(RoleCapabilities::DELIVERY_SIGNATURE);
});

it('Almacenero expone las capacidades operativas de piso', function (): void {
    $caps = RoleCapabilities::for(Role::Almacenero);

    expect($caps)->toContain(RoleCapabilities::NODE_RECEIVE)
        ->and($caps)->toContain(RoleCapabilities::PICKING_SCAN)
        ->and($caps)->toContain(RoleCapabilities::LABELS_PRINT);
});

it('forRoles une varios roles sin duplicar y una lista vacía da vacío', function (): void {
    $union = RoleCapabilities::forRoles([Role::Chofer, Role::Preparador]);
    $chofer = RoleCapabilities::for(Role::Chofer);
    $prep = RoleCapabilities::for(Role::Preparador);

    expect($union)->toBe(array_values(array_unique($union)))
        ->and(count($union))->toBeLessThanOrEqual(count($chofer) + count($prep))
        ->and(RoleCapabilities::forRoles([]))->toBe([]);

    foreach (array_merge($chofer, $prep) as $cap) {
        expect($union)->toContain($cap);
    }
});
