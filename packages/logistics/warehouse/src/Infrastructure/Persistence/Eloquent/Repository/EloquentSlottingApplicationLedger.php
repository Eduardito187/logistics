<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository;

use Illuminate\Support\Str;
use Logistics\Warehouse\Domain\Contract\SlottingApplicationLedger;
use Logistics\Warehouse\Domain\Contract\SlottingSavingsReader;
use Logistics\Warehouse\Domain\ValueObject\SlottingApplication;
use Logistics\Warehouse\Domain\ValueObject\SlottingSavings;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseSlottingApplicationRecord;
use Throwable;

/**
 * Implementación Eloquent del registro de aplicaciones de auto-slotting (B2): idempotencia por `move_key`
 * (lado de escritura) y agregación del ahorro por nodo (lado de lectura). Una sola clase cubre ambos puertos
 * porque ambos se apoyan en la misma tabla `warehouse_slotting_applications`.
 */
final class EloquentSlottingApplicationLedger implements SlottingApplicationLedger, SlottingSavingsReader
{
    public function claim(SlottingApplication $application): bool
    {
        // Insert idempotente: ON CONFLICT DO NOTHING sobre el índice único de `move_key`. Devuelve filas
        // insertadas (1 = clave nueva, se ejecuta el put-away; 0 = ya estaba aplicada, no se reaplica). Atómico
        // a nivel de base: dos corridas simultáneas de la misma clave no insertan dos veces.
        $inserted = WarehouseSlottingApplicationRecord::query()->insertOrIgnore([
            'id' => (string) Str::uuid7(),
            'move_key' => $application->moveKey,
            'node_id' => $application->nodeId,
            'sku' => $application->sku,
            'origin_location_id' => $application->originLocationId,
            'destination_location_id' => $application->destinationLocationId,
            'quantity' => $application->quantity,
            'distance_before_m' => $application->distanceBeforeM,
            'distance_after_m' => $application->distanceAfterM,
            'gain_m' => $application->gainM,
            'confidence' => $application->confidence,
            'source' => $application->source,
            'ref' => $application->ref,
            'applied_at' => $application->appliedAt->format('Y-m-d H:i:sP'),
        ]);

        return $inserted > 0;
    }

    public function release(string $moveKey): void
    {
        // Best-effort: liberar la reserva de un movimiento cuyo put-away falló, para que pueda reintentarse.
        // Nunca propaga el error de borrado (no debe tumbar el lote que ya siguió con los demás movimientos).
        try {
            WarehouseSlottingApplicationRecord::query()->where('move_key', $moveKey)->delete();
        } catch (Throwable) {
            // Silenciado a propósito: la liberación es un mejor-esfuerzo de limpieza.
        }
    }

    public function forNode(string $nodeId): SlottingSavings
    {
        $node = trim($nodeId);
        if ($node === '') {
            return SlottingSavings::empty();
        }

        $query = WarehouseSlottingApplicationRecord::query()->where('node_id', $node);

        $movesApplied = $query->clone()->count();
        if ($movesApplied === 0) {
            return SlottingSavings::empty();
        }

        $unitsMoved = (int) $query->clone()->sum('quantity');
        $metersSaved = (float) $query->clone()->sum('gain_m');

        return new SlottingSavings($movesApplied, $unitsMoved, round($metersSaved, 2));
    }
}
