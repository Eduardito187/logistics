<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Events\StaffMessagePosted;
use App\Support\Staff\StaffInbox;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Emite `staff.message` {thread_id} a cada participante de un hilo cuando se publica un mensaje directo.
 *
 * Corre en la cola `notifications`, nunca en el request (nada de I/O externo síncrono). El badge unificado ya
 * lo avisa `inbox.updated` vía {@see StaffInbox::changed()}; este evento le dice a la app CUÁL hilo refrescar
 * si lo tiene abierto, sin mandar el contenido. Un solo intento (best-effort): sin servidor de sockets
 * (`BROADCAST_CONNECTION=null`) no hace nada.
 */
final class BroadcastStaffMessage implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    /**
     * @param list<int> $userIds
     */
    public function __construct(
        public readonly array $userIds,
        public readonly string $threadId,
    ) {
        $this->onQueue((string) config('observability.metrics.queues.notifications', 'notifications'));
    }

    public function handle(): void
    {
        if (!StaffInbox::realtimeEnabled()) {
            return;
        }

        foreach (array_values(array_unique(array_filter($this->userIds, static fn (int $id): bool => $id > 0))) as $userId) {
            StaffMessagePosted::dispatch($userId, $this->threadId);
        }
    }
}
