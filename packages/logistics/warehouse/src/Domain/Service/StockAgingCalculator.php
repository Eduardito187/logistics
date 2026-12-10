<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Service;

/**
 * Calculadora de ANTIGÜEDAD del stock vigente de una ubicación (aging del gemelo 3D, frente A2).
 *
 * Criterio (documentado): reconstruye el stock por lotes FIFO a partir del ledger append-only. Cada ENTRADA
 * (delta > 0) es un lote con su fecha; el total de SALIDAS (deltas negativos) consume los lotes más antiguos
 * primero. `oldestStockAt` es la fecha de la entrada más antigua que todavía conserva unidades: la edad del
 * stock más viejo que sigue en la ubicación. Si el saldo vigente es ≤ 0 (sin stock), devuelve null.
 *
 * Como la política FIFO consume siempre el lote más antiguo, para la ubicación más vieja vigente basta con
 * acumular el total de salidas y descontarlo de los lotes en orden de antigüedad; por eso se piden los
 * movimientos ya ordenados por fecha ascendente.
 *
 * Dominio puro: sin Laravel, sin acceso a datos.
 */
final class StockAgingCalculator
{
    /**
     * @param list<array{delta: int, occurred_at: string}> $movements movimientos de la ubicación, ordenados por fecha ascendente
     */
    public static function oldestStockAt(array $movements): ?string
    {
        /** @var list<array{qty: int, at: string}> $lots */
        $lots = [];
        $totalOut = 0;
        foreach ($movements as $movement) {
            if ($movement['delta'] > 0) {
                $lots[] = ['qty' => $movement['delta'], 'at' => $movement['occurred_at']];
            } elseif ($movement['delta'] < 0) {
                $totalOut += -$movement['delta'];
            }
        }

        // Las salidas consumen los lotes más antiguos primero; el primer lote con saldo es el más viejo vigente.
        foreach ($lots as $lot) {
            if ($totalOut >= $lot['qty']) {
                $totalOut -= $lot['qty'];

                continue;
            }

            return $lot['at'];
        }

        return null;
    }
}
