<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;
use Logistics\Warehouse\Application\Command\AutoLayoutNodeBins\AutoLayoutNodeBins;
use Logistics\Warehouse\Application\Command\CreateLocation\CreateLocation;
use Logistics\Warehouse\Application\Command\SetLocationGeometry\SetLocationGeometry;
use Logistics\Warehouse\Application\Command\SetLocationKind\SetLocationKind;
use Logistics\Warehouse\Application\Command\SetNodeLayout\SetNodeLayout;
use Logistics\Warehouse\Application\Query\GetLocationsForSku\GetLocationsForSku;
use Logistics\Warehouse\Application\Query\GetWarehouseLayout\GetWarehouseLayout;
use Logistics\Warehouse\Application\Query\GetWarehouseLayoutAt\GetWarehouseLayoutAt;
use Logistics\Warehouse\Application\ReadModel\SkuLocationView;
use Logistics\Warehouse\Application\ReadModel\WarehouseLayoutView;
use Logistics\Warehouse\Presentation\Filament\Support\WarehouseNodeNames;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Gemelo digital 3D del almacén (OLA VI, F11.4): un visor Three.js CLIENTE-SIDE dentro del admin Filament
 * (decisión 6 del roadmap: el visor vive en el admin, por fluidez). Pinta la ENVOLVENTE del nodo y cada
 * bin desde sus COORDENADAS configurables (no CAD pesado), coloreado por ocupación, y RESALTA el bin donde
 * está un producto buscado por SKU.
 *
 * Arquitectura: TODAS las lecturas salen del lado CQRS (QueryBus → GetWarehouseLayout / GetLocationsForSku
 * → ReadModels), nunca de Eloquent ni del dominio directo; el único DB directo es la lista de nodos del WMS
 * para el selector (lectura cross-context tolerante, igual que otras páginas del admin). El render 3D es
 * 100% en el navegador con Three.js SELF-HOST (CERO CDN). Nada de UUID a la vista: el nodo se muestra por
 * NOMBRE (WarehouseNodeNames); el producto, por nombre + SKU donde se muestre. Texto visible en inglés
 * (regla 5); comentarios en español (regla 6). Grupo de navegación: Network.
 */
final class Warehouse3DTwin extends Page
{
    use OfficeOnly;
    use WithFileUploads;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-cube-transparent';

    protected string $view = 'filament.pages.warehouse-3d-twin';

    /** Nodo seleccionado (UUID interno; a la vista siempre va su nombre). Lo fija el selector por Livewire. */
    public ?string $nodeId = null;

    /** Archivo del mapa a importar (.csv o .xlsx) subido por Livewire; se limpia tras importar. */
    public ?TemporaryUploadedFile $mapFile = null;

    public static function getNavigationGroup(): string
    {
        return __('Network');
    }

    public static function getNavigationSort(): int
    {
        // Junto al resto de páginas de warehouse (cycle count = 32); el visor 3D cierra el grupo.
        return 34;
    }

    public static function getNavigationLabel(): string
    {
        return __('Warehouse 3D twin');
    }

    public function getTitle(): string
    {
        return __('Warehouse 3D twin');
    }

    /**
     * Fija el nodo por defecto al montar: el primero de los nodos con layout (o cualquiera del WMS). Se
     * ejecuta una vez; luego el selector lo cambia por Livewire.
     */
    public function mount(): void
    {
        if ($this->nodeId === null || $this->nodeId === '') {
            $options = $this->nodeOptions();
            // Preferir un nodo con layout DIBUJABLE (envolvente o bins con coordenadas) para que el visor
            // no abra vacío; si ninguno lo tiene, cae al primero del selector.
            $this->nodeId = $this->firstDrawableNode($options) ?? array_key_first($options);
        }
    }

