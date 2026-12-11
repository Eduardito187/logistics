<?php

declare(strict_types=1);

namespace App\Console\Commands\Perf;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Shipments\Application\Contract\ShipmentListReader;
use Logistics\Shipments\Application\ReadModel\ShipmentListFilter;
use Logistics\Shipments\Domain\ValueObject\AddressConfidenceLevel;
use Logistics\Shipments\Domain\ValueObject\ShipmentStatus;

/**
 * Escenario (a): LECTURA del listado de envíos (lado de consulta de CQRS).
 *
 * Qué mide: la latencia de la consulta de listado PAGINADA POR KEYSET, que es el camino caliente real del
 * read-side de envíos. La query vive en
 * `packages/logistics/shipments/src/Infrastructure/ReadModel/DbShipmentListReader.php:52`
 * ({@see ShipmentListReader::listKeyset()}): avanza por `id > :cursor` apoyándose en el índice de la PK
 * (UUID v7, orden temporal) y carga las líneas de la página en UNA sola consulta (sin N+1).
 *
 * Cómo mide: se resuelve del contenedor el MISMO contrato que usa la API (`ShipmentListReader`, ligado a
 * `DbShipmentListReader`), se acota la consulta al conjunto `perf-bench` con el filtro real `source` (así
 * NUNCA lee filas de producción) y se cronometran `--pages` páginas desde cursores variados (mitad desde
 * el inicio, mitad desde ids aleatorios) para ejercitar también la paginación profunda.
 *
 * Siembra: cabeceras de envío + una línea de producto (nombre + SKU reales, nunca "bulto") por inserción
 * masiva, saltándose los hooks de Eloquent a propósito (no hay resolución de ciudad/alcance ni lecturas
 * cross-context en la siembra: es dato de laboratorio).
 */
final class BenchShipmentsCommand extends PerfBenchCommand
{
    /** Prefijo del external_id de los envíos sembrados (único por fila, idempotente). */
    private const string EXTERNAL_PREFIX = 'PERF-SHP-';

    /**
     * Catálogo de productos de ejemplo: SIEMPRE nombre + SKU (regla de etiquetado), nunca "bulto".
     *
     * @var list<array{sku: string, name: string}>
     */
    private const array PRODUCTS = [
        ['sku' => 'TV-SAMS-QN55', 'name' => 'Televisor Samsung 55" QLED 4K'],
        ['sku' => 'MW-LG-NC42', 'name' => 'Microondas LG NeoChef 42L'],
        ['sku' => 'REF-MABE-RMA300', 'name' => 'Refrigerador Mabe 300L No Frost'],
        ['sku' => 'LAV-WHIRL-WWI19', 'name' => 'Lavarropas Whirlpool 19kg'],
        ['sku' => 'NB-HP-15FD', 'name' => 'Notebook HP 15-fd Core i5'],
    ];

    protected $signature = 'perf:bench-shipments
        {--rows=100000 : Total number of perf-bench shipments the dataset should reach}
        {--page-size=50 : Rows per page for the keyset listing query}
        {--pages=200 : Number of pages to time}
        {--seed : Seed the dataset up to --rows before measuring}
        {--cleanup : Delete only the perf-bench shipments (and their lines) and exit}
        {--force : Actually write (seeding/cleanup are a dry run without it)}';

    protected $description = 'Benchmark the keyset-paginated shipment listing read model over perf-bench data';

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
     * Siembra aditiva e idempotente hasta `--rows` envíos `perf-bench`. Devuelve false si no hay nada que
     * medir después (dry-run), true para continuar a la medición.
     */
    private function seed(): bool
    {
        $rows = $this->intOption('rows', 100000, 1, 5_000_000);
        $existing = DB::table('shipments')->where('source', self::MARKER)->count();
        $toSeed = max(0, $rows - $existing);

        $this->line(sprintf('Siembra de envíos: %d ya sembrados, objetivo %d → faltan %d.', $existing, $rows, $toSeed));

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

        $elapsed = $this->measureMs(function () use ($existing, $rows, $bar): void {
            $shipments = [];
            $lines = [];
            for ($n = $existing + 1; $n <= $rows; $n++) {
                [$shipment, $line] = $this->buildRow($n);
                $shipments[] = $shipment;
                $lines[] = $line;

                if (count($shipments) >= self::SEED_CHUNK) {
                    $this->flush($shipments, $lines);
                    $bar->advance(count($shipments));
                    $shipments = [];
                    $lines = [];
                }
            }

            if ($shipments !== []) {
                $this->flush($shipments, $lines);
                $bar->advance(count($shipments));
            }
        });

        $bar->finish();
        $this->newLine();
        $this->renderThroughput('Siembra de envíos (INSERT masivo)', $toSeed, $elapsed);

        return true;
    }

