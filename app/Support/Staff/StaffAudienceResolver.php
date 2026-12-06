<?php

declare(strict_types=1);

namespace App\Support\Staff;

use Illuminate\Support\Facades\DB;

/**
 * Resuelve una audiencia interna (rol / tienda / personas puntuales) a la lista de ids de usuario que la
 * cumplen. Es el mismo criterio con el que el admin arma un aviso masivo ({@see StaffInbox}); se extrae aquí
 * para que la mensajería peer-to-peer (`/app/messages`) lo reutilice sin duplicarlo.
 *
 * Criterio: si vienen rol Y tienda, se exige cumplir ambos; `user_ids` se SUMA a lo anterior. Se topan los
 * resultados para no barrer toda la tabla por error.
 */
final class StaffAudienceResolver
{
    /** Tope de destinatarios por envío (protege de un envío masivo por error). */
    public const MAX_RECIPIENTS = 5000;

    /**
     * Ids de usuario que cumplen el alcance. `null` si no vino ningún criterio (rol, tienda ni user_ids con
     * alguien); lista vacía si el criterio vino pero no lo cumple nadie.
     *
     * @param  array{role?: string|null, node_id?: string|null, user_ids?: list<int>|null} $audience
     * @return list<int>|null
     */
    public function resolve(array $audience): ?array
    {
        $role = isset($audience['role']) && $audience['role'] !== '' ? (string) $audience['role'] : null;
        $nodeId = isset($audience['node_id']) && $audience['node_id'] !== '' ? (string) $audience['node_id'] : null;
        $userIds = array_values(array_unique(array_map('intval', $audience['user_ids'] ?? [])));

        if ($role === null && $nodeId === null && $userIds === []) {
            return null;
        }

        $ids = [];
        if ($role !== null || $nodeId !== null) {
            $query = DB::table('users');
            if ($role !== null) {
                $query->whereIn('id', static function ($roles) use ($role): void {
                    $roles->select('user_id')->from('user_roles')->where('role', $role);
                });
            }
            if ($nodeId !== null) {
                $query->where('node_id', $nodeId);
            }
            foreach ($query->limit(self::MAX_RECIPIENTS + 1)->pluck('id') as $id) {
                $ids[(int) $id] = true;
            }
        }

        if ($userIds !== []) {
            foreach (DB::table('users')->whereIn('id', $userIds)->pluck('id') as $id) {
                $ids[(int) $id] = true;
            }
        }

        return array_keys($ids);
    }
}