    /**
     * Primer nodo del selector (en su orden por nombre) que tiene algo que dibujar en 3D: una envolvente
     * registrada (warehouse_node_layouts con dimensiones > 0) o al menos un bin con coordenadas
     * (warehouse_locations con pos_x). Null si ninguno o si las tablas no existen todavía.
     *
     * @param array<string, string> $options
     */
    private function firstDrawableNode(array $options): ?string
    {
        if ($options === []) {
            return null;
        }

        try {
            /** @var list<string> $withEnvelope */
            $withEnvelope = DB::table('warehouse_node_layouts')
                ->where('width', '>', 0)->where('depth', '>', 0)->where('height', '>', 0)
                ->pluck('node_id')->map(static fn (mixed $id): string => (string) $id)->all();
        } catch (Throwable) {
            $withEnvelope = [];
        }

        try {
            /** @var list<string> $withPlacedBins */
            $withPlacedBins = DB::table('warehouse_locations')
                ->whereNotNull('pos_x')->distinct()
                ->pluck('node_id')->map(static fn (mixed $id): string => (string) $id)->all();
        } catch (Throwable) {
            $withPlacedBins = [];
        }

        $drawable = array_flip([...$withEnvelope, ...$withPlacedBins]);
        foreach (array_keys($options) as $id) {
            if (isset($drawable[$id])) {
                return $id;
            }
        }

        return null;
    }

    /**
     * Opciones id→nombre para el selector de nodo (NUNCA UUID a la vista). Lista los nodos que tienen
     * ubicaciones registradas en el WMS; si no hubiera ninguno, cae a todos los nodos de la red. Ordenado
     * por nombre. Tolerante: mapa vacío si las tablas no existen todavía.
     *
     * @return array<string, string>
     */
    public function nodeOptions(): array
    {
        $names = WarehouseNodeNames::map();

        try {
            /** @var list<string> $withLocations */
            $withLocations = DB::table('warehouse_locations')
                ->select('node_id')
                ->distinct()
                ->pluck('node_id')
                ->map(static fn (mixed $id): string => (string) $id)
                ->all();
        } catch (Throwable) {
            $withLocations = [];
        }

        // Solo nodos que tienen ubicaciones (si los hay); si no, todos los del WMS.
        $options = [];
        if ($withLocations !== []) {
            foreach ($withLocations as $id) {
                $options[$id] = $names[$id] ?? __('Unknown node');
            }
        } else {
            $options = $names;
        }

        // Orden estable por nombre legible (nunca por UUID).
        asort($options);

        return $options;
    }

    /**
     * Layout espacial del nodo (envolvente + bins con coordenadas, capacidad y ocupación) como primitivos,
     * listo para el visor 3D. Lo vuelve a pedir el navegador al cambiar de nodo (`$wire.layout(id)`).
     * Tolerante: layout vacío si la lectura falla.
     *
     * @return array{node_id: string, envelope: array{width: float, depth: float, height: float, exit_x: float|null, exit_y: float|null}|null, bins: list<array<string, mixed>>}
     */
    public function layout(string $nodeId): array
    {
        if (trim($nodeId) === '') {
            return ['node_id' => '', 'envelope' => null, 'bins' => []];
        }

        try {
            /** @var WarehouseLayoutView $view */
            $view = app(QueryBus::class)->ask(new GetWarehouseLayout($nodeId));

            return $view->toArray();
        } catch (Throwable) {
            return ['node_id' => $nodeId, 'envelope' => null, 'bins' => []];
        }
    }

    /**
     * Layout espacial del nodo RECONSTRUIDO a una fecha/hora pasada (time-travel, A2): misma forma que
     * `layout()` (envolvente + bins), pero con la ocupación tal como estaba en `$at` (ISO8601). Solo lectura por
     * el QueryBus (GetWarehouseLayoutAt), igual patrón que `layout()`. Lo llama el navegador al mover el slider
     * de tiempo (`$wire.layoutAt(id, at)`). Tolerante: layout vacío si la lectura falla o el instante es inválido.
     *
     * @return array{node_id: string, envelope: array{width: float, depth: float, height: float, exit_x: float|null, exit_y: float|null}|null, bins: list<array<string, mixed>>}
     */
    public function layoutAt(string $nodeId, string $at): array
    {
        if (trim($nodeId) === '' || trim($at) === '') {
            return ['node_id' => trim($nodeId), 'envelope' => null, 'bins' => []];
        }

        try {
            /** @var WarehouseLayoutView $view */
            $view = app(QueryBus::class)->ask(new GetWarehouseLayoutAt($nodeId, $at));

            return $view->toArray();
        } catch (Throwable) {
            return ['node_id' => $nodeId, 'envelope' => null, 'bins' => []];
        }
    }

