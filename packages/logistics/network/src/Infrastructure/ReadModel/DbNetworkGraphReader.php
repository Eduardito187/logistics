<?php

declare(strict_types=1);

namespace Logistics\Network\Infrastructure\ReadModel;

use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Support\Collection;
use Logistics\Network\Application\Contract\NetworkGraphReader;
use Logistics\Network\Application\ReadModel\NetworkGraphView;
use stdClass;
use Throwable;

/**
 * Lector del grafo de la red sobre `network_nodes` + `network_legs`, enriquecido (solo lectura) con el
 * volumen/estado de `shipment_legs` para derivar el grosor de cada arista y un semáforo SLA por color.
 *
 * Patrón de enriquecimiento de solo lectura (como DbCarrierHandoffHubReader): query builder, sin hidratar
 * agregados ni dependencia composer de otros contextos. TOLERANTE: cualquier fallo o tabla ausente degrada
 * a métricas vacías (volume 0 / sla «unknown»), nunca a una excepción.
 *
 * Identidad del grafo: cada nodo se referencia por su CÓDIGO legible (no por su UUID). Las aristas cuyos
 * extremos no tengan un nodo conocido se descartan (tramo huérfano).
 */
final readonly class DbNetworkGraphReader implements NetworkGraphReader
{
    /** Un tramo en tránsito que salió hace más de esto sin registrar arribo cuenta como «atascado» (SLA). */
    private const int STUCK_AFTER_HOURS = 48;

    /** Umbrales del semáforo SLA sobre la proporción de tramos NO atascados. */
    private const float SLA_GOOD_RATIO = 0.9;

    private const float SLA_WARN_RATIO = 0.7;

    public function __construct(
        private ConnectionResolverInterface $connections,
    ) {}

    public function graph(): NetworkGraphView
    {
        $generatedAt = (new DateTimeImmutable())->format(DateTimeInterface::ATOM);

        $nodeRows = $this->nodeRows();
        if ($nodeRows->isEmpty()) {
            return new NetworkGraphView([], [], $generatedAt);
        }

        // Mapa UUID → código: las aristas (que vienen con UUID de nodo) se reexpresan por código legible.
        $codeById = [];
        foreach ($nodeRows as $row) {
            if (!$row instanceof stdClass) {
                continue;
            }
            $codeById[(string) $row->id] = (string) $row->code;
        }

        // Volumen y «atascos» por par de nodos (dirección from→to), desde los tramos de envío reales.
        $edgeStats = $this->edgeStats();

        // Acumulador de volumen/atascos por nodo (entrante + saliente) para dimensionar y colorear el nodo.
        $nodeVolume = [];
        $nodeStuck = [];

        $edges = [];
        foreach ($this->legRows() as $leg) {
            if (!$leg instanceof stdClass) {
                continue;
            }
            $fromCode = $codeById[(string) $leg->from_node_id] ?? null;
            $toCode = $codeById[(string) $leg->to_node_id] ?? null;
            if ($fromCode === null || $toCode === null) {
                continue; // tramo huérfano: un extremo no es un nodo conocido.
            }

            $statKey = (string) $leg->from_node_id.'|'.(string) $leg->to_node_id;
            $stat = $edgeStats[$statKey] ?? ['total' => 0, 'stuck' => 0];

            $edges[] = [
                'from' => $fromCode,
                'to' => $toCode,
                'corridor' => (string) $leg->corridor_type,
                'volume' => $stat['total'],
                'sla' => self::slaOf($stat['total'], $stat['stuck']),
            ];

            foreach ([$fromCode, $toCode] as $code) {
                $nodeVolume[$code] = ($nodeVolume[$code] ?? 0) + $stat['total'];
                $nodeStuck[$code] = ($nodeStuck[$code] ?? 0) + $stat['stuck'];
            }
        }

        $nodes = [];
        foreach ($nodeRows as $row) {
            if (!$row instanceof stdClass) {
                continue;
            }
            $code = (string) $row->code;
            $volume = $nodeVolume[$code] ?? 0;
            $nodes[] = [
                'key' => $code,
                'label' => $code,
                'name' => (string) $row->name,
                'type' => (string) $row->type,
                'status' => (string) $row->status,
                'volume' => $volume,
                'sla' => self::slaOf($volume, $nodeStuck[$code] ?? 0),
                'lat' => self::floatOrNull($row->lat ?? null),
                'lng' => self::floatOrNull($row->lng ?? null),
            ];
        }

        return new NetworkGraphView($nodes, $edges, $generatedAt);
    }

    /**
     * @return Collection<int, stdClass>
     */
    private function nodeRows(): Collection
    {
        try {
            /** @var Collection<int, stdClass> $rows */
            $rows = $this->connections->connection()->table('network_nodes')
                ->orderBy('code')
                ->get(['id', 'code', 'name', 'type', 'status', 'lat', 'lng']);

            return $rows;
        } catch (Throwable) {
            /** @var Collection<int, stdClass> $empty */
            $empty = new Collection();

            return $empty;
        }
    }

    /**
     * @return Collection<int, stdClass>
     */
    private function legRows(): Collection
    {
        try {
            /** @var Collection<int, stdClass> $rows */
            $rows = $this->connections->connection()->table('network_legs')
                ->get(['from_node_id', 'to_node_id', 'corridor_type']);

            return $rows;
        } catch (Throwable) {
            /** @var Collection<int, stdClass> $empty */
            $empty = new Collection();

            return $empty;
        }
    }

    /**
     * Volumen (total de tramos de envío) y atascos por par de nodos. Vacío si la tabla no existe todavía.
     *
     * @return array<string, array{total: int, stuck: int}>
     */
    private function edgeStats(): array
    {
        $cutoff = (new DateTimeImmutable())
            ->modify('-'.self::STUCK_AFTER_HOURS.' hours')
            ->format('Y-m-d H:i:s');

        try {
            $rows = $this->connections->connection()->table('shipment_legs')
                ->whereNotNull('from_node_id')
                ->whereNotNull('to_node_id')
                ->groupBy('from_node_id', 'to_node_id')
                ->selectRaw('from_node_id, to_node_id, COUNT(*) AS total, '
                    ."SUM(CASE WHEN status = 'in_transit' AND arrived_at IS NULL AND departed_at < ? THEN 1 ELSE 0 END) AS stuck", [$cutoff])
                ->get();
        } catch (Throwable) {
            return [];
        }

        $stats = [];
        foreach ($rows as $row) {
            if (!$row instanceof stdClass) {
                continue;
            }
            $stats[(string) $row->from_node_id.'|'.(string) $row->to_node_id] = [
                'total' => (int) $row->total,
                'stuck' => (int) $row->stuck,
            ];
        }

        return $stats;
    }

    /**
     * Semáforo SLA por la proporción de tramos NO atascados. Sin tramos (volumen 0) el dato es desconocido.
     */
    private static function slaOf(int $total, int $stuck): string
    {
        if ($total <= 0) {
            return 'unknown';
        }

        $onTime = ($total - $stuck) / $total;

        return match (true) {
            $onTime >= self::SLA_GOOD_RATIO => 'good',
            $onTime >= self::SLA_WARN_RATIO => 'warn',
            default => 'bad',
        };
    }

    private static function floatOrNull(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }
}
