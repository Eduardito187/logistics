<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Enums\Role;
use App\Http\Controllers\Api\V1\App\AuthController;

/**
 * Capacidades (acciones permitidas) que la app Flutter usa para ARMAR EL MENÚ sin hardcodear por rol.
 *
 * Es el contrato "server-driven UI" de la plataforma: en vez de que la app decida por sí sola qué botones
 * mostrar según un rol cableado, el servidor expone la lista de capacidades derivada SIEMPRE del rol del
 * token ({@see AuthController::me()}), nunca de nada que mande el cliente.
 * Así se simplifica, sobre todo, el menú del chofer ("pocas opciones, simples"): el set del chofer es
 * deliberadamente mínimo y la app no necesita conocer la matriz de roles.
 *
 * Una capacidad es un string estable en dot-case ("<área>.<acción>"), pensado para que la app lo use como
 * clave de menú/feature y para documentarlo como enum en OpenAPI. El valor nunca cambia una vez publicado;
 * si una pantalla deja de existir se retira la capacidad, no se renombra.
 *
 * Una FEATURE FLAG (de {@see AppClientConfig::featureFlags()}) puede encender una capacidad OPCIONAL: las
 * capacidades base del rol salen siempre; las opcionales solo si su bandera viene en `true`. Con el set de
 * banderas vacío, cada rol devuelve exactamente sus capacidades base.
 */
final class RoleCapabilities
{
    // --- Chofer (set REDUCIDO: pocas y simples; es el pedido explícito del dueño) -------------------------
    /** Ver la ruta/hoja del día del camión. */
    public const ROUTE_VIEW = 'route.view';

    /** Registrar la prueba de entrega (foto del cliente). */
    public const DELIVERY_POD = 'delivery.pod';

    /** Entregar (handoff) la carga a una transportadora tercera. */
    public const DELIVERY_HANDOFF = 'delivery.handoff';

    /** Marcar una no-entrega con su motivo. */
    public const DELIVERY_FAIL = 'delivery.fail';

    /** Registrar el odómetro del vehículo. */
    public const ODOMETER_RECORD = 'odometer.record';

    /** Saltar una parada de la ruta (se regulariza con unskip). Menú "Ayuda" del chofer. */
    public const DELIVERY_SKIP = 'delivery.skip';

    /** Reportar un inconveniente en una entrega. Menú "Ayuda" del chofer. */
    public const ISSUE_REPORT = 'issue.report';

    /** Reportar un problema/incidente del vehículo. Menú "Ayuda" del chofer. */
    public const VEHICLE_INCIDENT = 'vehicle.incident';

    /**
     * Ver la agenda de órdenes de servicio técnico (OLA 5.1). Capacidad OPCIONAL del chofer: solo aparece
     * cuando la bandera `service_orders` viene encendida (el técnico entra como chofer). Sin la bandera,
     * ningún chofer la ve (cero regresión).
     */
    public const SERVICE_VIEW = 'service.view';

    // --- Preparador (preparación en el nodo) -------------------------------------------------------------
    /** Ver la worklist de pedidos "por preparar". */
    public const WORKLIST_VIEW = 'worklist.view';

    /** Escanear durante el picking. */
    public const PICKING_SCAN = 'picking.scan';

    /** Emitir/imprimir etiquetas de bultos. */
    public const LABELS_PRINT = 'labels.print';

    /** Escanear la carga al camión. */
    public const LOADING_SCAN = 'loading.scan';

    /** Recepcionar mercadería en el nodo. */
    public const NODE_RECEIVE = 'node.receive';

    // --- Tienda (mostrador y traspasos) ------------------------------------------------------------------
    /** Entregar un recojo en mostrador. */
    public const PICKUP_COUNTER = 'pickup.counter';

    /** Recepcionar traspasos entrantes. */
    public const TRANSFER_RECEIVE = 'transfer.receive';

    /** Gestionar devoluciones. */
    public const RETURNS_MANAGE = 'returns.manage';

    // --- Transportista (viajes propios; sin aprobar ni pagar, eso es de oficina) -------------------------
    /** Ver las asignaciones/envíos del transportista. */
    public const ASSIGNMENTS_VIEW = 'assignments.view';

    /** Iniciar un viaje. */
    public const TRIP_START = 'trip.start';

    /** Cerrar un viaje. */
    public const TRIP_CLOSE = 'trip.close';

    /** Consultar tarifas y corredores. */
    public const RATES_VIEW = 'rates.view';