    /**
     * Ubicaciones (bins) donde está un SKU CON stock en el nodo dado, para que el visor RESALTE esos bins.
     * Devuelve primitivos mínimos: `location_id` (para cruzar con los bins del layout), `code`, `path_label`
     * y la cantidad. Lo llama el navegador al buscar (`$wire.locateSku(nodeId, sku)`). Tolerante: lista
     * vacía si no hay stock o la lectura falla.
     *
     * @return list<array{location_id: string, code: string, path_label: string, quantity: int}>
     */
    public function locateSku(string $nodeId, string $sku): array
    {
        $sku = trim($sku);
        if ($sku === '' || trim($nodeId) === '') {
            return [];
        }

        try {
            /** @var list<SkuLocationView> $views */
            $views = app(QueryBus::class)->ask(new GetLocationsForSku(
                sku: $sku,
                nodeId: $nodeId,
                withStockOnly: true,
                limit: 200,
                offset: 0,
            ));
        } catch (Throwable) {
            return [];
        }

        return array_map(static fn (SkuLocationView $view): array => [
            'location_id' => $view->locationId,
            'code' => $view->code,
            'path_label' => $view->pathLabel,
            'quantity' => $view->quantity,
        ], $views);
    }

    /**
     * Define (o redefine) la ENVOLVENTE del nodo (ancho/fondo/alto en metros + punto de salida opcional) y
     * devuelve el layout repintado. Lo llama el editor del panel derecho (`$wire.saveEnvelope(data)`). El
     * punto de salida es ambas-o-ninguna: si falta una coordenada, se omiten las dos. Solo oficina (la página ya
     * es OfficeOnly; se reverifica por si se llama por Livewire directo). Tolerante: ante error avisa y
     * devuelve el layout actual sin romper el visor.
     *
     * @param  array<string, mixed>                                                                                                                                              $data
     * @return array{node_id: string, envelope: array{width: float, depth: float, height: float, exit_x: float|null, exit_y: float|null}|null, bins: list<array<string, mixed>>}
     */
    public function saveEnvelope(array $data): array
    {
        $nodeId = (string) ($this->nodeId ?? '');
        if (!self::canAccess() || trim($nodeId) === '') {
            return $this->failed($nodeId);
        }

        $exitX = $this->optionalFloat($data['exit_x'] ?? null);
        $exitY = $this->optionalFloat($data['exit_y'] ?? null);
        // El punto de salida es ambas-o-ninguna: si falta una coordenada, se ignoran las dos.
        if ($exitX === null || $exitY === null) {
            $exitX = null;
            $exitY = null;
        }

        try {
            app(CommandBus::class)->dispatch(new SetNodeLayout(
                nodeId: $nodeId,
                width: $this->float($data['width'] ?? null),
                depth: $this->float($data['depth'] ?? null),
                height: $this->float($data['height'] ?? null),
                exitX: $exitX,
                exitY: $exitY,
            ));
        } catch (Throwable) {
            return $this->failed($nodeId, __('Could not save the node envelope. Check the dimensions.'));
        }

        Notification::make()->title(__('Node envelope saved.'))->success()->send();

        return $this->layout($nodeId);
    }

