<?php

declare(strict_types=1);

namespace Logistics\Network\Infrastructure\ReadModel;

use Illuminate\Database\ConnectionResolverInterface;
use Logistics\Network\Application\Contract\CarrierHandoffHubReader;
use Logistics\Network\Domain\ValueObject\NodeStatus;
use Logistics\Network\Domain\ValueObject\NodeType;
use stdClass;
use Throwable;

/**
 * Lector de hubs de transferencia sobre las tablas `shipments` y `network_nodes` con el query builder: una
 * consulta puntual por caso, sin hidratar agregados ni dependencia composer de otros contextos (patrón de
 * enriquecimiento de solo lectura). La red tiene pocos nodos, así que cada consulta es barata.
 *
 * Tolerante: nunca compara contra una columna uuid un valor sin forma de UUID (en PostgreSQL eso falla con
 * 22P02); valida la forma antes de consultar. Los hubs se devuelven vacíos ante cualquier fallo.
 */
final readonly class DbCarrierHandoffHubReader implements CarrierHandoffHubReader
{
    /** Forma de un UUID (cualquier versión): guarda contra el 22P02 de Postgres al comparar con columna uuid. */
    private const string UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    public function __construct(
        private ConnectionResolverInterface $connections,
    ) {}

    public function shipmentContext(string $shipmentId): ?array
    {
        $shipmentId = trim($shipmentId);
        if (preg_match(self::UUID_PATTERN, $shipmentId) !== 1) {
            return null;
        }

        try {
            $row = $this->connections->connection()->table('shipments')
                ->where('id', strtolower($shipmentId))
                ->first(['origin_department']);
        } catch (Throwable) {
            return null;
        }

        if (!$row instanceof stdClass) {
            return null;
        }

        return ['origin_department' => self::text($row->origin_department ?? null)];
    }

    public function activeHandoffHubs(): array
    {
        try {
            $rows = $this->connections->connection()->table('network_nodes')
                ->where('status', NodeStatus::Active->value)
                ->whereIn('type', [NodeType::CarrierHub->value, NodeType::Agency->value])
                ->orderBy('code')
                ->get(['id', 'code', 'name', 'department']);
        } catch (Throwable) {
            return [];
        }

        $hubs = [];
        foreach ($rows as $row) {
            if (!$row instanceof stdClass) {
                continue;
            }

            $hubs[] = [
                'node_id' => (string) $row->id,
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'department' => self::text($row->department ?? null),
            ];
        }

        return $hubs;
    }

    private static function text(mixed $value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
