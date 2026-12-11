<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Dispatch;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Reconciliador real: borra del proyector de lectura {@see warehouse_product_barcodes} los mapeos de un
 * producto que el catálogo ya no incluye.
 *
 * Obsoleto = fila cuyo `sku` pertenece al producto (SKU canónico o concreto del payload) pero cuyo `barcode`
 * NO está en el juego vigente. Se borra DIRECTO del proyector: el catálogo es la fuente de verdad del
 * escaneo (ADR OLA I) y en este corte del WMS no existe un comando de baja de código; el alta/actualización
 * sigue pasando por el write-model vía RegisterProductBarcode. Es idempotente (reentrega at-least-once del
 * outbox) y tolerante (si la tabla no existe aún, no rompe el reactor).
 *
 * NOTA (W-074): el índice único de `barcode` es GLOBAL (un código resuelve a un único SKU), de modo que hoy
 * NO existen dos filas del mismo código por nodo distinto. El `nodeId` se respeta cuando viene (solo toca
 * filas de ese nodo); con null reconcilia el juego global del producto. Un verdadero mapeo por nodo del
 * mismo código exigiría cambiar ese índice (migración), fuera de este alcance.
 */
final class DbBarcodeMappingReconciler implements BarcodeMappingReconciler
{
    /** Tabla proyector del mapeo código→SKU (packages/logistics/warehouse, create_warehouse_product_barcodes). */
    private const string TABLE = 'warehouse_product_barcodes';

    public function reconcile(array $productSkus, array $currentBarcodes, ?string $nodeId): int
    {
        // Sin SKU del producto no hay nada que acotar; sin ese límite un borrado sería demasiado amplio.
        $productSkus = array_values(array_unique(array_filter($productSkus, static fn (string $s): bool => $s !== '')));
        if ($productSkus === []) {
            return 0;
        }

        try {
            $query = DB::table(self::TABLE)
                ->whereIn('sku', $productSkus);

            // Conserva los códigos vigentes; borra el resto de los que apuntan a este producto.
            if ($currentBarcodes !== []) {
                $query->whereNotIn('barcode', array_values(array_unique($currentBarcodes)));
            }

            // Alcance de nodo: con nodo, solo sus filas; sin nodo, solo los mapeos globales (node_id nulo).
            if ($nodeId !== null) {
                $query->where('node_id', $nodeId);
            } else {
                $query->whereNull('node_id');
            }

            return $query->delete();
        } catch (Throwable) {
            return 0;
        }
    }
}
