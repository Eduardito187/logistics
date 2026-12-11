<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Filament\Concerns;

use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;
use Logistics\Shared\Presentation\Filament\Concerns\PlanningOffice;
use Logistics\Shared\Presentation\Filament\Concerns\ResolvesUserRoles;

/**
 * Alcance de almacén para las superficies del WMS en Filament.
 *
 * Antes el WMS completo era {@see OfficeOnly}: cualquier
 * oficina (administrador o supervisor) podía ajustar el inventario de cualquier nodo. Esto separa DOS
 * puertas, igual que el patrón de {@see PlanningOffice}:
 *
 *   - `canAccess()`        : quién VE la sección de almacén (lectura/monitoreo). Oficina + almacenero.
 *   - `canAdjustInventory()`: quién ESCRIBE movimientos sensibles (conteo cíclico, put-away, activar/
 *                             desactivar ubicaciones, reasignar códigos). Administrador + almacenero.
 *
 * El rol de almacén («warehouse keeper» / almacenero, valor de rol `almacenero`) es una DECISIÓN DE
 * NEGOCIO pendiente de confirmar por el dueño: todavía no existe como caso del enum `App\Enums\Role` (lo
 * agrega el agente que posee la capa de aplicación/roles). Hasta que exista, el gate se comporta así:
 *   - la sección la ven administrador y supervisor (sin regresión de lectura),
 *   - los ajustes de inventario los hace SOLO el administrador (el supervisor pierde la escritura, que es
 *     justo lo que se busca: que la oficina general no ajuste inventario de cualquier nodo).
 * En cuanto el enum sume el caso `almacenero`, el almacenero gana ambas puertas automáticamente, sin tocar
 * esta capa (se compara por el VALOR string del rol, nunca por el caso del enum: así el contexto queda
 * extraíble a microservicio y no se acopla a `App\Enums\Role`).
 *
 * Sobrescribir `canAccess()` basta para que Filament oculte el recurso del menú y bloquee el acceso directo
 * por URL (403); las acciones de escritura se ocultan/gatean aparte con `canAdjustInventory()`.
 */
trait WarehouseKeeperOnly
{
    use ResolvesUserRoles;

    /** Valor del rol de almacén (pendiente de alta en el enum de roles; decisión de negocio a confirmar). */
    private const string WAREHOUSE_KEEPER_ROLE = 'almacenero';

    public static function canAccess(): bool
    {
        return static::authUserHasAnyRoleValue('admin', 'supervisor', self::WAREHOUSE_KEEPER_ROLE);
    }

    /**
     * ¿La cuenta autenticada puede AJUSTAR inventario (conteos, put-away, estado de ubicaciones, códigos)?
     * Administrador y almacenero; el supervisor entra a la sección pero no cruza esta puerta. Público para
     * que páginas y recursos gateen sus propias acciones con la misma regla.
     */
    public static function canAdjustInventory(): bool
    {
        return static::authUserHasAnyRoleValue('admin', self::WAREHOUSE_KEEPER_ROLE);
    }
}
