<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\SuggestBinForPutAway;

use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Warehouse\Application\ReadModel\BinSuggestionView;
use Logistics\Warehouse\Domain\Contract\SkuProfileProvider;
use Logistics\Warehouse\Domain\Contract\WarehouseQueryStore;
use Logistics\Warehouse\Domain\Service\SlottingPolicy;
use Logistics\Warehouse\Domain\ValueObject\BinCandidate;
use Logistics\Warehouse\Domain\ValueObject\RankedBin;

/**
 * Sugiere el mejor bin para un put-away (OLA VI, F11.3). Arma los candidatos del nodo desde el read store
 * (layout + ocupación + ubicaciones activas + dónde ya está el SKU), calcula la distancia a la salida
 * (euclídea en el plano x,y desde el punto de salida del layout; null si no hay layout/coords), resuelve el
 * perfil del SKU por el puerto cross-context y corre la SlottingPolicy. Devuelve los top N rankeados.
 *
 * @implements QueryHandler<SuggestBinForPutAway, list<BinSuggestionView>>
 */
final readonly class SuggestBinForPutAwayHandler implements QueryHandler
{
    /** Tope duro de candidatos a traer del nodo (bins activos). */
    private const int CANDIDATE_LIMIT = 2000;

    public function __construct(
        private WarehouseQueryStore $store,
        private SkuProfileProvider $profiles,
        private SlottingPolicy $policy,
    ) {}

    /**
     * @return list<BinSuggestionView>
     */
    public function handle(Query $query): array
    {
        assert($query instanceof SuggestBinForPutAway);

        $layout = $this->store->warehouseLayout($query->nodeId);
        $envelope = $layout['layout'];

        // Ubicaciones ACTIVAS del nodo: solo esas son destinos válidos de put-away.
        $activeIds = [];
        foreach ($this->store->locationsByNode($query->nodeId, true, self::CANDIDATE_LIMIT) as $row) {
            $activeIds[$row['id']] = true;
        }

        // Dónde ya está el SKU (incluye stock 0): base de la consolidación (regla c).
        $stocksSku = [];
        foreach ($this->store->locationsForSku($query->sku, $query->nodeId, false, self::CANDIDATE_LIMIT) as $row) {
            $stocksSku[$row['location_id']] = true;
        }

        $profile = $this->profiles->profileFor($query->sku, $query->nodeId);

        $candidates = [];
        foreach ($layout['bins'] as $bin) {
            if (!isset($activeIds[$bin['location_id']])) {
                continue;
            }

            $empty = $bin['occupied_qty'] === 0;
            $candidates[] = new BinCandidate(
                $bin['location_id'],
                $bin['code'],
                $bin['path_label'],
                $this->distanceToExit($envelope, $bin['pos_x'], $bin['pos_y']),
                // Capacidad restante conocida solo cuando el bin está vacío (no sabemos el volumen de lo ya
                // almacenado): un bin ocupado degrada a "desconocido" y no se bloquea por capacidad.
                $empty ? $bin['max_weight_kg'] : null,
                $empty ? $bin['max_volume_m3'] : null,
                isset($stocksSku[$bin['location_id']]),
            );
        }

        $ranked = $this->policy->rank($profile, $query->quantity, $candidates);

        $limit = max(1, $query->limit);
        $top = array_slice($ranked, 0, $limit);

        return array_map(static fn (RankedBin $bin): BinSuggestionView => BinSuggestionView::fromRanked($bin), $top);
    }

    /**
     * Distancia euclídea en el plano (x,y) del bin al punto de salida del nodo; null si no hay punto de
     * salida en el layout o el bin no tiene coordenadas.
     *
     * @param array{node_id: string, width: float, depth: float, height: float, exit_x: ?float, exit_y: ?float}|null $envelope
     */
    private function distanceToExit(?array $envelope, ?float $posX, ?float $posY): ?float
    {
        if ($envelope === null || $envelope['exit_x'] === null || $envelope['exit_y'] === null) {
            return null;
        }
        if ($posX === null || $posY === null) {
            return null;
        }

        $dx = $posX - $envelope['exit_x'];
        $dy = $posY - $envelope['exit_y'];

        return sqrt($dx * $dx + $dy * $dy);
    }
}
