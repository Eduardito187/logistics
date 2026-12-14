<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use App\Support\Realtime\UserRealtimeChannels;
use Logistics\Shared\Presentation\Realtime\RealtimeChannels;

// Contrato del tiempo real del Gemelo 3D del almacén. El servidor emite `warehouse.scene_updated` en un
// canal PRIVADO; el cliente (blade) se suscribe SOLO al canal que `UserRealtimeChannels::channelFor` le
// indica para su rol. Así `/broadcasting/auth` autoriza exactamente ese canal (no 403) y la señal llega.
// Antes el blade escuchaba un canal PÚBLICO con otro nombre: nunca llegaba nada.
//
// Se prueba la LÓGICA de autorización (determinista), no el endpoint HTTP: la firma de la suscripción la
// hace el broadcaster Pusher/Soketi, que necesita credenciales reales; la decisión de quién entra a cada
// canal es la de abajo, la MISMA que usa routes/channels.php (`mayJoin`).

function whRealtimeUser(Role $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

it('subscribes the office to the warehouse-wide channel and authorizes it', function (): void {
    $admin = whRealtimeUser(Role::Admin);
    $wide = RealtimeChannels::all(RealtimeChannels::TOPIC_WAREHOUSE);

    // El canal que el blade renderiza para la oficina = el global del tema (recibe todos los nodos, filtra
    // en el cliente por el nodo en pantalla).
    expect(UserRealtimeChannels::channelFor($admin, RealtimeChannels::TOPIC_WAREHOUSE))->toBe($wide);
    // Y ese canal está autorizado para la oficina (la misma regla de routes/channels.php): sin 403.
    expect(UserRealtimeChannels::mayJoin($admin, $wide))->toBeTrue();
})->with([Role::Admin, Role::Supervisor]);

it('authorizes a warehouse keeper only on their own node channel, never the wide one', function (): void {
    $keeper = whRealtimeUser(Role::Almacenero);
    $channel = UserRealtimeChannels::channelFor($keeper, RealtimeChannels::TOPIC_WAREHOUSE);

    // Sin nodo ligado hoy, el canal puede ser null (el blade no se suscribe → no 403). Si lo tiene, es el
    // de SU nodo, nunca el global.
    expect($channel === null || str_starts_with($channel, 'warehouse.node.'))->toBeTrue();
    expect(UserRealtimeChannels::mayJoin($keeper, RealtimeChannels::all(RealtimeChannels::TOPIC_WAREHOUSE)))->toBeFalse();
});

it('does not subscribe field roles to the warehouse channel (no 403 attempt)', function (Role $role): void {
    $user = whRealtimeUser($role);

    // Un rol de campo que no opera almacén no recibe canal → el blade no se suscribe → /broadcasting/auth
    // no se llama → no hay 403.
    expect(UserRealtimeChannels::channelFor($user, RealtimeChannels::TOPIC_WAREHOUSE))->toBeNull();
    expect(UserRealtimeChannels::mayJoin($user, RealtimeChannels::all(RealtimeChannels::TOPIC_WAREHOUSE)))->toBeFalse();
})->with([Role::Chofer, Role::Transportista]);
