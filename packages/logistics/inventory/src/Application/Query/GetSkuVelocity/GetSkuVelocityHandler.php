<?php

declare(strict_types=1);

namespace Logistics\Inventory\Application\Query\GetSkuVelocity;

use DateTimeImmutable;
use Logistics\Inventory\Application\ReadModel\SkuVelocityView;
use Logistics\Inventory\Domain\Contract\StockQueryStore;
use Logistics\Inventory\Domain\Exception\InventoryException;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;

/**
 * Deriva la velocidad por SKU y su clasificación ABC (Pareto) a partir del ledger de movimientos.
 *
 * La agregación de salidas la hace el read store en SQL; la clasificación ABC es PHP puro en esta capa:
 * se ordena desc por salida, se acumula la cuota sobre el total y se corta A ≤ 80% acumulado, B ≤ 95%, C
 * el resto. Solo aparecen los SKUs con salida > 0 (los que no se movieron no entran al análisis).
 *
 * @implements QueryHandler<GetSkuVelocity, list<SkuVelocityView>>
 */
final readonly class GetSkuVelocityHandler implements QueryHandler
{
    /** Corte de clase A: SKUs que acumulan hasta el 80% de la salida total (Pareto). */
    private const CLASS_A_CUTOFF = 80.0;

    /** Corte de clase B: hasta el 95% acumulado; el resto es clase C. */
    private const CLASS_B_CUTOFF = 95.0;

    /** Ventana por defecto cuando no se pasa rango: últimos 30 días. */
    private const DEFAULT_WINDOW_DAYS = 30;

    public function __construct(
        private StockQueryStore $store,
    ) {}

    /**
     * @return list<SkuVelocityView>
     */
    public function handle(Query $query): array
    {
        assert($query instanceof GetSkuVelocity);

        $toRaw = $query->to !== null ? new DateTimeImmutable($query->to) : new DateTimeImmutable('now');
        $fromRaw = $query->from !== null
            ? new DateTimeImmutable($query->from)
            : $toRaw->modify('-'.self::DEFAULT_WINDOW_DAYS.' days');

        if ($fromRaw > $toRaw) {
            throw InventoryException::because('El rango de fechas es inválido: "from" es posterior a "to".');
        }

        // Rango inclusivo por día: un `to` como fecha (medianoche) debe cubrir el día entero, para no dejar
        // fuera las salidas de la fecha final. Se normaliza al inicio y al fin del día de cada extremo.
        $from = $fromRaw->setTime(0, 0, 0);
        $to = $toRaw->setTime(23, 59, 59);

        $rows = $this->store->velocity($query->warehouseId, $from, $to, $query->limit);

        $total = 0;
        foreach ($rows as $row) {
            $total += $row['outflow_qty'];
        }

        // Sin salidas en el rango: no hay nada que clasificar.
        if ($total <= 0) {
            return [];
        }

        // Pareto: las filas ya vienen ordenadas desc por salida. La clase se decide por el acumulado ANTES
        // de sumar este SKU, de modo que el SKU que cruza un corte queda en la clase más fuerte (el más
        // vendido siempre es A) y nunca quedan clases vacías por un único SKU dominante.
        $cumulativeBefore = 0.0;
        $views = [];
        foreach ($rows as $row) {
            $share = ($row['outflow_qty'] / $total) * 100.0;
            $views[] = new SkuVelocityView(
                $row['sku'],
                $row['outflow_qty'],
                $row['movements'],
                $this->classify($cumulativeBefore),
                round($share, 2),
            );
            $cumulativeBefore += $share;
        }

        return $views;
    }

    /**
     * Clasifica un SKU por el porcentaje acumulado de salida ANTES de contarlo (Pareto 80/95): mientras el
     * acumulado previo no haya alcanzado el corte, el SKU pertenece a la clase de ese tramo.
     */
    private function classify(float $cumulativeBeforePct): string
    {
        if ($cumulativeBeforePct < self::CLASS_A_CUTOFF) {
            return 'A';
        }
        if ($cumulativeBeforePct < self::CLASS_B_CUTOFF) {
            return 'B';
        }

        return 'C';
    }
}
