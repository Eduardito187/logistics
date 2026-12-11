<?php

declare(strict_types=1);

namespace App\Console\Commands\Perf;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Telemetry\Domain\Contract\PingRepository;
use Logistics\Telemetry\Domain\ValueObject\PingSource;

/**
 * Escenario (c): read model de ALTO VOLUMEN de telemetría (millones de registros).
 *
 * Qué mide: la consulta de la TRAZA de un vehículo sobre la tabla `telemetry_pings` (append-only,
 * particionada por `recorded_at`, pensada para millones de filas). La query vive en
 * `packages/logistics/telemetry/src/Infrastructure/Persistence/Eloquent/Repository/EloquentPingRepository.php:88`
 * ({@see PingRepository::track()}): un rango por `(vehicle_id, recorded_at)` que se apoya en el índice
 * compuesto homónimo y en el partition pruning de la tabla.
 *
 * Cómo mide: resuelve del contenedor el MISMO contrato que usa la aplicación (`PingRepository`, ligado a
 * `EloquentPingRepository`) y cronometra `--samples` trazas de vehículos perf-bench al azar sobre la
 * ventana `--hours`. También reporta el throughput de la INGESTA (el INSERT masivo append-only de la
 * siembra), que es el otro lado caliente de telemetría.
 *
 * Marca: los pings perf-bench se identifican por su `vehicle_id` con prefijo `PERF-VEH-` (la columna es
 * texto). El `source` se deja en un valor VÁLIDO del enum (`integration`) porque el mapper lo revalida al
 * leer; la limpieza va por el prefijo del vehículo, no por el source.
 */
final class BenchTelemetryCommand extends PerfBenchCommand
{
    /** Prefijo del vehicle_id de los pings sembrados: única llave de la limpieza. */
    private const string VEHICLE_PREFIX = 'PERF-VEH-';

    /** Centro de Santa Cruz de la Sierra, base de la dispersión de coordenadas. */
    private const float BASE_LAT = -17.7833;

    private const float BASE_LNG = -63.1821;

    protected $signature = 'perf:bench-telemetry
        {--rows=100000 : Total number of perf-bench pings the dataset should reach}
        {--vehicles=50 : Distinct perf-bench vehicles to spread the pings across}
        {--hours=24 : Time window (hours back from now) the pings span and the track query covers}
        {--samples=200 : Number of vehicle-track queries to time}
        {--seed : Seed the dataset up to --rows before measuring}
        {--cleanup : Delete only the perf-bench pings and exit}
        {--force : Actually write (seeding/cleanup are a dry run without it)}';

    protected $description = 'Benchmark the high-volume telemetry vehicle-track read model over perf-bench pings';

    public function handle(): int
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

