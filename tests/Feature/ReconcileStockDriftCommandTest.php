<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Logistics\Inventory\Application\Query\ListLogicalOnHandByWarehouse\ListLogicalOnHandByWarehouse;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Warehouse\Application\Query\ListPhysicalOnHandByNode\ListPhysicalOnHandByNode;

/**
 * Feature del barrido de drift de stock: con un QueryBus falso (físico/lógico controlados) comprueba que
 * SIN divergencia no ensucia el outbox y CON divergencia emite el evento resumen al outbox. El outbox es
 * real (logistics_test): se asserta sobre outbox_messages.
 */
beforeEach(function (): void {
    $this->withoutMiddleware();
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

const RSD_NODE = 'rsd-node-01';
const RSD_EVENT = 'inventory.stock_drift_detected';

/**
 * QueryBus falso: responde el físico y el lógico por SKU para un nodo dado (arrays planos que el tablero
 * indexa por su toRow()). El resto de consultas devuelve lista vacía.
 *
 * @param array<string, int> $physical
 * @param array<string, int> $logical
 */
function rsdFakeQueryBus(array $physical, array $logical): QueryBus
{
    return new class($physical, $logical) implements QueryBus
    {
        /**
         * @param array<string, int> $physical
         * @param array<string, int> $logical
         */
        public function __construct(private array $physical, private array $logical) {}

        public function ask(Query $query): mixed
        {
            $rows = [];

            if ($query instanceof ListPhysicalOnHandByNode) {
                foreach ($this->physical as $sku => $qty) { // NOSONAR: $this->physical se inyecta por constructor; falso positivo de flujo de datos.
                    $rows[] = ['sku' => (string) $sku, 'physical_qty' => $qty];
                }
            } elseif ($query instanceof ListLogicalOnHandByWarehouse) {
                foreach ($this->logical as $sku => $qty) { // NOSONAR: $this->logical se inyecta por constructor; falso positivo de flujo de datos.
                    $rows[] = ['sku' => (string) $sku, 'on_hand' => $qty];
                }
            }

            return $rows;
        }
    };
}

it('no emite nada al outbox cuando no hay drift', function (): void {
    app()->instance(QueryBus::class, rsdFakeQueryBus(['SKU-A' => 5], ['SKU-A' => 5]));

    $this->artisan('logistics:inventory:reconcile-stock-drift', ['--node' => RSD_NODE, '--json' => true])
        ->assertExitCode(0);

    expect(DB::table('outbox_messages')->where('event_name', RSD_EVENT)->count())->toBe(0);
});

it('emite el evento resumen al outbox cuando hay drift', function (): void {
    app()->instance(QueryBus::class, rsdFakeQueryBus(['SKU-A' => 7], ['SKU-A' => 3]));

    $this->artisan('logistics:inventory:reconcile-stock-drift', ['--node' => RSD_NODE, '--json' => true])
        ->assertExitCode(1);

    $row = DB::table('outbox_messages')->where('event_name', RSD_EVENT)->first();
    expect($row)->not->toBeNull();

    /** @var array<string, mixed> $payload */
    $payload = json_decode((string) $row->payload, true);
    expect($payload['node_id'])->toBe(RSD_NODE)
        ->and($payload['discrepancies'])->toBe(1)
        ->and($payload['checked_skus'])->toBe(1)
        ->and($payload['detected_at'])->toContain('+00:00');
});

it('respeta el umbral: delta dentro del umbral no es drift', function (): void {
    app()->instance(QueryBus::class, rsdFakeQueryBus(['SKU-A' => 6], ['SKU-A' => 5]));

    $this->artisan('logistics:inventory:reconcile-stock-drift', ['--node' => RSD_NODE, '--threshold' => 1, '--json' => true])
        ->assertExitCode(0);

    expect(DB::table('outbox_messages')->where('event_name', RSD_EVENT)->count())->toBe(0);
});
