<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Warehouse\Application\Command\RecordCycleCount\RecordCycleCount;
use Logistics\Warehouse\Application\Query\ListCycleCounts\ListCycleCounts;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseLocationRecord;
use Logistics\Warehouse\Presentation\Filament\Pages\CycleCount;

/**
 * Cobertura del flujo SCAN-FIRST de "Cycle count": render del cuerpo persistente con la tabla nativa de
 * conteos recientes, y el registro de un conteo escaneado (resuelve ubicación por código, despacha el comando
 * firmado por el usuario, crece el feed con su delta, limpia el renglón). Los buses se reemplazan por dobles
 * para probar la Presentation sin el dominio. Corre sobre logistics_test; skip sin PostgreSQL (gate dentro del
 * beforeEach, nunca encadenado a ->skip).
 */
beforeEach(function (): void {
    if (config('database.default') !== 'pgsql') {
        $this->markTestSkipped('Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.');
    }
    Filament::setCurrentPanel('admin');
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);
});

it('renders the cycle count page with the native recent-counts table', function (): void {
    $this->withoutVite();
    Livewire::test(CycleCount::class)->assertOk();
});

it('records a scanned count, grows the live feed and clears the row', function (): void {
    $this->withoutVite();
    WarehouseLocationRecord::factory()->create(['code' => 'Z-09-09-A', 'active' => true]);

    // Doble del CommandBus: captura el conteo despachado sin tocar el dominio.
    $bus = new class implements CommandBus
    {
        /** @var list<Command> */
        public array $commands = [];

        public function dispatch(Command $command): void
        {
            $this->commands[] = $command;
        }
    };
    app()->instance(CommandBus::class, $bus);

    // Doble del QueryBus: ResolveBarcode → null (usa el SKU escaneado literal), ListCycleCounts → vacío.
    app()->instance(QueryBus::class, new class implements QueryBus
    {
        public function ask(Query $query): mixed
        {
            return $query instanceof ListCycleCounts ? [] : null;
        }
    });

    $component = Livewire::test(CycleCount::class)
        ->set('scanLocation', 'Z-09-09-A')
        ->set('scanSku', 'SKU-CC-1')
        ->set('scanCounted', 7)
        ->call('recordScan')
        ->assertSet('scanLocation', '')
        ->assertSet('scanSku', '');

    expect($bus->commands)->toHaveCount(1)
        ->and($bus->commands[0])->toBeInstanceOf(RecordCycleCount::class)
        ->and($component->get('feed'))->toHaveCount(1);
});