    /**
     * Construye la fila de cabecera y su línea de producto para el envío número $n.
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function buildRow(int $n): array
    {
        $now = Carbon::now();
        $shipmentId = Uuid::generate()->value;
        $product = self::PRODUCTS[$n % count(self::PRODUCTS)];

        $shipment = [
            'id' => $shipmentId,
            'source' => self::MARKER,
            'external_id' => self::EXTERNAL_PREFIX.$n,
            'customer_name' => sprintf('PERF Bench Cliente %06d', $n),
            'address_text' => sprintf('Av. Benchmark %d, Santa Cruz de la Sierra', $n),
            'address_reference' => null,
            'lat' => -17.7833 + ((($n * 37) % 200) - 100) / 5000,
            'lng' => -63.1821 + ((($n * 53) % 200) - 100) / 5000,
            'address_confidence' => 80,
            'address_confidence_level' => AddressConfidenceLevel::High->value,
            'status' => ShipmentStatus::Received->value,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        $line = [
            'id' => Uuid::generate()->value,
            'shipment_id' => $shipmentId,
            'sku' => $product['sku'],
            'product_name' => $product['name'],
            'quantity' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        return [$shipment, $line];
    }

    /**
     * Inserta una tanda de cabeceras (idempotente por el único `source,external_id`) y sus líneas.
     *
     * @param list<array<string, mixed>> $shipments
     * @param list<array<string, mixed>> $lines
     */
    private function flush(array $shipments, array $lines): void
    {
        DB::table('shipments')->insertOrIgnore($shipments);
        DB::table('shipment_lines')->insertOrIgnore($lines);
    }

    /**
     * Ejecuta el benchmark de lectura sobre el dataset `perf-bench` ya sembrado.
     */
    private function measure(): int
    {
        $pageSize = $this->intOption('page-size', 50, 1, 500);
        $pages = $this->intOption('pages', 200, 1, 100_000);

        $total = DB::table('shipments')->where('source', self::MARKER)->count();
        if ($total === 0) {
            $this->warn('No hay datos perf-bench. Sembrá primero: perf:bench-shipments --seed --force');

            return self::SUCCESS;
        }

        $this->line(sprintf('Midiendo %d páginas de %d sobre %d envíos perf-bench.', $pages, $pageSize, $total));

        /** @var ShipmentListReader $reader */
        $reader = app(ShipmentListReader::class);
        $filter = new ShipmentListFilter(source: self::MARKER);
        $cursors = $this->sampleCursors($pages);

        $samples = [];
        foreach ($cursors as $cursor) {
            $samples[] = $this->measureMs(static function () use ($reader, $pageSize, $cursor, $filter): void {
                $reader->listKeyset($pageSize, $cursor, $filter);
            });
        }

        $this->renderLatency(sprintf('Listado de envíos — keyset, página de %d', $pageSize), $samples);

        return self::SUCCESS;
    }

    /**
     * Arma los cursores de las páginas a medir: la mitad desde el inicio (afterId null) y la mitad desde
     * ids aleatorios reales del dataset, para cubrir tanto la primera página como la paginación profunda.
     *
     * @return list<string|null>
     */
    private function sampleCursors(int $pages): array
    {
        $fromRandom = intdiv($pages, 2);
        $randomIds = $this->stringList(
            DB::table('shipments')
                ->where('source', self::MARKER)
                ->inRandomOrder()
                ->limit($fromRandom)
                ->pluck('id')
                ->all(),
        );

        /** @var list<string|null> $cursors */
        $cursors = array_fill(0, $pages - count($randomIds), null);
        foreach ($randomIds as $id) {
            $cursors[] = $id;
        }

        shuffle($cursors);

        return $cursors;
    }

    /**
     * Borra SOLO los envíos perf-bench y sus líneas. Dry-run sin `--force`.
     */
    private function cleanup(): int
    {
        // Subconsulta de los ids de envíos perf-bench (whereIn de las líneas sin materializar ids).
        $markerIds = static function (Builder $query): Builder {
            return $query->select('id')->from('shipments')->where('source', self::MARKER);
        };

        $shipments = DB::table('shipments')->where('source', self::MARKER)->count();
        $lines = DB::table('shipment_lines')->whereIn('shipment_id', $markerIds)->count();

        if (!$this->isForced()) {
            $this->table(['Tabla', 'Filas a borrar'], [['shipments', (string) $shipments], ['shipment_lines', (string) $lines]]);
            $this->warn('Dry run: no se borró nada. Re-ejecutá con --force para borrar.');

            return self::SUCCESS;
        }

        $deletedLines = DB::table('shipment_lines')->whereIn('shipment_id', $markerIds)->delete();
        $deletedShipments = DB::table('shipments')->where('source', self::MARKER)->delete();

        $this->info(sprintf('Limpieza perf-bench: %d envíos y %d líneas borrados.', $deletedShipments, $deletedLines));

        return self::SUCCESS;
    }
}