    // --- Supervisor (oficina) ----------------------------------------------------------------------------
    /** Cerrar una entrega con faltantes. */
    public const DELIVERY_CLOSE_SHORT = 'delivery.close_short';

    /** Resolver una no-entrega. */
    public const DELIVERY_FAIL_RESOLVE = 'delivery.fail_resolve';

    /** Reprogramar una entrega. */
    public const DELIVERY_RESCHEDULE = 'delivery.reschedule';

    /** Gestionar liquidaciones. */
    public const SETTLEMENTS_MANAGE = 'settlements.manage';

    // --- Planificador ------------------------------------------------------------------------------------
    /** Ver y armar los planes del día. */
    public const PLAN_VIEW = 'plan.view';

    /** Publicar un plan. */
    public const PLAN_PUBLISH = 'plan.publish';

    /** Usar el asistente de viajes. */
    public const TRIP_ASSISTANT = 'trip.assistant';

    // --- Tripulante (SOLO LECTURA) -----------------------------------------------------------------------
    /** Ver su tripulación del día. */
    public const CREW_VIEW = 'crew.view';

    /** Ver el vehículo de su tripulación. */
    public const VEHICLE_VIEW = 'vehicle.view';

    // --- Admin (gestión global) --------------------------------------------------------------------------
    /** Gestionar el personal. */
    public const STAFF_MANAGE = 'staff.manage';

    /** Gestionar tripulaciones. */
    public const CREWS_MANAGE = 'crews.manage';

    /** Gestionar el calendario de despacho. */
    public const CALENDAR_MANAGE = 'calendar.manage';

    /** Reprogramar en lote. */
    public const RESCHEDULE_BULK = 'reschedule.bulk';

    /**
     * Capacidades que concede un rol, derivadas SERVER-SIDE del rol + banderas de feature.
     *
     * El admin recibe el catálogo completo ("todo"). Para el resto: capacidades base del rol más las
     * opcionales cuya bandera venga en `true`. El orden es estable (el declarado); nunca hay duplicados.
     *
     * @param  array<string, bool> $featureFlags banderas de {@see AppClientConfig::featureFlags()}
     * @return list<string>
     */
    public static function for(Role $role, array $featureFlags = []): array
    {
        if ($role === Role::Admin) {
            return self::all();
        }

        $capabilities = self::baseFor($role);

        foreach (self::optionalFor($role) as $capability => $flag) {
            if (($featureFlags[$flag] ?? false) === true) {
                $capabilities[] = $capability;
            }
        }

        return self::dedupe($capabilities);
    }

    /**
     * Unión de capacidades de VARIOS roles (un usuario puede tener más de un rol). Sin duplicados y con el
     * orden de primera aparición. Un conjunto vacío de roles (cuenta sin rol válido) devuelve lista vacía.
     *
     * @param  list<Role>          $roles
     * @param  array<string, bool> $featureFlags
     * @return list<string>
     */
    public static function forRoles(array $roles, array $featureFlags = []): array
    {
        $capabilities = [];
        foreach ($roles as $role) {
            foreach (self::for($role, $featureFlags) as $capability) {
                $capabilities[] = $capability;
            }
        }

        return self::dedupe($capabilities);
    }

