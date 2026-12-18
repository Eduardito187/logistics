<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Events\OpsHealthAlert;
use DateTimeZone;
use Illuminate\Console\Command;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Domain\Clock\Clock;
use Logistics\Warehouse\Presentation\Support\WarehouseHealthReport;
use Throwable;

/**
 * Salud del almacén (WMS): imprime las métricas clave de ocupación e inventario y devuelve un código de
 * salida distinto de cero ante señales de alarma. Pensado para el scheduler/monitoreo (un fallo de salida
 * dispara la alerta) y para la inspección manual en incidentes. Mismo patrón que `outbox:health`.
 *
 * Métricas (derivadas de los read models reales del WMS, ver {@see WarehouseHealthReport}):
 *   - occupancy_pct            : bins ocupados sobre bins activos (saturación del nodo).
 *   - over_capacity_bins       : bins cuyo volumen usado supera su capacidad (cm→m del catálogo).
 *   - dangling_reservations    : reservas que ya no se pueden satisfacer (reservado > vigente).
 *   - count_discrepancies      : conteos cíclicos con diferencia absoluta > umbral (últimos 30 días).
 *   - y el resto (bins sin geometría, SKUs sin código, reservas vivas, antigüedad media) como contexto.
 *
 * Señales de alarma (umbrales configurables por flag): ocupación, bins sobre capacidad, reservas colgadas y
 * discrepancias de conteo por encima de su umbral. Con `--node` acota a un nodo; sin él, agrega todos.
 */
final class WarehouseHealthCommand extends Command
{
    protected $signature = 'warehouse:health
        {--node= : Limita las métricas a un nodo (UUID de network_nodes); por defecto, todos}
        {--max-occupancy=95 : Alarma si la ocupación (%) supera este umbral}
        {--max-over-capacity=0 : Alarma si hay MÁS bins sobre capacidad que este umbral}
        {--max-dangling=0 : Alarma si hay MÁS reservas colgadas que este umbral}
        {--discrepancy-delta=5 : Diferencia absoluta de conteo a partir de la cual (exclusiva) cuenta como discrepancia}
        {--max-discrepancies=0 : Alarma si hay MÁS discrepancias de conteo que este umbral}
        {--json : Emite las métricas como una línea JSON en vez de una tabla}';

    protected $description = 'Muestra métricas de salud del almacén y sale con código !=0 ante señales de alarma';

    public function handle(RecordDomainEvents $record, Clock $clock): int
    {
        $node = $this->option('node');
        $nodeId = is_string($node) && trim($node) !== '' ? trim($node) : null;
        $discrepancyDelta = max(0, (int) $this->option('discrepancy-delta'));

        $metrics = (new WarehouseHealthReport)->metrics($nodeId, $discrepancyDelta);

        $alarms = $this->evaluateAlarms($metrics);

        // Aviso proactivo: ante un estado no sano, emite al outbox para que notificaciones avise al
        // supervisor. No altera el código de salida ni la salida (tolerante; de-dup por check+día aguas abajo).
        $this->emitAlert($record, $clock, $nodeId, $alarms);

        return $this->report($metrics, $alarms);
    }

    /**
     * Emite `ops.health_alert` al outbox cuando hay alarmas. El check incluye el nodo acotado (si lo hay)
     * para de-duplicar por nodo. Tolerante: un fallo al persistir el evento no rompe el latido de salud.
     *
     * @param list<string> $alarms
     */
    private function emitAlert(RecordDomainEvents $record, Clock $clock, ?string $nodeId, array $alarms): void
    {
        if ($alarms === []) {
            return;
        }

        try {
            $check = $nodeId !== null ? 'warehouse:'.$nodeId : 'warehouse';
            $detectedAt = $clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:sP');
            $record->record(
                [new OpsHealthAlert($check, 'unhealthy', implode('; ', $alarms), $detectedAt)],
                'ops.health',
            );
        } catch (Throwable) {
            // Silencioso a propósito: el aviso es best-effort; la salud sigue reportándose igual.
        }
    }

    /**
     * Lista de alarmas disparadas (texto legible) según los umbrales; vacío = sano por completo.
     *
     * @param  array<string, float|int> $metrics
     * @return list<string>
     */
    private function evaluateAlarms(array $metrics): array
    {
        $maxOccupancy = max(0.0, (float) $this->option('max-occupancy'));
        $maxOverCapacity = max(0, (int) $this->option('max-over-capacity'));
        $maxDangling = max(0, (int) $this->option('max-dangling'));
        $maxDiscrepancies = max(0, (int) $this->option('max-discrepancies'));

        $alarms = [];
        if ((float) $metrics['occupancy_pct'] > $maxOccupancy) {
            $alarms[] = sprintf('occupancy=%s%% supera el umbral %s%% (nodo saturado).', $metrics['occupancy_pct'], $maxOccupancy);
        }
        if ((int) $metrics['over_capacity_bins'] > $maxOverCapacity) {
            $alarms[] = sprintf('over-capacity=%d supera el umbral %d (bins sobre su capacidad de volumen).', $metrics['over_capacity_bins'], $maxOverCapacity);
        }
        if ((int) $metrics['dangling_reservations'] > $maxDangling) {
            $alarms[] = sprintf('dangling-reservations=%d supera el umbral %d (reservas por liberar).', $metrics['dangling_reservations'], $maxDangling);
        }
        if ((int) $metrics['count_discrepancies'] > $maxDiscrepancies) {
            $alarms[] = sprintf('count-discrepancies=%d supera el umbral %d (conteos cíclicos con diferencia grande).', $metrics['count_discrepancies'], $maxDiscrepancies);
        }

        return $alarms;
    }

    /**
     * Imprime las métricas (tabla o JSON) y las alarmas; devuelve el código de salida.
     *
     * @param array<string, float|int> $metrics
     * @param list<string>             $alarms
     */
    private function report(array $metrics, array $alarms): int
    {
        if ((bool) $this->option('json')) {
            $this->line((string) json_encode(['metrics' => $metrics, 'alarms' => $alarms], JSON_THROW_ON_ERROR));

            return $alarms === [] ? self::SUCCESS : self::FAILURE;
        }

        $rows = [];
        foreach ($metrics as $metric => $value) {
            $rows[] = [$metric, (string) $value];
        }
        $this->table(['Metric', 'Value'], $rows);

        if ($alarms === []) {
            $this->info('Almacén sano: ninguna señal de alarma.');

            return self::SUCCESS;
        }

        foreach ($alarms as $alarm) {
            $this->error($alarm);
        }

        return self::FAILURE;
    }
}
