<?php

declare(strict_types=1);

namespace Logistics\Shipments\Infrastructure\ReadModel;

use Illuminate\Database\ConnectionInterface;
use Logistics\Shipments\Application\Contract\ItineraryNameResolver;
use Throwable;

/**
 * Implementación SQL del resolutor de nombres del itinerario: lee `network_nodes` y `carriers` por el query
 * builder (solo lectura), en lote (whereIn), sin reconstituir agregados ni acoplar los dominios de `network`
 * ni `carriers`. Tolerante: si una lectura falla, devuelve lo que pudo (la exposición degrada a "—" / UUID
 * nunca, porque el consumidor usa el fallback de departamento / "Customer address").
 *
 * Nunca compara contra una columna uuid un valor sin forma de UUID (en PostgreSQL eso falla con 22P02):
 * filtra los ids a la forma de UUID antes de consultar.
 */
final readonly class DbItineraryNameResolver implements ItineraryNameResolver
{
    private const string UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    public function __construct(
        private ConnectionInterface $connection,
    ) {}

    public function nodeNames(array $nodeIds): array
    {
        return $this->names('network_nodes', $nodeIds);
    }

    public function carrierNames(array $carrierIds): array
    {
        return $this->names('carriers', $carrierIds);
    }

    /**
     * Mapa id → name de una tabla con columnas (id, name), solo para ids con forma de UUID. Tolerante.
     *
     * @param  list<string>          $ids
     * @return array<string, string>
     */
    private function names(string $table, array $ids): array
    {
        $valid = [];
        foreach ($ids as $id) {
            $id = trim($id);
            if ($id !== '' && preg_match(self::UUID_PATTERN, $id) === 1) {
                $valid[strtolower($id)] = true;
            }
        }

        if ($valid === []) {
            return [];
        }

        try {
            /** @var array<string, string> $names */
            $names = $this->connection->table($table)
                ->whereIn('id', array_keys($valid))
                ->pluck('name', 'id')
                ->all();

            return $names;
        } catch (Throwable) {
            return [];
        }
    }
}