    /**
     * Catálogo completo de capacidades posibles (lo que recibe el admin y lo que documenta OpenAPI).
     *
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            self::ROUTE_VIEW,
            self::DELIVERY_POD,
            self::DELIVERY_HANDOFF,
            self::DELIVERY_FAIL,
            self::ODOMETER_RECORD,
            self::DELIVERY_SKIP,
            self::ISSUE_REPORT,
            self::VEHICLE_INCIDENT,
            self::SERVICE_VIEW,
            self::WORKLIST_VIEW,
            self::PICKING_SCAN,
            self::LABELS_PRINT,
            self::LOADING_SCAN,
            self::NODE_RECEIVE,
            self::PICKUP_COUNTER,
            self::TRANSFER_RECEIVE,
            self::RETURNS_MANAGE,
            self::ASSIGNMENTS_VIEW,
            self::TRIP_START,
            self::TRIP_CLOSE,
            self::RATES_VIEW,
            self::DELIVERY_CLOSE_SHORT,
            self::DELIVERY_FAIL_RESOLVE,
            self::DELIVERY_RESCHEDULE,
            self::SETTLEMENTS_MANAGE,
            self::PLAN_VIEW,
            self::PLAN_PUBLISH,
            self::TRIP_ASSISTANT,
            self::CREW_VIEW,
            self::VEHICLE_VIEW,
            self::STAFF_MANAGE,
            self::CREWS_MANAGE,
            self::CALENDAR_MANAGE,
            self::RESCHEDULE_BULK,
        ];
    }

    /**
     * Capacidades BASE de cada rol (siempre presentes). El admin se resuelve aparte en {@see for()}.
     *
     * @return list<string>
     */
    private static function baseFor(Role $role): array
    {
        return match ($role) {
            // Chofer: entrega en curso (ver ruta, POD, handoff a transportadora, no-entrega con motivo y
            // odómetro) + acciones de "Ayuda" (saltar parada, reportar inconveniente, incidente del vehículo).
            Role::Chofer => [
                self::ROUTE_VIEW,
                self::DELIVERY_POD,
                self::DELIVERY_HANDOFF,
                self::DELIVERY_FAIL,
                self::ODOMETER_RECORD,
                self::DELIVERY_SKIP,
                self::ISSUE_REPORT,
                self::VEHICLE_INCIDENT,
            ],
            // Preparador: worklist, picking, etiquetas, carga/scan y recepción en nodo.
            Role::Preparador => [
                self::WORKLIST_VIEW,
                self::PICKING_SCAN,
                self::LABELS_PRINT,
                self::LOADING_SCAN,
                self::NODE_RECEIVE,
            ],
            // Tienda: recojo en mostrador, recepción de traspasos y devoluciones.
            Role::Tienda => [
                self::PICKUP_COUNTER,
                self::TRANSFER_RECEIVE,
                self::RETURNS_MANAGE,
            ],
            // Transportista: ver asignaciones, iniciar/cerrar viaje y ver tarifas/corredores. Sin approve/pay.
            Role::Transportista => [
                self::ASSIGNMENTS_VIEW,
                self::TRIP_START,
                self::TRIP_CLOSE,
                self::RATES_VIEW,
            ],
            // Supervisor: resolución de oficina (cierre con faltantes, resolver no-entrega, reprogramar,
            // liquidaciones). También ve la ruta para supervisar el terreno.
            Role::Supervisor => [
                self::ROUTE_VIEW,
                self::DELIVERY_CLOSE_SHORT,
                self::DELIVERY_FAIL_RESOLVE,
                self::DELIVERY_RESCHEDULE,
                self::SETTLEMENTS_MANAGE,
            ],
            // Planificador: planes, publicar plan y asistente de viajes.
            Role::Planificador => [
                self::PLAN_VIEW,
                self::PLAN_PUBLISH,
                self::TRIP_ASSISTANT,
            ],
            // Tripulante (ayudante): SOLO LECTURA. Ve su tripulación y su vehículo; no opera nada.
            Role::Tripulante => [
                self::CREW_VIEW,
                self::VEHICLE_VIEW,
            ],
            // Almacenero: opera el almacén en el nodo. Recepción, worklist, picking, carga y etiquetas; las
            // acciones de ajuste de inventario del WMS viven en el admin (gating WarehouseKeeperOnly), no en
            // el menú de la app, así que acá expone solo las capacidades operativas de piso ya existentes.
            Role::Almacenero => [
                self::NODE_RECEIVE,
                self::WORKLIST_VIEW,
                self::PICKING_SCAN,
                self::LABELS_PRINT,
                self::LOADING_SCAN,
            ],
            // Admin se resuelve en for() con el catálogo completo; este caso no se alcanza.
            Role::Admin => self::all(),
        };
    }

    /**
     * Capacidades OPCIONALES de cada rol: capacidad => nombre de la bandera que la enciende. Solo se agregan
     * cuando la bandera viene en `true`; por defecto están apagadas.
     *
     * @return array<string, string>
     */
    private static function optionalFor(Role $role): array
    {
        // La agenda de servicio técnico es OPCIONAL para el chofer: la enciende la bandera `service_orders`
        // (por defecto apagada). Así el técnico —que entra como chofer— ve la agenda sin cambiar el set base
        // del rol ni mostrarla a los demás choferes.
        return match ($role) {
            Role::Chofer => [self::SERVICE_VIEW => 'service_orders'],
            default => [],
        };
    }

    /**
     * Elimina duplicados conservando el orden de primera aparición y reindexa a lista.
     *
     * @param  list<string> $capabilities
     * @return list<string>
     */
    private static function dedupe(array $capabilities): array
    {
        $unique = [];
        foreach ($capabilities as $capability) {
            $unique[$capability] = $capability;
        }

        return array_values($unique);
    }
}