    /**
     * Autogenera la grilla de los bins SIN coordenadas del nodo (un solo comando, una sola transacción
     * batcheada) y devuelve el layout repintado. Lo llama el editor (`$wire.autoLayout(data)`). Requiere la
     * envolvente ya definida. Solo oficina. Tolerante: avisa y devuelve el layout actual ante error.
     *
     * @param  array<string, mixed>                                                                                                                                              $data
     * @return array{node_id: string, envelope: array{width: float, depth: float, height: float, exit_x: float|null, exit_y: float|null}|null, bins: list<array<string, mixed>>}
     */
    public function autoLayout(array $data): array
    {
        $nodeId = (string) ($this->nodeId ?? '');
        if (!self::canAccess() || trim($nodeId) === '') {
            return $this->failed($nodeId);
        }

        // Cuántos bins quedaban sin colocar ANTES, para informar el resultado (no cuesta una consulta extra:
        // el layout ya se vuelve a leer para repintar).
        $before = $this->countUnplaced($this->layout($nodeId));

        try {
            app(CommandBus::class)->dispatch(new AutoLayoutNodeBins(
                nodeId: $nodeId,
                binWidth: $this->float($data['bin_width'] ?? null, 1.0),
                binDepth: $this->float($data['bin_depth'] ?? null, 1.0),
                binHeight: $this->float($data['bin_height'] ?? null, 1.5),
                gap: $this->float($data['gap'] ?? null, 0.1),
                aisle: $this->float($data['aisle'] ?? null, 2.0),
                margin: $this->float($data['margin'] ?? null, 1.0),
                maxWeightKg: $this->optionalFloat($data['max_weight_kg'] ?? null),
                maxVolumeM3: $this->optionalFloat($data['max_volume_m3'] ?? null),
            ));
        } catch (Throwable) {
            return $this->failed($nodeId, __('Could not auto-generate the grid. The envelope may be too small for all bins.'));
        }

        $after = $this->layout($nodeId);
        $placed = max(0, $before - $this->countUnplaced($after));
        Notification::make()
            ->title($placed > 0
                ? __(':count bins were arranged in a grid.', ['count' => $placed])
                : __('No bins needed placing.'))
            ->success()
            ->send();

        return $after;
    }

    /**
     * Asigna/corrige la geometría de UN bin (posición, tamaño y capacidad opcional) y devuelve el layout
     * repintado. Lo llama el editor manual (`$wire.saveBinGeometry(data)`), tras seleccionar un bin por
     * código o hacer clic en el visor. Solo oficina. Tolerante.
     *
     * @param  array<string, mixed>                                                                                                                                              $data
     * @return array{node_id: string, envelope: array{width: float, depth: float, height: float, exit_x: float|null, exit_y: float|null}|null, bins: list<array<string, mixed>>}
     */
    public function saveBinGeometry(array $data): array
    {
        $nodeId = (string) ($this->nodeId ?? '');
        $locationId = trim((string) ($data['location_id'] ?? ''));
        if (!self::canAccess() || trim($nodeId) === '' || $locationId === '') {
            return $this->failed($nodeId);
        }

        try {
            $commands = app(CommandBus::class);
            $commands->dispatch(new SetLocationGeometry(
                locationId: $locationId,
                x: $this->float($data['pos_x'] ?? null),
                y: $this->float($data['pos_y'] ?? null),
                z: $this->float($data['pos_z'] ?? null),
                w: $this->float($data['dim_w'] ?? null, 1.0),
                d: $this->float($data['dim_d'] ?? null, 1.0),
                h: $this->float($data['dim_h'] ?? null, 1.0),
                maxWeightKg: $this->optionalFloat($data['max_weight_kg'] ?? null),
                maxVolumeM3: $this->optionalFloat($data['max_volume_m3'] ?? null),
            ));
            // Tipo físico (estantería/estante/armario): opcional; solo si el editor lo mandó.
            $kind = $this->optionalString($data['kind'] ?? null);
            if ($kind !== null) {
                $commands->dispatch(new SetLocationKind(locationId: $locationId, kind: $kind));
            }
        } catch (Throwable) {
            return $this->failed($nodeId, __('Could not save the bin geometry. Check the values.'));
        }

        Notification::make()->title(__('Bin geometry saved.'))->success()->send();

        return $this->layout($nodeId);
    }

