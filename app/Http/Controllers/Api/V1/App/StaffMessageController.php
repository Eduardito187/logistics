<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\App;

use App\Enums\Role;
use App\Http\Problem\ErrorCode;
use App\Http\Problem\ProblemDetails;
use App\Http\Support\ApiPagination;
use App\Jobs\BroadcastStaffMessage;
use App\Jobs\SendStaffBroadcastPush;
use App\Support\Staff\StaffAudienceResolver;
use App\Support\Staff\StaffInbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use stdClass;
use Throwable;

/**
 * Mensajería INTERNA peer-to-peer entre operadores (operador → operador), sobre las tablas de avisos internos
 * que ya existen (`staff_broadcasts` + `staff_broadcast_recipients`). Un mensaje directo es una fila de
 * `staff_broadcasts` con `kind = 'direct'` agrupada por `thread_id`; el fan-out a los participantes reusa
 * `staff_broadcast_recipients`, así el badge unificado de `/app/inbox`, el push ({@see SendStaffBroadcastPush})
 * y el tiempo real funcionan sin duplicar nada.
 *
 *  - POST /app/messages                         inicia un hilo (con `audience`) o lo continúa (con `thread_id`)
 *  - GET  /app/messages/threads                 mis hilos, con el último mensaje y mi no-leído por hilo
 *  - GET  /app/messages/threads/{threadId}      mensajes del hilo (solo si soy participante)
 *  - POST /app/messages/threads/{threadId}/read marca leído todo el hilo para mí
 *
 * Cualquier rol autenticado de la app envía; el remitente SIEMPRE sale del token, nunca del cuerpo. Un operador
 * solo ve los hilos en los que participa. El contenido nunca viaja por el socket: el aviso en vivo lleva solo
 * `{thread_id}` ({@see StaffMessagePosted}) y el badge, `{unread}` ({@see StaffInbox::changed()}); la app vuelve
 * a pedir el hilo y la bandeja.
 */
final class StaffMessageController
{
    public function __construct(
        private readonly StaffInbox $staffInbox,
        private readonly StaffAudienceResolver $audience,
    ) {}

