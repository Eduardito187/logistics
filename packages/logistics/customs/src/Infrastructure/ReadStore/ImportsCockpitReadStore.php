<?php

declare(strict_types=1);

namespace Logistics\Customs\Infrastructure\ReadStore;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Logistics\Customs\Domain\ValueObject\BondedEntryStatus;
use Logistics\Customs\Infrastructure\Persistence\Eloquent\Model\BondedEntryRecord;

/**
 * Lecturas agregadas y paginadas para el cockpit de importaciones (P0-5). Antes el tablero materializaba
 * TODAS las entradas en depósito, paginaba en memoria (Collection::forPage) y recorría la colección en PHP
 * para los KPIs; a escala eso no sostiene. Aquí las cuentas y el landed cost estimado se calculan con
 * agregados SQL (COUNT ... FILTER / SUM ... GROUP BY) en una ida a la base, y el detalle baja a SQL con
 * LIMIT/OFFSET + COUNT (nunca forPage en memoria).
 *
 * El FOB se suma desde las líneas JSONB en la propia base (jsonb_array_elements); los gastos de cabecera son
 * columnas. Solo-lectura; Postgres (los operadores JSONB y COUNT ... FILTER son de PostgreSQL). Devuelve
 * centavos crudos por moneda: el formateo legible queda en Presentation (ImportCostEstimate).
 */
final class ImportsCockpitReadStore
{
    /**
     * KPIs de cabecera por agregación SQL.
     *
     * Cuentas (una sola query, COUNT ... FILTER): total en depósito, vencidas (plazo ya pasado), por vencer
     * (hoy..hoy+7), nacionalizadas. Landed cost estimado en depósito, agregado POR MONEDA (no se suman
     * monedas distintas): Σ (FOB de líneas + flete + seguro + despacho + almacenaje), en centavos.
     *
     * @return array{in_bond: int, overdue: int, due_soon: int, nationalized: int, estimated_by_currency: array<string, int>}
     */
    public static function kpis(string $today): array
    {
        $inBond = BondedEntryStatus::InBond->value;
        $nationalized = BondedEntryStatus::Nationalized->value;

        /** @var object{in_bond: int|string, overdue: int|string, due_soon: int|string, nationalized: int|string}|null $counts */
        $counts = DB::table('customs_bonded_entries')
            ->selectRaw(
                'count(*) filter (where status = ?) as in_bond, '
                .'count(*) filter (where status = ? and deadline < ?::date) as overdue, '
                ."count(*) filter (where status = ? and deadline >= ?::date and deadline <= (?::date + interval '7 days')) as due_soon, "
                .'count(*) filter (where status = ?) as nationalized',
                [$inBond, $inBond, $today, $inBond, $today, $today, $nationalized],
            )
            ->first();

        /** @var list<object{cur: string, cents: int|string}> $byCurrency */
        $byCurrency = DB::table('customs_bonded_entries')
            ->selectRaw(
                "coalesce(nullif(currency, ''), 'BOB') as cur, "
                .'sum('
                .'coalesce(freight_cents, 0) + coalesce(insurance_cents, 0) + coalesce(clearance_cents, 0) + coalesce(storage_cents, 0)'
                ." + coalesce((select sum((l->>'quantity')::bigint * (l->>'unit_cost_cents')::bigint) from jsonb_array_elements(lines::jsonb) as l), 0)"
                .') as cents',
            )
            ->where('status', $inBond)
            ->groupByRaw("coalesce(nullif(currency, ''), 'BOB')")
            ->get()
            ->all();

        $estimated = [];
        foreach ($byCurrency as $row) {
            $estimated[(string) $row->cur] = (int) $row->cents;
        }

        return [
            'in_bond' => (int) ($counts->in_bond ?? 0),
            'overdue' => (int) ($counts->overdue ?? 0),
            'due_soon' => (int) ($counts->due_soon ?? 0),
            'nationalized' => (int) ($counts->nationalized ?? 0),
            'estimated_by_currency' => $estimated,
        ];
    }

    /**
     * Una página del detalle de entradas EN DEPÓSITO, con LIMIT/OFFSET + COUNT en SQL (sin materializarla
     * entera en memoria).
     *
     * La búsqueda por nombre de depósito/proveedor se resuelve en Presentation contra los mapas cacheados y se
     * pasa aquí como listas de ids candidatos; la referencia se busca con ILIKE en la propia columna. El orden
     * admite `reference` o `deadline` (equivalente a los días al plazo, monótono con la fecha).
     *
     * @param  list<string>                                             $nodeIds     ids de depósito cuyo nombre coincide con la búsqueda
     * @param  list<string>                                             $supplierIds ids de proveedor cuyo nombre coincide con la búsqueda
     * @return array{items: list<BondedEntryRecord>, total: int}
     */
    public static function inBondPage(
        ?string $search,
        array $nodeIds,
        array $supplierIds,
        string $sortColumn,
        string $sortDirection,
        int $page,
        int $perPage,
    ): array {
        $page = max(1, $page);
        $perPage = max(1, min(200, $perPage));

        $query = BondedEntryRecord::query()->where('status', BondedEntryStatus::InBond->value);

        $term = trim((string) $search);
        if ($term !== '') {
            $like = '%'.$term.'%';
            $query->where(static function (Builder $builder) use ($like, $nodeIds, $supplierIds): void {
                $builder->where('reference', 'ilike', $like);
                if ($nodeIds !== []) {
                    $builder->orWhereIn('bonded_node_id', $nodeIds);
                }
                if ($supplierIds !== []) {
                    $builder->orWhereIn('supplier_id', $supplierIds);
                }
            });
        }

        $column = $sortColumn === 'reference' ? 'reference' : 'deadline';
        $direction = $sortDirection === 'desc' ? 'desc' : 'asc';

        $total = (clone $query)->count();

        /** @var list<BondedEntryRecord> $items */
        $items = $query
            ->orderBy($column, $direction)
            ->forPage($page, $perPage)
            ->get()
            ->all();

        return ['items' => $items, 'total' => $total];
    }
}
