<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use App\Models\UserRole;
use Logistics\Shipments\Infrastructure\Persistence\Eloquent\ShipmentRecord;

/**
 * Endpoint JSON del command palette (⌘K): solo oficina (admin/supervisor), agrupa resultados con su enlace,
 * nunca expone UUID como texto.
 */
function cockpitUser(Role $role): User
{
    $user = User::factory()->create();
    UserRole::create(['user_id' => $user->id, 'role' => $role]);

    return $user;
}

it('devuelve resultados agrupados para un admin', function (): void {
    ShipmentRecord::factory()->create(['external_id' => 'CMDK-9001', 'customer_name' => 'CMDK Cliente']);

    $this->actingAs(cockpitUser(Role::Admin))
        ->get('/cockpit/search?q=CMDK')
        ->assertOk()
        ->assertJsonStructure(['groups' => [['group', 'items' => [['title', 'subtitle', 'icon', 'url']]]]]);
});

it('con una consulta corta devuelve sin grupos', function (): void {
    $this->actingAs(cockpitUser(Role::Supervisor))
        ->get('/cockpit/search?q=a')
        ->assertOk()
        ->assertJson(['groups' => []]);
});

it('bloquea a quien no es oficina (403)', function (): void {
    $this->actingAs(cockpitUser(Role::Chofer))
        ->get('/cockpit/search?q=CMDK')
        ->assertForbidden();
});
