<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Events\OpsHealthAlert;
use DateTimeZone;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Domain\Clock\Clock;
use stdClass;
use Throwable;

/**
 * Salud del outbox transaccional: imprime las métricas clave de `outbox_messages` y devuelve un código
 * de salida distinto de cero ante señales de alarma. Pensado para el scheduler/monitoreo (un fallo de
 * salida dispara la alerta) y para la inspección manual en incidentes.
 *
 * El outbox es el corazón del sistema (cada I/O externo pasa por él) y ya se congeló una vez cuando un
 * mutex del scheduler saltó el pump. Este comando da visibilidad directa sobre ese modo de fallo: el
 * "lag del más antiguo vencido" crece cuando el relay deja de drenar.
 *
 * Métricas (estados reales del enum OutboxStatus, columna `status`):
 *   - pending / failed      : despachables (el relay los toma cuando available_at <= now).
 *   - dispatched            : terminal exitoso (informativo; crece hasta que la retención lo poda).
 *   - dead_lettered         : terminal fallido; requiere intervención humana.
 *   - en proceso (leased)   : despachables con available_at > now → un worker los tomó y corre el lease.
 *   - vencidos (backlog)    : despachables con available_at <= now → listos y SIN tomar (relay atrasado).
 *   - lag                   : antigüedad (segundos) del mensaje vencido más antiguo, por created_at.
 *
 * Señales de alarma (umbrales configurables por flag):
 *   - dead-letter por encima del umbral (default 0: cualquier dead-letter ya pide atención),
 *   - backlog vencido por encima del umbral (el relay no da abasto),
 *   - lag del más antiguo por encima del umbral (síntoma de outbox congelado).
 *
 * El lease NO es una columna aparte: el pull corre `available_at` hacia el futuro (EloquentOutboxStore,
 * DEFAULT_LEASE_SECONDS/OUTBOX_LEASE_SECONDS). Por eso "en proceso" = despachable con available_at > now.
 *
 * Todas las comparaciones de tiempo usan el reloj de la BASE (`now()` de PostgreSQL), no el de PHP: así
 * se evita el desfase de zona horaria de timestamptz (memoria eloquent-timestamptz-offset). Solo PostgreSQL.
 */
final class OutboxHealthCommand extends Command
{
    protected $signature = 'outbox:health
        {--max-dead-letter=0 : Alarma si hay MÁS mensajes en dead-letter que este umbral}
        {--max-backlog=1000 : Alarma si hay MÁS despachables ya vencidos (relay atrasado) que este umbral}
        {--max-lag-seconds=300 : Alarma si el despachable vencido más antiguo supera esta antigüedad (segundos)}
        {--json : Emite las métricas como una línea JSON en vez de una tabla}';

    protected $description = 'Muestra métricas de salud del outbox y sale con código !=0 ante señales de alarma';

    /** Tabla del outbox (packages/logistics/outbox, migración create_outbox_messages_table). */
    private const TABLE = 'outbox_messages';

    /** Estados despachables (el relay los toma): coincide con OutboxStatus::dispatchable(). */
    private const DISPATCHABLE = ['pending', 'failed'];

    public function handle(DatabaseManager $db, RecordDomainEvents $record, Clock $clock): int
    {
        $connection = $db->connection();

        // Conteo por estado en una sola pasada; los estados ausentes quedan en 0.
        /** @var array<string, int|string> $byStatus */
        $byStatus = $connection->table(self::TABLE)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        // Partición de los despachables (pending + failed) por el lease, contra el reloj de la BASE.
        $leased = $connection->table(self::TABLE)
            ->whereIn('status', self::DISPATCHABLE)
            ->whereRaw('available_at > now()')
            ->count();

        $overdue = $connection->table(self::TABLE)
            ->whereIn('status', self::DISPATCHABLE)
            ->whereRaw('available_at <= now()')
            ->count();

        $metrics = [
            'pending' => (int) ($byStatus['pending'] ?? 0),
            'failed' => (int) ($byStatus['failed'] ?? 0),
            'dispatched' => (int) ($byStatus['dispatched'] ?? 0),
            'dead_lettered' => (int) ($byStatus['dead_lettered'] ?? 0),
            'in_process' => $leased,
            'overdue_backlog' => $overdue,
            'oldest_overdue_lag_seconds' => $this->oldestOverdueLagSeconds($connection),
        ];

        $alarms = $this->evaluateAlarms(
            $metrics['dead_lettered'],
            $metrics['overdue_backlog'],
            $metrics['oldest_overdue_lag_seconds'],
        );

        // Aviso proactivo: ante un estado no sano, emite al outbox para que notificaciones avise al
        // supervisor. No altera el código de salida ni la salida (tolerante; de-dup por check+día aguas abajo).
        $this->emitAlert($record, $clock, $alarms);

        return $this->report($metrics, $alarms);
    }

