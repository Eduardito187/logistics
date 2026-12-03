<?php

declare(strict_types=1);

namespace Logistics\Procurement\Domain\ValueObject;

use Logistics\Shared\Domain\Enum\CaseInsensitiveEnum;

/**
 * Estado del ciclo de vida de un proveedor.
 *
 * Nace Active (habilitado a recibir órdenes de compra). Puede suspenderse y reactivarse. El enum solo
 * enumera los estados válidos; las transiciones las decide el agregado Supplier.
 */
enum SupplierStatus: string
{
    use CaseInsensitiveEnum;

    /** Activo: habilitado a que se le emitan órdenes de compra y a recibir mercadería. */
    case Active = 'active';

    /** Suspendido: bloqueado hasta que se lo reactive. */
    case Suspended = 'suspended';

    /**
     * Texto en inglés para el admin y la consola (regla 5 de CLAUDE.md).
     */
    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Suspended => 'Suspended',
        };
    }
}
