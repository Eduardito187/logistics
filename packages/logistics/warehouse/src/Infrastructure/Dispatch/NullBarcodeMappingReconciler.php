<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Dispatch;

use Logistics\Warehouse\Infrastructure\Providers\WarehouseServiceProvider;

/**
 * Reconciliador NO-OP: no retira nada. Es el valor por defecto del {@see SyncCatalogBarcodesDispatcher}
 * cuando se instancia a mano (p. ej. en pruebas unitarias puras sin base de datos): el dispatcher sigue
 * dando de alta códigos pero no intenta borrar. En producción el contenedor inyecta el reconciliador real
 * (ver {@see WarehouseServiceProvider}).
 */
final class NullBarcodeMappingReconciler implements BarcodeMappingReconciler
{
    public function reconcile(array $productSkus, array $currentBarcodes, ?string $nodeId): int
    {
        return 0;
    }
}