    /**
     * Emite `ops.health_alert` al outbox cuando hay alarmas. Tolerante: un fallo al persistir el evento no
     * rompe el latido de salud (el log y el código de salida se mantienen).
     *
     * @param list<string> $alarms
     */
    private function emitAlert(RecordDomainEvents $record, Clock $clock, array $alarms): void
    {
        if ($alarms === []) {
            return;
        }

        try {
            $detectedAt = $clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:sP');
            $record->record(
                [new OpsHealthAlert('outbox', 'unhealthy', implode('; ', $alarms), $detectedAt)],
                'ops.health',
            );
        } catch (Throwable) {
            // Silencioso a propósito: el aviso es best-effort; la salud sigue reportándose igual.
        }
    }

    /**
     * Antigüedad en segundos (por created_at) del despachable vencido más antiguo; 0 si no hay ninguno.
     * Es el mejor proxy de "outbox congelado": si el relay drena, este valor se mantiene bajo. El cálculo
     * corre entero en PostgreSQL (now() - min(created_at)) para no mezclar relojes/zonas horarias.
     */
    private function oldestOverdueLagSeconds(Connection $connection): int
    {
        /** @var stdClass|null $row */
        $row = $connection->selectOne(
            'SELECT EXTRACT(EPOCH FROM (now() - MIN(created_at)))::bigint AS lag_seconds '
            .'FROM '.self::TABLE.' '
            ."WHERE status IN ('pending', 'failed') AND available_at <= now()",
        );

        if ($row === null) {
            return 0;
        }

        return max(0, (int) ($row->lag_seconds ?? 0));
    }

    /**
     * Lista de alarmas disparadas (texto legible) según los umbrales; vacío = sano por completo.
     *
     * @return list<string>
     */
    private function evaluateAlarms(int $deadLettered, int $overdue, int $lagSeconds): array
    {
        $maxDeadLetter = max(0, (int) $this->option('max-dead-letter'));
        $maxBacklog = max(0, (int) $this->option('max-backlog'));
        $maxLagSeconds = max(0, (int) $this->option('max-lag-seconds'));

        $alarms = [];
        if ($deadLettered > $maxDeadLetter) {
            $alarms[] = sprintf('dead-letter=%d supera el umbral %d (requiere intervención).', $deadLettered, $maxDeadLetter);
        }
        if ($overdue > $maxBacklog) {
            $alarms[] = sprintf('backlog vencido=%d supera el umbral %d (el relay está atrasado).', $overdue, $maxBacklog);
        }
        if ($lagSeconds > $maxLagSeconds) {
            $alarms[] = sprintf('lag del más antiguo=%ds supera el umbral %ds (posible outbox congelado).', $lagSeconds, $maxLagSeconds);
        }

        return $alarms;
    }

    /**
     * Imprime las métricas (tabla o JSON) y las alarmas; devuelve el código de salida.
     *
     * @param array<string, int> $metrics
     * @param list<string>       $alarms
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
            $this->info('Outbox sano: ninguna señal de alarma.');

            return self::SUCCESS;
        }

        foreach ($alarms as $alarm) {
            $this->error($alarm);
        }

        return self::FAILURE;
    }
}