    /**
     * Importa un MAPA del almacén desde un archivo .csv o .xlsx: cada fila es una ubicación (bin). Da de alta
     * las que no existen (por código, idempotente: las existentes se saltan) y, si la fila trae posición
     * (pos_x/pos_y/pos_z), le asigna su geometría. Así se arma todo el layout —pasillos, racks y bins— de una
     * sola vez sin teclear número por número. Solo oficina. Tolerante: un archivo ilegible o una fila mala no
     * rompen el visor; se informa el resultado y se devuelve el layout repintado.
     *
     * Columnas (con encabezado, en cualquier orden): code*, zone, aisle, rack, bin, kind (o type:
     * rack|shelf|cabinet), pos_x, pos_y, pos_z, dim_w, dim_d, dim_h, max_weight_kg, max_volume_m3. Las
     * posiciones van en METROS.
     *
     * @return array{node_id: string, envelope: array{width: float, depth: float, height: float, exit_x: float|null, exit_y: float|null}|null, bins: list<array<string, mixed>>}
     */
    public function importMap(): array
    {
        $nodeId = (string) ($this->nodeId ?? '');
        if (!self::canAccess() || trim($nodeId) === '') {
            return $this->failed($nodeId);
        }
        if (!$this->mapFile instanceof TemporaryUploadedFile) {
            return $this->failed($nodeId, __('Choose a .csv or .xlsx file to import.'));
        }

        try {
            $rows = $this->parseMapRows($this->mapFile);
        } catch (Throwable) {
            return $this->failed($nodeId, __('Could not read the file. Use the template as a guide.'));
        }
        if ($rows === []) {
            return $this->failed($nodeId, __('The file has no rows to import.'));
        }

        $commands = app(CommandBus::class);

        // Paso 1: dar de alta las ubicaciones nuevas (por código). Las ya existentes lanzan y se saltan.
        $created = 0;
        foreach ($rows as $row) {
            $code = strtoupper(trim((string) ($row['code'] ?? '')));
            if ($code === '') {
                continue;
            }
            try {
                $commands->dispatch(new CreateLocation(
                    nodeId: $nodeId,
                    code: $code,
                    zone: $this->optionalString($row['zone'] ?? null) ?? 'A',
                    aisle: $this->optionalString($row['aisle'] ?? null),
                    rack: $this->optionalString($row['rack'] ?? null),
                    bin: $this->optionalString($row['bin'] ?? null),
                ));
                $created++;
            } catch (Throwable) {
                // Ya existe (u otra razón de dominio): no se recrea, pero igual se intenta su geometría abajo.
            }
        }

        // Paso 2: resolver código → location_id con el layout ya actualizado y aplicar la geometría de cada
        // fila que traiga posición completa.
        $idByCode = [];
        foreach ($this->layout($nodeId)['bins'] as $bin) {
            $idByCode[strtoupper((string) ($bin['code'] ?? ''))] = (string) ($bin['location_id'] ?? '');
        }
        $placed = 0;
        foreach ($rows as $row) {
            $code = strtoupper(trim((string) ($row['code'] ?? '')));
            $locationId = $idByCode[$code] ?? '';
            if ($locationId === '') {
                continue;
            }

            // Tipo físico (columna `kind` o `type`): estantería/estante/armario. Se aplica aunque la fila no
            // traiga posición (parseo tolerante en el handler).
            $kind = $this->optionalString($row['kind'] ?? ($row['type'] ?? null));
            if ($kind !== null) {
                try {
                    $commands->dispatch(new SetLocationKind(locationId: $locationId, kind: $kind));
                } catch (Throwable) {
                    // Tipo inválido de una fila: se ignora, no corta la importación.
                }
            }

            if (!$this->rowHasGeometry($row)) {
                continue;
            }
            try {
                $commands->dispatch(new SetLocationGeometry(
                    locationId: $locationId,
                    x: $this->float($row['pos_x'] ?? null),
                    y: $this->float($row['pos_y'] ?? null),
                    z: $this->float($row['pos_z'] ?? null),
                    w: $this->float($row['dim_w'] ?? null, 1.0),
                    d: $this->float($row['dim_d'] ?? null, 1.0),
                    h: $this->float($row['dim_h'] ?? null, 1.0),
                    maxWeightKg: $this->optionalFloat($row['max_weight_kg'] ?? null),
                    maxVolumeM3: $this->optionalFloat($row['max_volume_m3'] ?? null),
                ));
                $placed++;
            } catch (Throwable) {
                // Geometría inválida de una fila: se ignora esa fila, no corta la importación.
            }
        }

        $this->mapFile = null;
        Notification::make()
            ->title(__(':created locations created, :placed positioned.', ['created' => $created, 'placed' => $placed]))
            ->success()
            ->send();

        return $this->layout($nodeId);
    }

