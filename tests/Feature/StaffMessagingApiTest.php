<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Events\StaffMessagePosted;
use App\Http\Middleware\EnsureDeviceToken;
use App\Jobs\BroadcastInboxUpdated;
use App\Jobs\BroadcastStaffMessage;
use App\Jobs\SendStaffBroadcastPush;
use App\Models\User;
use App\Support\Staff\StaffInbox;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

// Mensajería INTERNA peer-to-peer: un operador escribe a otro(s); los mensajes se agrupan en hilos, el badge
// unificado sigue siendo `/app/inbox`, y el remitente SIEMPRE sale del token. Sobre las tablas de avisos.
beforeEach(function (): void {
    $this->withoutMiddleware(EnsureDeviceToken::class);
    Queue::fake();
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

function smUser(Role $role = Role::Chofer, ?string $nodeId = null): User
{
    $user = User::factory()->create(['node_id' => $nodeId]);
    $user->assignRole($role);

    return $user;
}

it('un operador envía a otro: el otro lo ve en su hilo y en su badge, y puede responder', function (): void {
    $sender = smUser(Role::Chofer);
    $recipient = smUser(Role::Tripulante);
    $outsider = smUser(Role::Tienda);

    Sanctum::actingAs($sender);
    $threadId = (string) $this->postJson('/api/v1/app/messages', [
        'audience' => ['user_ids' => [$recipient->id]],
        'title' => 'Coordinación',
        'body' => '¿Llegaste al punto de carga?',
    ])->assertStatus(201)
        ->assertJsonPath('data.participant_count', 2)
        ->json('data.thread_id');

    // El destinatario lo ve en su bandeja unificada (badge) y en su lista de hilos.
    Sanctum::actingAs($recipient);
    $this->getJson('/api/v1/app/inbox')->assertOk()->assertJsonPath('meta.unread', 1);

    $this->getJson('/api/v1/app/messages/threads')
        ->assertOk()
        ->assertJsonPath('data.0.thread_id', $threadId)
        ->assertJsonPath('data.0.unread', 1)
        ->assertJsonPath('data.0.last_message.body', '¿Llegaste al punto de carga?')
        ->assertJsonPath('data.0.last_message.sent_by.id', $sender->id)
        ->assertJsonPath('data.0.last_message.sent_by.name', $sender->name);

    $this->getJson('/api/v1/app/messages/threads/'.$threadId)
        ->assertOk()
        ->assertJsonPath('meta.unread', 1)
        ->assertJsonPath('meta.thread_id', $threadId)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.read', false)
        ->assertJsonPath('data.0.reply_to_id', null);

    // Responde en el mismo hilo.
    $replyId = (string) $this->postJson('/api/v1/app/messages', [
        'thread_id' => $threadId,
        'body' => 'Sí, en cinco minutos salgo.',
    ])->assertStatus(201)->assertJsonPath('data.thread_id', $threadId)->json('data.id');

    expect($replyId)->not->toBe($threadId);

    // El remitente original ahora tiene la respuesta sin leer en el hilo (su propio mensaje ya está leído).
    Sanctum::actingAs($sender);
    $this->getJson('/api/v1/app/messages/threads/'.$threadId)
        ->assertOk()
        ->assertJsonPath('meta.unread', 1)
        ->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/app/messages/threads')->assertOk()->assertJsonPath('data.0.unread', 1);

    // Un tercero que no participa no ve el hilo ni puede abrirlo.
    Sanctum::actingAs($outsider);
    $this->getJson('/api/v1/app/messages/threads')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/app/messages/threads/'.$threadId)->assertStatus(404);
    $this->getJson('/api/v1/app/inbox')->assertOk()->assertJsonPath('meta.unread', 0);
});

it('marcar leído un hilo baja el no-leído a cero para mí', function (): void {
    $sender = smUser(Role::Chofer);
    $recipient = smUser(Role::Tripulante);

    Sanctum::actingAs($sender);
    $threadId = (string) $this->postJson('/api/v1/app/messages', [
        'audience' => ['user_ids' => [$recipient->id]],
        'body' => 'Mensaje uno.',
    ])->assertStatus(201)->json('data.thread_id');
    $this->postJson('/api/v1/app/messages', ['thread_id' => $threadId, 'body' => 'Mensaje dos.'])->assertStatus(201);

    Sanctum::actingAs($recipient);
    $this->getJson('/api/v1/app/messages/threads/'.$threadId)->assertOk()->assertJsonPath('meta.unread', 2);

    $this->postJson('/api/v1/app/messages/threads/'.$threadId.'/read')
        ->assertOk()
        ->assertJsonPath('data.marked', 2);

    $this->getJson('/api/v1/app/messages/threads/'.$threadId)->assertOk()->assertJsonPath('meta.unread', 0);
    $this->getJson('/api/v1/app/inbox')->assertOk()->assertJsonPath('meta.unread', 0);
});

it('el remitente sale del token y no se puede responder a un hilo ajeno', function (): void {
    $sender = smUser(Role::Chofer);
    $recipient = smUser(Role::Tripulante);
    $outsider = smUser(Role::Tienda);

    Sanctum::actingAs($sender);
    $threadId = (string) $this->postJson('/api/v1/app/messages', [
        'audience' => ['user_ids' => [$recipient->id]],
        'body' => 'Privado.',
    ])->assertStatus(201)->json('data.thread_id');

    // El de afuera no puede continuar el hilo (no es participante).
    Sanctum::actingAs($outsider);
    $this->postJson('/api/v1/app/messages', ['thread_id' => $threadId, 'body' => 'Me cuelo.'])->assertStatus(404);

    // El remitente del mensaje siempre es el del token: aunque el hilo lo abrió el sender, lo que escriba el
    // destinatario queda a su nombre.
    Sanctum::actingAs($recipient);
    $msgId = (string) $this->postJson('/api/v1/app/messages', ['thread_id' => $threadId, 'body' => 'Respondo yo.'])
        ->assertStatus(201)->json('data.id');
    $message = collect($this->getJson('/api/v1/app/messages/threads/'.$threadId)->json('data'))
        ->firstWhere('id', $msgId);
    expect($message['sent_by']['id'])->toBe($recipient->id);
});

it('rechaza un envío sin audiencia y uno dirigido solo a uno mismo', function (): void {
    $sender = smUser(Role::Chofer);
    Sanctum::actingAs($sender);

    // Sin ningún criterio de audiencia.
    $this->postJson('/api/v1/app/messages', ['audience' => [], 'body' => 'Hola'])
        ->assertStatus(422)
        ->assertJsonPath('detail', 'Send at least one recipient: role, node_id or user_ids.');

    // Dirigido solo a sí mismo: no hay con quién conversar.
    $this->postJson('/api/v1/app/messages', ['audience' => ['user_ids' => [$sender->id]], 'body' => 'Hola'])
        ->assertStatus(422)
        ->assertJsonPath('detail', 'A message needs at least one recipient besides you.');
});

it('enviar un mensaje encola el push, el badge y el aviso de hilo, sin avisar al remitente del badge', function (): void {
    $sender = smUser(Role::Chofer);
    $recipient = smUser(Role::Tripulante);

    Sanctum::actingAs($sender);
    $response = $this->postJson('/api/v1/app/messages', [
        'audience' => ['user_ids' => [$recipient->id]],
        'body' => 'Aviso.',
    ])->assertStatus(201);
    $id = (string) $response->json('data.id');
    $threadId = (string) $response->json('data.thread_id');

    // Push reusando el job de avisos internos (data.type='inbox').
    Queue::assertPushed(SendStaffBroadcastPush::class, static fn (SendStaffBroadcastPush $job): bool => $job->broadcastId === $id);

    // Badge unificado: solo al destinatario, nunca al propio remitente.
    Queue::assertPushed(BroadcastInboxUpdated::class, static fn (BroadcastInboxUpdated $job): bool => $job->userIds === [$recipient->id]);

    // Aviso de hilo en vivo a todos los participantes, con el thread_id (sin contenido).
    Queue::assertPushed(BroadcastStaffMessage::class, static function (BroadcastStaffMessage $job) use ($threadId, $sender, $recipient): bool {
        return $job->threadId === $threadId
            && in_array($sender->id, $job->userIds, true)
            && in_array($recipient->id, $job->userIds, true);
    });
});

it('el evento de mensaje viaja por el canal privado del usuario, encolado, sin contenido', function (): void {
    $event = new StaffMessagePosted(42, 'thread-123');

    expect($event)->toBeInstanceOf(ShouldBroadcast::class)
        ->and($event)->not->toBeInstanceOf(ShouldBroadcastNow::class)
        ->and($event->broadcastAs())->toBe('staff.message')
        ->and($event->broadcastWith())->toBe(['thread_id' => 'thread-123'])
        ->and($event->broadcastOn()[0]->name)->toBe('private-user.42')
        ->and($event->broadcastQueue())->toBe((string) config('observability.metrics.queues.notifications', 'notifications'));
});

it('el job de aviso de hilo solo emite con transporte de tiempo real', function (): void {
    config(['broadcasting.default' => 'null']);
    Event::fake([StaffMessagePosted::class]);

    (new BroadcastStaffMessage([7, 8], 'thread-x'))->handle();

    Event::assertNotDispatched(StaffMessagePosted::class);

    config(['broadcasting.default' => 'log']);
    (new BroadcastStaffMessage([7, 8], 'thread-x'))->handle();
    Event::assertDispatched(StaffMessagePosted::class, static fn (StaffMessagePosted $e): bool => $e->userId === 7 && $e->threadId === 'thread-x');
    Event::assertDispatched(StaffMessagePosted::class, static fn (StaffMessagePosted $e): bool => $e->userId === 8);

    expect(StaffInbox::realtimeEnabled())->toBeTrue();
});
