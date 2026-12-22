<?php

declare(strict_types=1);

namespace Logistics\FleetOps\Infrastructure\Persistence\Eloquent\ReadStore;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Logistics\FleetOps\Domain\Contract\FuelAnomalyReadStore;

/**
 * Lado de LECTURA de las cargas para el detector de anomalías (C4). Consulta en SQL apoyada en los índices
 * de `fleetops_refuels` (vehicle_id, refueled_at), uniendo el perfil del vehículo para traer la capacidad del
 * tanque. Devuelve primitivos agrupados por vehículo; el escáner de dominio corre sobre ellos sin más I/O.
 */
final class EloquentFuelAnomalyReadStore implements FuelAnomalyReadStore
{
    public function allSeries(?DateTimeImmutable $since = null): array
    {
        return array_values($this->load(null, $since));
    }

    public function seriesForVehicle(string $vehicleId, ?DateTimeImmutable $since = null): ?array
    {
        $grouped = $this->load($vehicleId, $since);

        return $grouped[$vehicleId] ?? null;
    }

    /**
     * Carga las filas (opcionalmente filtradas por vehículo y/o ventana), ordenadas por vehículo y fecha, y
     * las agrupa por vehículo. La capacidad del tanque sale del perfil (left join: null si no hay perfil).
     *
     * @return array<string, array{vehicle_id: string, tank_liters: float|null, refuels: list<array{refuel_id: string, odometer_km: int|null, liters: float, full_tank: bool, refueled_at: string}>}>
     */
    private function load(?string $vehicleId, ?DateTimeImmutable $since): array
    {
        // `fleetops_refuels.vehicle_id` es columna `uuid` y `fleetops_vehicle_profiles.vehicle_id` es `varchar`
        // (PK de texto): un JOIN directo entre ambas lanza en Postgres "operator does not exist: character
        // varying = uuid". Se comparan como TEXTO (cast del lado uuid), que es seguro con los datos vivos y no
        // exige tocar migraciones ya existentes. Por lo mismo, el filtro por vehículo también castea a texto.
        $query = DB::table('fleetops_refuels as r')
            ->leftJoin('fleetops_vehicle_profiles as p', 'p.vehicle_id', '=', DB::raw('r.vehicle_id::text'));

        if ($vehicleId !== null) {
            $query->whereRaw('r.vehicle_id::text = ?', [$vehicleId]);
        }
        if ($since !== null) {
            $query->where('r.refueled_at', '>=', $since->format(DateTimeImmutable::ATOM));
        }

        $rows = $query
            ->orderBy('r.vehicle_id')
            ->orderBy('r.refueled_at')
            ->orderBy('r.id')
            ->get([
                'r.id',
                'r.vehicle_id',
                'r.liters',
                'r.full_tank',
                'r.odometer_km',
                'r.refueled_at',
                'p.tank_liters',
            ]);

        $grouped = [];
        foreach ($rows as $row) {
            $vid = (string) $row->vehicle_id;
            if (!isset($grouped[$vid])) {
                $grouped[$vid] = [
                    'vehicle_id' => $vid,
                    'tank_liters' => $row->tank_liters !== null ? (float) $row->tank_liters : null,
                    'refuels' => [],
                ];
            }

            $grouped[$vid]['refuels'][] = [
                'refuel_id' => (string) $row->id,
                'odometer_km' => $row->odometer_km !== null ? (int) $row->odometer_km : null,
                'liters' => (float) $row->liters,
                'full_tank' => (bool) $row->full_tank,
                'refueled_at' => $this->atom((string) $row->refueled_at),
            ];
        }

        return $grouped;
    }

    /**
     * Normaliza la fecha cruda del driver a ATOM (con offset) para que el escáner la interprete igual en
     * cualquier zona; si no se puede interpretar, devuelve la cruda (el escáner la descarta sin romper).
     */
    private function atom(string $raw): string
    {
        try {
            return (new DateTimeImmutable($raw))->format(DateTimeImmutable::ATOM);
        } catch (\Exception) {
            return $raw;
        }
    }
}