    /**
     * Descarga una plantilla CSV de ejemplo (abre en Excel) con el encabezado exacto y tres filas de muestra,
     * para que armar el mapa sea autoexplicativo. Las posiciones de la muestra van en metros.
     */
    public function downloadTemplate(): StreamedResponse
    {
        $header = 'code,zone,aisle,rack,bin,kind,pos_x,pos_y,pos_z,dim_w,dim_d,dim_h,max_weight_kg,max_volume_m3';
        $sample = [
            'A-01-01-A,A,01,01,A,rack,1,1,0,1,1,1.5,500,1.8',
            'A-01-01-B,A,01,01,B,rack,1,1,1.5,1,1,1.5,500,1.8',
            'A-01-02-A,A,01,02,A,shelf,3.1,1,0,1,1,0.9,300,1.0',
            'B-01-01-A,B,01,01,A,cabinet,6.1,1,0,1.2,0.6,2.0,400,1.4',
        ];
        $csv = $header."\n".implode("\n", $sample)."\n";

        return response()->streamDownload(static function () use ($csv): void {
            echo $csv;
        }, 'warehouse-map-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Lee las filas del archivo subido como mapas columna→valor (con encabezado). Elige el lector por
     * extensión: .xlsx con OpenSpout; cualquier otra cosa como CSV.
     *
     * @return list<array<string, string>>
     */
    private function parseMapRows(TemporaryUploadedFile $file): array
    {
        $path = $file->getRealPath();
        if ($path === '') {
            return [];
        }

        return strtolower($file->getClientOriginalExtension()) === 'xlsx'
            ? $this->parseXlsx($path)
            : $this->parseCsv($path);
    }

    /**
     * Lee un CSV con `fgetcsv` (sin dependencias): primera fila = encabezado normalizado.
     *
     * @return list<array<string, string>>
     */
    private function parseCsv(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return [];
        }

        $rows = [];
        $header = null;
        try {
            // Argumentos explícitos (escape vacío) para evitar la deprecación del escape por defecto en PHP 8.4.
            while (($cells = fgetcsv($handle, null, ',', '"', '')) !== false) {
                $values = array_values(array_map(static fn (mixed $c): string => trim((string) $c), $cells));
                if ($header === null) {
                    $header = $this->normalizeHeader($values);

                    continue;
                }
                $rows[] = $this->rowToAssoc($header, $values);
            }
        } finally {
            fclose($handle);
        }

        return $rows;
    }

    /**
     * Lee la primera hoja de un .xlsx con OpenSpout: primera fila = encabezado normalizado.
     *
     * @return list<array<string, string>>
     */
    private function parseXlsx(string $path): array
    {
        $reader = new XlsxReader;
        $reader->open($path);

        $rows = [];
        $header = null;
        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $values = array_values(array_map($this->cellToString(...), $row->toArray()));
                    if ($header === null) {
                        $header = $this->normalizeHeader($values);

                        continue;
                    }
                    $rows[] = $this->rowToAssoc($header, $values);
                }

                break; // solo la primera hoja
            }
        } finally {
            $reader->close();
        }

        return $rows;
    }

    /**
     * Convierte una celda de OpenSpout (que puede venir como fecha, número, booleano o null) a string
     * recortado. Las fechas se serializan a ISO; los tipos no escalares (p. ej. intervalos) quedan vacíos.
     */
    private function cellToString(mixed $cell): string
    {
        if ($cell instanceof \DateTimeInterface) {
            return $cell->format('Y-m-d');
        }

        if (is_scalar($cell)) {
            return trim((string) $cell);
        }

        return '';
    }

    /**
     * Normaliza el encabezado: minúsculas y espacios → guion bajo (así "Pos X" ≡ "pos_x").
     *
     * @param  list<string> $values
     * @return list<string>
     */
    private function normalizeHeader(array $values): array
    {
        return array_values(array_map(static fn (string $v): string => str_replace(' ', '_', strtolower(trim($v))), $values));
    }

    /**
     * Combina encabezado + valores de una fila en un mapa columna→valor (ignora columnas sin nombre).
     *
     * @param  list<string>          $header
     * @param  list<string>          $values
     * @return array<string, string>
     */
    private function rowToAssoc(array $header, array $values): array
    {
        $row = [];
        foreach ($header as $i => $key) {
            if ($key === '') {
                continue;
            }
            $row[$key] = $values[$i] ?? '';
        }

        return $row;
    }

    /**
     * ¿La fila trae las tres posiciones (metros) para colocar el bin en 3D?
     *
     * @param array<string, string> $row
     */
    private function rowHasGeometry(array $row): bool
    {
        return is_numeric($row['pos_x'] ?? null)
            && is_numeric($row['pos_y'] ?? null)
            && is_numeric($row['pos_z'] ?? null);
    }

    /**
     * Coerción a string opcional: null si viene vacío.
     */
    private function optionalString(mixed $value): ?string
    {
        $string = trim((string) ($value ?? ''));

        return $string === '' ? null : $string;
    }

    /**
     * Avisa el fallo (si hay mensaje) y devuelve el layout actual del nodo para que el visor no quede roto.
     *
     * @return array{node_id: string, envelope: array{width: float, depth: float, height: float, exit_x: float|null, exit_y: float|null}|null, bins: list<array<string, mixed>>}
     */
    private function failed(string $nodeId, ?string $message = null): array
    {
        if ($message !== null) {
            Notification::make()->title($message)->danger()->send();
        }

        return $this->layout($nodeId);
    }

    /**
     * Cuenta los bins sin coordenadas en un layout (los que el generador automático colocaría).
     *
     * @param array{node_id: string, envelope: mixed, bins: list<array<string, mixed>>} $layout
     */
    private function countUnplaced(array $layout): int
    {
        $count = 0;
        foreach ($layout['bins'] as $bin) {
            if (($bin['pos_x'] ?? null) === null) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Coerción tolerante a float con valor por defecto (entradas del formulario llegan como string/number).
     */
    private function float(mixed $value, float $default = 0.0): float
    {
        return is_numeric($value) ? (float) $value : $default;
    }

    /**
     * Coerción a float opcional: null si viene vacío o no numérico.
     */
    private function optionalFloat(mixed $value): ?float
    {
        if ($value === null || $value === '' || !is_numeric($value)) {
            return null;
        }

        return (float) $value;
    }

    /**
     * Datos del primer pintado: opciones del selector, nodo elegido y su layout inicial. El navegador
     * refresca el layout al cambiar de nodo.
     *
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $nodeId = $this->nodeId ?? '';

        return [
            'nodeOptions' => $this->nodeOptions(),
            'nodeId' => $nodeId,
            'initialLayout' => $nodeId !== '' ? $this->layout($nodeId) : ['node_id' => '', 'envelope' => null, 'bins' => []],
        ];
    }
}
