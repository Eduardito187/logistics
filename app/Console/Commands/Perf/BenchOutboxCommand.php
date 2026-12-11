<?php

declare(strict_types=1);

namespace App\Console\Commands\Perf;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Logistics\Outbox\Domain\ValueObject\OutboxStatus;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Escenario (b): THROUGHPUT del dispatcher del outbox (procesos transaccionales en simultáneo).
 *
 * Qué mide: el drenaje del lote del outbox, que es el latido del sistema asíncrono. El pump real
 * (`php artisan logistics:outbox:pump`,
 * `packages/logistics/outbox/src/Presentation/Console/PumpOutboxCommand.php`) toma un lote con
 * `EnqueueOutboxBatch` y encola un job por mensaje. El corazón de ese "tomar" es
 * `EloquentOutboxStore::pullBatch()`
 * (`packages/logistics/outbox/src/Infrastructure/Persistence/Eloquent/EloquentOutboxStore.php:46`):
 * un `SELECT ... FOR UPDATE SKIP LOCKED` acotado + un UPDATE de lease (corre `available_at` al futuro)
 * dentro de UNA transacción, que es lo que permite que varios workers drenen en paralelo sin pisarse.
 *
 * Cómo mide: encola N mensajes perf-bench y los drena en lotes, cronometrando cada lote y reportando la
 * latencia por lote (p50/p95/p99) y el throughput agregado (mensajes/segundo). NO hace el I/O externo del
 * despacho (eso es trabajo de los workers y de destinos externos, fuera del alcance de la afirmación de
 * throughput del pull): reproduce EXACTAMENTE la consulta de `pullBatch` pero ACOTADA a los mensajes
 * perf-bench (`aggregate_type`), de modo que el benchmark nunca toma ni "arrienda" eventos reales.
 */
final class BenchOutboxCommand extends PerfBenchCommand
{
    /** Segundos de lease del pull, igual que el default de EloquentOutboxStore. */
    private const int LEASE_SECONDS = 60;

    protected $signature = 'perf:bench-outbox
        {--rows=100000 : Total number of perf-bench outbox messages the dataset should reach}
        {--batch= : Messages claimed per pull (defaults to config logistics-outbox.pump.batch)}
        {--seed : Seed the dataset up to --rows before measuring}
        {--cleanup : Delete only the perf-bench outbox messages and exit}
        {--force : Actually write (seeding/cleanup are a dry run without it)}';

    protected $description = 'Benchmark the outbox pump drain throughput (SKIP LOCKED + lease) over perf-bench messages';

    public function handle(Repository $config): int
    {
        if ($this->guardEnvironment()) {
            return self::FAILURE;
        }

        if ($this->option('cleanup') === true) {
            return $this->cleanup();
        }

        if ($this->option('seed') === true && !$this->seed()) {
            return self::SUCCESS;
        }

        return $this->measure($config);
    }

    /**
     * Siembra aditiva e idempotente hasta `--rows` mensajes pendientes perf-bench. Devuelve false si no
     * hay nada que medir después (dry-run).
     */
    private function seed(): bool
    {
        $rows = $this->intOption('rows', 100000, 1, 5_000_000);
        $existing = DB::table('outbox_messages')->where('aggregate_type', self::MARKER)->count();
        $toSeed = max(0, $rows - $existing);

        $this->line(sprintf('Siembra de outbox: %d ya sembrados, objetivo %d → faltan %d.', $existing, $rows, $toSeed));

        if (!$this->isForced()) {
            $this->warn('Dry run: no se escribió nada. Re-ejecutá con --force para sembrar.');

            return false;
        }

        if ($toSeed === 0) {
            $this->info('El dataset ya está sembrado; nada que insertar.');

            return true;
        }

        $bar = $this->output->createProgressBar($toSeed);
        $bar->start();

        $elapsed = $this->measureMs(function () use ($toSeed, $bar): void {
            $pending = 0;
            $rowsBuffer = [];
            for ($n = 1; $n <= $toSeed; $n++) {
                $rowsBuffer[] = $this->buildRow();
                $pending++;

                if ($pending >= self::SEED_CHUNK) {
                    DB::table('outbox_messages')->insertOrIgnore($rowsBuffer);
                    $bar->advance($pending);
                    $rowsBuffer = [];
                    $pending = 0;
                }
            }

            if ($rowsBuffer !== []) {
                DB::table('outbox_messages')->insertOrIgnore($rowsBuffer);
                $bar->advance(count($rowsBuffer));
            }
        });

        $bar->finish();
        $this->newLine();
        $this->renderThroughput('Siembra de outbox (INSERT masivo)', $toSeed, $elapsed);

        return true;
    }

