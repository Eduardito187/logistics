<?php

declare(strict_types=1);

use Logistics\Execution\Infrastructure\ReadModel\ClosureProductBarcodeResolver;
use Logistics\Execution\Infrastructure\ReadModel\CommandBusLocationInventoryWriter;
use Logistics\Execution\Infrastructure\ReadModel\QueryBusWarehouseLocationReader;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Warehouse\Application\Command\AdjustLocationInventory\AdjustLocationInventory;
use Logistics\Warehouse\Application\ReadModel\SkuLocationView;

/**
 * Cobertura de los adaptadores CQRS entre Ejecución y Warehouse (contratos por el bus compartido, sin
 * dependencia de package). Se corren en Feature porque el camino de error reporta por el manejador de
 * excepciones de Laravel (report()). No caza bugs: ejercita delegación y tolerancia a fallos.
 */
beforeEach(function (): void {
    // nada
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

// ── CommandBusLocationInventoryWriter ─────────────────────────────────────────

it('descuenta inventario delegando el comando del WMS por el bus', function (): void {
    $bus = new class implements CommandBus
    {
        public ?Command $captured = null;

        public function dispatch(Command $command): void
        {
            $this->captured = $command;
        }
    };

    (new CommandBusLocationInventoryWriter($bus))->adjust('LOC-1', 'SKU-1', -2, 'pick');

    expect($bus->captured)->toBeInstanceOf(AdjustLocationInventory::class);
});

it('tolera que el WMS no este disponible al descontar inventario', function (): void {
    $bus = new class implements CommandBus
    {
        public function dispatch(Command $command): void
        {
            throw new RuntimeException('WMS caído');
        }
    };

    (new CommandBusLocationInventoryWriter($bus))->adjust('LOC-1', 'SKU-1', -2, 'pick');

    // No lanza: el picking no se traba por el inventario.
    expect(true)->toBeTrue();
});

// ── QueryBusWarehouseLocationReader ────────────────────────────────────────────

it('devuelve lista vacia cuando el SKU viene en blanco', function (): void {
    $bus = new class implements QueryBus
    {
        public function ask(Query $query): mixed
        {
            throw new RuntimeException('no deberia preguntarse');
        }
    };

    expect((new QueryBusWarehouseLocationReader($bus))->locationsForSku('  '))->toBe([]);
});

it('mapea las ubicaciones del SKU a filas', function (): void {
    $view = SkuLocationView::fromRow([
        'location_id' => 'LOC-1', 'node_id' => 'NODE-1', 'code' => 'A-01-03-B', 'sku' => 'SKU-1',
        'quantity' => 5, 'zone' => 'A', 'aisle' => '01', 'rack' => '03', 'bin' => 'B',
        'path_label' => 'A · 01 · 03 · B', 'pos_x' => null, 'pos_y' => null, 'pos_z' => null,
        'dim_w' => null, 'dim_d' => null, 'dim_h' => null,
    ]);

    $bus = new class($view) implements QueryBus
    {
        public function __construct(private SkuLocationView $view) {}

        public function ask(Query $query): mixed
        {
            return [$this->view, 'no-es-vista'];
        }
    };

    $rows = (new QueryBusWarehouseLocationReader($bus))->locationsForSku('SKU-1', 'NODE-1');

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['location_id'])->toBe('LOC-1');
});

it('devuelve lista vacia cuando el WMS no da un arreglo', function (): void {
    $bus = new class implements QueryBus
    {
        public function ask(Query $query): mixed
        {
            return null;
        }
    };

    expect((new QueryBusWarehouseLocationReader($bus))->locationsForSku('SKU-1'))->toBe([]);
});

it('tolera que el WMS lance al leer ubicaciones del SKU', function (): void {
    $bus = new class implements QueryBus
    {
        public function ask(Query $query): mixed
        {
            throw new RuntimeException('WMS caído');
        }
    };

    expect((new QueryBusWarehouseLocationReader($bus))->locationsForSku('SKU-1'))->toBe([]);
});

// ── ClosureProductBarcodeResolver ──────────────────────────────────────────────

it('devuelve null cuando no hay funcion de resolucion de codigo de barras', function (): void {
    expect((new ClosureProductBarcodeResolver)->resolve('1234567890'))->toBeNull();
});

it('devuelve null ante un codigo de barras en blanco', function (): void {
    $resolver = new ClosureProductBarcodeResolver(static fn (string $barcode): string => 'SKU-X');

    expect($resolver->resolve('   '))->toBeNull();
});

it('resuelve el codigo de barras a su SKU (recortado)', function (): void {
    $resolver = new ClosureProductBarcodeResolver(static fn (string $barcode): string => '  SKU-'.$barcode.'  ');

    expect($resolver->resolve('42'))->toBe('SKU-42');
});

it('devuelve null cuando la funcion no ubica el SKU', function (): void {
    $resolver = new ClosureProductBarcodeResolver(static fn (string $barcode): ?string => null);

    expect($resolver->resolve('42'))->toBeNull();
});

it('devuelve null cuando la funcion de resolucion lanza', function (): void {
    $resolver = new ClosureProductBarcodeResolver(static function (string $barcode): string {
        throw new RuntimeException('mapeo roto');
    });

    expect($resolver->resolve('42'))->toBeNull();
});