    /**
     * Inicia un hilo nuevo o continúa uno existente. Sin `thread_id` se resuelve la audiencia (rol / tienda /
     * personas puntuales) como en un aviso interno; con `thread_id` se responde a un hilo del que ya soy
     * participante y el mensaje llega a todos los participantes.
     */
    public function send(Request $request): JsonResponse
    {
        /** @var array{thread_id?: string|null, audience?: array{role?: string|null, node_id?: string|null, user_ids?: list<int>|null}, title?: string|null, body: string, link?: string|null} $data */
        $data = $request->validate([
            'thread_id' => ['sometimes', 'nullable', 'uuid'],
            'audience' => ['sometimes', 'array'],
            'audience.role' => ['sometimes', 'nullable', 'string', Rule::in(array_map(static fn (Role $r): string => $r->value, Role::cases()))],
            'audience.node_id' => ['sometimes', 'nullable', 'uuid'],
            'audience.user_ids' => ['sometimes', 'nullable', 'array', 'max:500'],
            'audience.user_ids.*' => ['required', 'integer', 'min:1'],
            'title' => ['sometimes', 'nullable', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:1000'],
            'link' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $senderId = $this->userId($request);
        $threadId = isset($data['thread_id']) && $data['thread_id'] !== '' ? (string) $data['thread_id'] : null;

        if ($threadId !== null) {
            // Continuar un hilo: debo ser participante; el mensaje va a todos los participantes del hilo.
            if (!$this->isParticipant($threadId, $senderId)) {
                return ProblemDetails::fromCode(ErrorCode::NotFound, 'Thread not found.')->toResponse($request);
            }
            $participants = $this->threadParticipants($threadId);
            $replyToId = $this->lastMessageId($threadId);
        } else {
            // Iniciar un hilo: resolver la audiencia y abrir uno nuevo (su id es el thread_id de todos).
            $audience = array_intersect_key((array) ($data['audience'] ?? []), ['role' => true, 'node_id' => true, 'user_ids' => true]);
            if (($audience['user_ids'] ?? []) === []) {
                unset($audience['user_ids']);
            }
            $recipients = $this->audience->resolve($audience);
            if ($recipients === null) {
                return ProblemDetails::fromCode(ErrorCode::ValidationFailed, 'Send at least one recipient: role, node_id or user_ids.')->toResponse($request);
            }
            // El remitente siempre participa; debe haber al menos otra persona además de él.
            $others = array_values(array_filter($recipients, static fn (int $id): bool => $id !== $senderId));
            if ($others === []) {
                return ProblemDetails::fromCode(ErrorCode::BusinessRuleViolation, 'A message needs at least one recipient besides you.')->toResponse($request);
            }
            $participants = array_values(array_unique([...$others, $senderId]));
            $threadId = (string) Str::uuid7();
            $replyToId = null;
        }

        // El primer mensaje ES el hilo: su id es el thread_id. Toda respuesta estrena un id propio.
        $messageId = $replyToId === null ? $threadId : (string) Str::uuid7();

        $this->persist($messageId, $threadId, $replyToId, $data, $senderId, $participants);

        return new JsonResponse([
            'data' => ['id' => $messageId, 'thread_id' => $threadId, 'participant_count' => count($participants)],
        ], 201);
    }

    /**
     * Mis hilos, del más reciente al más viejo, cada uno con su último mensaje, los participantes y mi no-leído.
     */
    public function threads(Request $request): JsonResponse
    {
        $userId = $this->userId($request);

        // Mis hilos, ordenados por su mensaje más reciente. Se agrupa por hilo (en vez de DISTINCT) para que
        // Postgres admita ordenar por un agregado que no está en el SELECT.
        $threadIds = DB::table('staff_broadcast_recipients as r')
            ->join('staff_broadcasts as b', 'b.id', '=', 'r.broadcast_id')
            ->where('r.user_id', $userId)
            ->whereNotNull('b.thread_id')
            ->groupBy('b.thread_id')
            ->orderByRaw('max(b.created_at) desc')
            ->limit(StaffInbox::WINDOW)
            ->pluck('b.thread_id')
            ->map(static fn (mixed $id): string => (string) $id)
            ->all();

        if ($threadIds === []) {
            return new JsonResponse(ApiPagination::paginate([], $request));
        }

        $messages = DB::table('staff_broadcasts')
            ->whereIn('thread_id', $threadIds)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->get()->all();

        $unread = [];
        foreach (DB::table('staff_broadcast_recipients as r')
            ->join('staff_broadcasts as b', 'b.id', '=', 'r.broadcast_id')
            ->where('r.user_id', $userId)->whereNull('r.read_at')->whereIn('b.thread_id', $threadIds)
            ->groupBy('b.thread_id')->selectRaw('b.thread_id, count(*) as n')->get() as $row) {
            $unread[(string) $row->thread_id] = (int) $row->n;
        }

        $participants = $this->participantsByThread(array_values($threadIds));
        $names = $this->names($this->collectUserIds(array_values($messages), $participants));

        $latest = [];
        foreach ($messages as $row) {
            $threadId = (string) $row->thread_id;
            if (!isset($latest[$threadId])) {
                $latest[$threadId] = $row;
            }
        }

        $items = [];
        foreach ($threadIds as $threadId) {
            if (!isset($latest[$threadId])) {
                continue;
            }
            $items[] = [
                'thread_id' => $threadId,
                'last_message' => $this->presentMessage($latest[$threadId], $names),
                'participants' => array_values(array_map(static fn (int $id): array => ['id' => $id, 'name' => $names[$id] ?? null], $participants[$threadId] ?? [])),
                'unread' => $unread[$threadId] ?? 0,
            ];
        }

        return new JsonResponse(ApiPagination::paginate($items, $request));
    }

    /**
     * Mensajes de un hilo (del más viejo al más nuevo), solo si soy participante. `meta.unread` es mi no-leído
     * del hilo.
     */
    public function thread(Request $request, string $threadId): JsonResponse
    {
        $userId = $this->userId($request);
        if (!$this->isParticipant($threadId, $userId)) {
            return ProblemDetails::fromCode(ErrorCode::NotFound, 'Thread not found.')->toResponse($request);
        }

        $rows = DB::table('staff_broadcasts as b')
            ->leftJoin('staff_broadcast_recipients as r', static function ($join) use ($userId): void {
                $join->on('r.broadcast_id', '=', 'b.id')->where('r.user_id', '=', $userId);
            })
            ->where('b.thread_id', $threadId)
            ->orderBy('b.created_at')->orderBy('b.id')
            ->get(['b.id', 'b.thread_id', 'b.title', 'b.body', 'b.link', 'b.created_at', 'b.sent_by', 'b.reply_to_id', 'r.read_at'])
            ->all();

        $senderIds = [];
        foreach ($rows as $row) {
            if (is_numeric($row->sent_by)) {
                $senderIds[] = (int) $row->sent_by;
            }
        }
        $names = $this->names($senderIds);

        $messages = array_values(array_map(fn (stdClass $row): array => $this->presentMessage($row, $names) + [
            'read' => $row->read_at !== null,
        ], $rows));

        $unread = DB::table('staff_broadcast_recipients as r')
            ->join('staff_broadcasts as b', 'b.id', '=', 'r.broadcast_id')
            ->where('r.user_id', $userId)->whereNull('r.read_at')->where('b.thread_id', $threadId)
            ->count();

        $envelope = ApiPagination::envelope($messages, count($messages), $request);
        $envelope['meta']['unread'] = $unread;
        $envelope['meta']['thread_id'] = $threadId;

        return new JsonResponse($envelope);
    }

    /**
     * Marca leído, para mí, todo el hilo. Si algo cambió, avisa en vivo el nuevo no-leído a mis dispositivos.
     */
    public function read(Request $request, string $threadId): JsonResponse
    {
        $userId = $this->userId($request);
        if (!$this->isParticipant($threadId, $userId)) {
            return ProblemDetails::fromCode(ErrorCode::NotFound, 'Thread not found.')->toResponse($request);
        }

        $ids = DB::table('staff_broadcasts')->where('thread_id', $threadId)->pluck('id')->all();
        $updated = DB::table('staff_broadcast_recipients')
            ->whereIn('broadcast_id', $ids)
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->update(['read_at' => now(), 'updated_at' => now()]);

        if ($updated > 0) {
            $this->staffInbox->changed([$userId]);
        }

        return new JsonResponse(['data' => ['thread_id' => $threadId, 'marked' => $updated]]);
    }

    /**
     * Persiste el mensaje y su fan-out en una transacción, y luego ENCOLA el push, el aviso de badge y el aviso
     * de hilo. El remitente queda con su propia copia ya leída y sin pendiente de push (no se avisa a sí mismo).
     *
     * @param array{title?: string|null, body: string, link?: string|null} $data
     * @param list<int>                                                    $participants
     */
    private function persist(string $messageId, string $threadId, ?string $replyToId, array $data, int $senderId, array $participants): void
    {
        $now = now();
        $title = isset($data['title']) ? trim((string) $data['title']) : '';
        $link = isset($data['link']) && trim((string) $data['link']) !== '' ? trim((string) $data['link']) : null;

        DB::transaction(static function () use ($messageId, $threadId, $replyToId, $title, $data, $link, $senderId, $participants, $now): void {
            DB::table('staff_broadcasts')->insert([
                'id' => $messageId,
                'title' => $title,
                'body' => trim($data['body']),
                'link' => $link,
                'audience' => json_encode(['user_ids' => $participants], JSON_THROW_ON_ERROR),
                'sent_by' => $senderId > 0 ? $senderId : null,
                'recipient_count' => count($participants),
                'kind' => 'direct',
                'thread_id' => $threadId,
                'reply_to_id' => $replyToId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach (array_chunk($participants, 500) as $chunk) {
                DB::table('staff_broadcast_recipients')->insert(array_map(static fn (int $userId): array => [
                    'id' => (string) Str::uuid7(),
                    'broadcast_id' => $messageId,
                    'user_id' => $userId,
                    // El propio remitente ve su mensaje ya leído y no recibe push de sí mismo.
                    'read_at' => $userId === $senderId ? $now : null,
                    'pushed_at' => $userId === $senderId ? $now : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $chunk));
            }
        });

        $others = array_values(array_filter($participants, static fn (int $id): bool => $id !== $senderId));

        // Push a los destinatarios (reusa el job de avisos: data.type='inbox'); si encolar falla, igual quedó
        // en la bandeja de cada uno.
        try {
            SendStaffBroadcastPush::dispatch($messageId);
        } catch (Throwable $e) {
            report($e);
        }

        // Badge unificado: a cada destinatario (no al remitente) le cambió el no-leído de `/app/inbox`.
        $this->staffInbox->changed($others);

        // Aviso de hilo en vivo a todos los participantes (incluido el remitente, para sus otros dispositivos).
        try {
            BroadcastStaffMessage::dispatch($participants, $threadId);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function isParticipant(string $threadId, int $userId): bool
    {
        return DB::table('staff_broadcast_recipients as r')
            ->join('staff_broadcasts as b', 'b.id', '=', 'r.broadcast_id')
            ->where('b.thread_id', $threadId)
            ->where('r.user_id', $userId)
            ->exists();
    }

    /**
     * Participantes de un hilo: todos los user_id con copia en algún mensaje del hilo.
     *
     * @return list<int>
     */
    private function threadParticipants(string $threadId): array
    {
        return array_values(
            DB::table('staff_broadcast_recipients as r')
                ->join('staff_broadcasts as b', 'b.id', '=', 'r.broadcast_id')
                ->where('b.thread_id', $threadId)
                ->distinct()
                ->pluck('r.user_id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all(),
        );
    }

    private function lastMessageId(string $threadId): ?string
    {
        $id = DB::table('staff_broadcasts')->where('thread_id', $threadId)
            ->orderByDesc('created_at')->orderByDesc('id')->value('id');

        return is_scalar($id) ? (string) $id : null;
    }

    /**
     * Participantes por hilo (una consulta para todos los hilos pedidos).
     *
     * @param  list<string>             $threadIds
     * @return array<string, list<int>>
     */
    private function participantsByThread(array $threadIds): array
    {
        $byThread = [];
        foreach (DB::table('staff_broadcast_recipients as r')
            ->join('staff_broadcasts as b', 'b.id', '=', 'r.broadcast_id')
            ->whereIn('b.thread_id', $threadIds)
            ->distinct()
            ->get(['b.thread_id', 'r.user_id']) as $row) {
            $byThread[(string) $row->thread_id][] = (int) $row->user_id;
        }

        foreach ($byThread as $threadId => $ids) {
            $byThread[$threadId] = array_values(array_unique($ids));
        }

        return $byThread;
    }

    /**
     * Todos los ids de usuario que aparecen como remitentes de los mensajes o como participantes.
     *
     * @param  list<stdClass>           $messages
     * @param  array<string, list<int>> $participants
     * @return list<int>
     */
    private function collectUserIds(array $messages, array $participants): array
    {
        $ids = [];
        foreach ($messages as $row) {
            if (is_numeric($row->sent_by)) {
                $ids[(int) $row->sent_by] = true;
            }
        }
        foreach ($participants as $list) {
            foreach ($list as $id) {
                $ids[$id] = true;
            }
        }

        return array_keys($ids);
    }

    /**
     * Nombre legible de cada usuario (nunca el UUID).
     *
     * @param  list<int>          $userIds
     * @return array<int, string>
     */
    private function names(array $userIds): array
    {
        $userIds = array_values(array_unique($userIds));
        if ($userIds === []) {
            return [];
        }

        $names = [];
        foreach (DB::table('users')->whereIn('id', $userIds)->get(['id', 'name']) as $row) {
            $names[(int) $row->id] = (string) $row->name;
        }

        return $names;
    }

    /**
     * @param  array<int, string>                                                                                                                                                                         $names
     * @return array{id: string, thread_id: string|null, reply_to_id: string|null, title: string, body: string, link: string|null, sent_at: string|null, sent_by: array{id: int, name: string|null}|null}
     */
    private function presentMessage(stdClass $row, array $names): array
    {
        $senderId = is_numeric($row->sent_by ?? null) ? (int) $row->sent_by : null;

        return [
            'id' => (string) $row->id,
            'thread_id' => isset($row->thread_id) ? (string) $row->thread_id : null,
            'reply_to_id' => isset($row->reply_to_id) ? (string) $row->reply_to_id : null,
            'title' => (string) $row->title,
            'body' => (string) $row->body,
            'link' => is_string($row->link ?? null) && $row->link !== '' ? $row->link : null,
            'sent_at' => $this->iso($row->created_at ?? null),
            'sent_by' => $senderId !== null ? ['id' => $senderId, 'name' => $names[$senderId] ?? null] : null,
        ];
    }

    private function userId(Request $request): int
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_numeric($id) ? (int) $id : 0;
    }

    private function iso(mixed $value): ?string
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->toAtomString();
        } catch (Throwable) {
            return null;
        }
    }
}