    /**
     * Mensaje pendiente y despachable ya (available_at = ahora), con payload plausible.
     *
     * @return array<string, mixed>
     */
    private function buildRow(): array
    {
        $now = Carbon::now();

        return [
            'id' => Uuid::generate()->value,
            'event_id' => Uuid::generate()->value,
            'aggregate_type' => self::MARKER,
            'aggregate_id' => Uuid::generate()->value,
            'event_name' => 'perf-bench.noop',
            'payload' => json_encode(['benchmark' => true, 'order' => 'PERF-'.$now->getTimestamp()], JSON_THROW_ON_ERROR),
            'status' => OutboxStatus::Pending->value,
            'attempts' => 0,
            'available_at' => $now,
            'created_at' => $now,
            'dispatched_at' => null,
            'last_error' => null,
        ];
    }

    /**
     * Drena los mensajes perf-bench por lotes y reporta latencia por lote + throughput agregado.
     */
    private function measure(Repository $config): int
    {
        $option = $this->option('batch');
        $batch = $option === null
            ? (int) $config->get('logistics-outbox.pump.batch', 1000)
            : $this->intOption('batch', 1000, 1, 1_000_000);

        // Reinicia el lease de NUESTRAS filas para que el benchmark sea repetible (el pull anterior corrió
        // available_at al futuro). Solo toca mensajes perf-bench.
        DB::table('outbox_messages')
            ->where('aggregate_type', self::MARKER)
            ->update(['available_at' => Carbon::now(), 'status' => OutboxStatus::Pending->value]);

        $total = DB::table('outbox_messages')->where('aggregate_type', self::MARKER)->count();
        if ($total === 0) {
            $this->warn('No hay datos perf-bench. Sembrá primero: perf:bench-outbox --seed --force');

            return self::SUCCESS;
        }

        $this->line(sprintf('Drenando %d mensajes perf-bench en lotes de %d.', $total, $batch));

        $samples = [];
        $claimed = 0;
        $elapsedTotal = 0.0;
        do {
            $pulled = 0;
            $ms = $this->measureMs(function () use ($batch, &$pulled): void {
                $pulled = $this->pullScopedBatch($batch);
            });
            if ($pulled > 0) {
                $samples[] = $ms;
                $claimed += $pulled;
                $elapsedTotal += $ms;
            }
        } while ($pulled > 0);

        $this->renderLatency(sprintf('Pump del outbox — pull por lote de %d (SKIP LOCKED + lease)', $batch), $samples);
        $this->renderThroughput('Pump del outbox — drenaje agregado', $claimed, $elapsedTotal);

        return self::SUCCESS;
    }

    /**
     * Reproduce `EloquentOutboxStore::pullBatch()` acotado a los mensajes perf-bench: selecciona un lote
     * despachable con `FOR UPDATE SKIP LOCKED` y corre su `available_at` al futuro (lease), por completo en una
     * transacción. Devuelve cuántos mensajes tomó. Nunca toca eventos reales.
     */
    private function pullScopedBatch(int $limit): int
    {
        return DB::transaction(function () use ($limit): int {
            $now = Carbon::now();
            $dispatchable = array_map(
                static fn (OutboxStatus $status): string => $status->value,
                OutboxStatus::dispatchable(),
            );

            $ids = $this->stringList(
                DB::table('outbox_messages')
                    ->where('aggregate_type', self::MARKER)
                    ->whereIn('status', $dispatchable)
                    ->where('available_at', '<=', $now)
                    ->orderBy('available_at')
                    ->limit($limit)
                    ->lock('for update skip locked')
                    ->pluck('id')
                    ->all(),
            );

            if ($ids === []) {
                return 0;
            }

            DB::table('outbox_messages')
                ->whereIn('id', $ids)
                ->update(['available_at' => $now->copy()->addSeconds(self::LEASE_SECONDS)]);

            return count($ids);
        });
    }

    /**
     * Borra SOLO los mensajes perf-bench del outbox. Dry-run sin `--force`.
     */
    private function cleanup(): int
    {
        $count = DB::table('outbox_messages')->where('aggregate_type', self::MARKER)->count();

        if (!$this->isForced()) {
            $this->table(['Tabla', 'Filas a borrar'], [['outbox_messages', (string) $count]]);
            $this->warn('Dry run: no se borró nada. Re-ejecutá con --force para borrar.');

            return self::SUCCESS;
        }

        $deleted = DB::table('outbox_messages')->where('aggregate_type', self::MARKER)->delete();
        $this->info(sprintf('Limpieza perf-bench: %d mensajes borrados.', $deleted));

        return self::SUCCESS;
    }
}
