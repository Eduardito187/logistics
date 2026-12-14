<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Http\Support;

use App\Enums\Role;
use App\Models\User;
use App\Support\Staff\StaffCity;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Warehouse\Application\Query\GetLocationNode\GetLocationNode;

/**
 * Alcance por ciudad/nodo del WMS de campo (W-058), reutilizando la MISMA regla que el alcance de pedidos
 * (ver memoria `city-scope-by-role`): el personal opera solo en su ciudad (departamento). El alcance sale
 * SIEMPRE del usuario del token, nunca de un parámetro del cuerpo.
 *
 * No hay un middleware de alcance para nodos (el de pedidos, `order.scope`, se apoya en envíos): acá se
 * reusa el patrón en el borde HTTP comparando el departamento del nodo ({@see StaffCity::ofNode()}) con la
 * ciudad del usuario (`users.city`), con los MISMOS defaults fail-open del alcance de pedidos para no dejar
 * al personal sin operar el día del despliegue.
 *
 * Sin estado: no memoiza nada entre llamadas (seguro bajo Octane).
 */
final class WarehouseNodeScope
{
    /**
     * ¿Este usuario tiene PROHIBIDO operar en este nodo? Devuelve el código de error RFC 7807
     * (`out_of_scope_city`) si está fuera de alcance, o null si puede operar.
     *
     * Fail-open (mismos defaults que el alcance de pedidos): sin nodo, sin usuario de app, oficina
     * (admin/supervisor), usuario sin ciudad o nodo sin departamento conocido ⇒ sin restricción.
     */
    public static function deniesNode(mixed $user, ?string $nodeId): ?string
    {
        $nodeId = $nodeId !== null ? trim($nodeId) : '';
        if ($nodeId === '' || !$user instanceof User) {
            return null;
        }

        // Oficina (admin/supervisor) ve y opera sin restricción, igual que en el alcance de pedidos.
        foreach ($user->roles() as $role) {
            if (in_array($role, [Role::Admin, Role::Supervisor], true)) {
                return null;
            }
        }

        // Lectura tolerante de la ciudad del usuario: sin ciudad ⇒ sin restricción (fail-open).
        $city = self::text($user->getAttributes()['city'] ?? null);
        if ($city === null) {
            return null;
        }

        // Departamento del nodo; si no se resuelve (nodo desconocido o sin departamento) no se restringe:
        // la existencia del nodo/ubicación la valida el comando.
        $nodeDepartment = StaffCity::ofNode($nodeId);
        if ($nodeDepartment === null) {
            return null;
        }

        return $nodeDepartment === $city ? null : 'out_of_scope_city';
    }

    /**
     * ¿Está el usuario fuera de alcance para la UBICACIÓN dada? Resuelve el nodo de la ubicación (consulta al
     * propio contexto por el QueryBus) y aplica {@see deniesNode()}. Los endpoints con clave natural
     * ubicación+SKU (conteo, picking) no reciben nodo explícito, así que se deriva acá.
     */
    public static function deniesLocation(mixed $user, ?string $locationId): ?string
    {
        return self::deniesNode($user, self::nodeForLocation($locationId));
    }

    /** Nodo al que pertenece una ubicación, o null si no se puede resolver (tolerante, nunca lanza). */
    private static function nodeForLocation(?string $locationId): ?string
    {
        $locationId = $locationId !== null ? trim($locationId) : '';
        if ($locationId === '') {
            return null;
        }

        try {
            $nodeId = app(QueryBus::class)->ask(new GetLocationNode($locationId));
        } catch (\Throwable) {
            return null;
        }

        return is_string($nodeId) && $nodeId !== '' ? $nodeId : null;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