        return $this->measure();
    }

    /**
     * Siembra aditiva e idempotente hasta `--rows` pings perf-bench, repartidos entre `--vehicles`
     * vehículos sobre la ventana `--hours`. Devuelve false si no hay nada que medir (dry-run).
     */
    private function seed(): bool
    {
        $rows = $this->intOption('rows', 100000, 1, 20_000_000);
        $vehicles = $this->intOption('vehicles', 50, 1, 100_000);
        $hours = $this->intOption('hours', 24, 1, 8760);

        $existing = DB::table('telemetry_pings')->where('vehicle_id', 'like', self::VEHICLE_PREFIX.'%')->count();
        $toSeed = max(0, $rows - $existing);

        $this->line(sprintf(
            'Siembra de pings: %d ya sembrados, objetivo %d → faltan %d (en %d vehículos, ventana %dh).',
            $existing,
            $rows,
            $toSeed,
            $vehicles,
            $hours,
        ));

        if (!$this->isForced()) {
            $this->warn('Dry run: no se escribió nada. Re-ejecutá con --force para sembrar.');

            return false;
        }

        if ($toSeed === 0) {
            $this->info('El dataset ya está sembrado; nada que insertar.');

            return true;
        }

        $windowSeconds = $hours * 3600;
        $bar = $this->output->createProgressBar($toSeed);
        $bar->start();

        $elapsed = $this->measureMs(function () use ($existing, $toSeed, $vehicles, $windowSeconds, $bar): void {
            $buffer = [];
            for ($i = 0; $i < $toSeed; $i++) {
                $global = $existing + $i;
                $buffer[] = $this->buildRow($global, $vehicles, $windowSeconds);

                if (count($buffer) >= self::SEED_CHUNK) {
                    DB::table('telemetry_pings')->insertOrIgnore($buffer);
                    $bar->advance(count($buffer));
                    $buffer = [];
                }
            }

            if ($buffer !== []) {
                DB::table('telemetry_pings')->insertOrIgnore($buffer);
                $bar->advance(count($buffer));
            }
        });

        $bar->finish();
        $this->newLine();
        $this->renderThroughput('Ingesta de pings (INSERT masivo append-only)', $toSeed, $elapsed);

        return true;
    }

    /**
     * Ping número $global: vehículo por módulo, instante disperso de forma determinista en la ventana.
     *
     * @return array<string, mixed>
     */
    private function buildRow(int $global, int $vehicles, int $windowSeconds): array
    {
        $vehicleIndex = $global % $vehicles;
        $vehicleId = sprintf('%s%04d', self::VEHICLE_PREFIX, $vehicleIndex);

        // Instante repartido en la ventana (determinista): pings del mismo vehículo quedan escalonados.
        $offset = ($global * 7_919) % max(1, $windowSeconds);
        $recordedAt = Carbon::now()->subSeconds($offset);
        $jitter = (($global * 37) % 200 - 100) / 5000;

        return [
            'id' => Uuid::generate()->value,
            'vehicle_id' => $vehicleId,
            'driver_id' => null,
            'device_id' => 'perf-device-'.$vehicleIndex,
            'route_id' => null,
            'lat' => self::BASE_LAT + $jitter,
            'lng' => self::BASE_LNG + $jitter,
            'speed_kph' => (float) ($global % 80),
            'heading' => $global % 360,
            'accuracy_m' => 5.0,
            'ignition' => true,
            'odometer_m' => $global * 10,
            'recorded_at' => $recordedAt->format('Y-m-d H:i:sP'),
            'received_at' => $recordedAt->format('Y-m-d H:i:sP'),
            'source' => PingSource::Integration->value,
            'trip_id' => null,
            'fix_key' => sprintf('%s-%d', $vehicleId, $global),
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ];
    }

    /**
     * Ejecuta el benchmark de la traza de vehículo sobre el dataset perf-bench ya sembrado.
     */
    private function measure(): int
    {
        $hours = $this->intOption('hours', 24, 1, 8760);
        $samples = $this->intOption('samples', 200, 1, 100_000);

        $vehicleIds = $this->stringList(
            DB::table('telemetry_pings')
                ->where('vehicle_id', 'like', self::VEHICLE_PREFIX.'%')
                ->distinct()
                ->orderBy('vehicle_id')
                ->pluck('vehicle_id')
                ->all(),
        );

        if ($vehicleIds === []) {
            $this->warn('No hay datos perf-bench. Sembrá primero: perf:bench-telemetry --seed --force');

            return self::SUCCESS;
        }

        $total = DB::table('telemetry_pings')->where('vehicle_id', 'like', self::VEHICLE_PREFIX.'%')->count();
        $this->line(sprintf('Midiendo %d trazas (ventana %dh) sobre %d pings en %d vehículos.', $samples, $hours, $total, count($vehicleIds)));

        /** @var PingRepository $repository */
        $repository = app(PingRepository::class);
        $to = Carbon::now()->toImmutable();
        $from = $to->subHours($hours);
        $vehicleCount = count($vehicleIds);

        $latency = [];
        for ($i = 0; $i < $samples; $i++) {
            $vehicleId = $vehicleIds[random_int(0, $vehicleCount - 1)];
            $latency[] = $this->measureMs(static function () use ($repository, $vehicleId, $from, $to): void {
                $repository->track($vehicleId, $from, $to);
            });
        }

        $this->renderLatency(sprintf('Traza de vehículo — track(), ventana de %dh', $hours), $latency);

        return self::SUCCESS;
    }

    /**
     * Borra SOLO los pings perf-bench (por el prefijo del vehicle_id). Dry-run sin `--force`.
     */
    private function cleanup(): int
    {
        $count = DB::table('telemetry_pings')->where('vehicle_id', 'like', self::VEHICLE_PREFIX.'%')->count();

        if (!$this->isForced()) {
            $this->table(['Tabla', 'Filas a borrar'], [['telemetry_pings', (string) $count]]);
            $this->warn('Dry run: no se borró nada. Re-ejecutá con --force para borrar.');

            return self::SUCCESS;
        }

        $deleted = DB::table('telemetry_pings')->where('vehicle_id', 'like', self::VEHICLE_PREFIX.'%')->delete();
        $this->info(sprintf('Limpieza perf-bench: %d pings borrados.', $deleted));

        return self::SUCCESS;
    }
}
