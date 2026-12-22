<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Warehouse\Application\Command\PutAwayScannedStock\PutAwayScannedStock;
use Logistics\Warehouse\Presentation\Filament\Pages\PutAwayScan;

/**
 * Cobertura del flujo SCAN-FIRST de "Put-away (scan)": render del cuerpo persistente, el atajo de código no
 * mapeado y el put-away de un escaneo resuelto (crece el feed, se despacha el comando, se limpia el renglón).
 * Los buses se reemplazan por dobles para probar la capa de Presentation sin depender del dominio. Corre sobre
 * logistics_test; skip sin PostgreSQL. El gate vive DENTRO del beforeEach (nunca encadenado a ->skip).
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

it('renders the put-away scan page', function (): void {
    $this->withoutVite();
    Livewire::test(PutAwayScan::class)->assertOk();
});

it('flags an unmapped barcode and keeps the session', function (): void {
    $this->withoutVite();
    // Doble del QueryBus: todo código resuelve a null (no mapeado).
    app()->instance(QueryBus::class, new class implements QueryBus
    {
        public function ask(Query $query): mixed
        {
            return null;
        }
    });

    Livewire::test(PutAwayScan::class)
        ->set('nodeId', (string) Str::uuid())
        ->set('scanBarcode', '7500000000000')
        ->call('resolveScan')
        ->assertSet('barcodeUnmapped', true)
        ->assertSet('resolvedSku', null);
});

it('puts away a resolved scan, grows the live feed and clears the row', function (): void {
    $this->withoutVite();
    // Doble del CommandBus: captura el comando despachado sin tocar el dominio.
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

    $component = Livewire::test(PutAwayScan::class)
        ->set('nodeId', (string) Str::uuid())
        ->set('scanBarcode', '7500000000000')
        ->set('scanQuantity', 4)
        ->set('resolvedSku', 'SKU-PUT-1')
        ->set('resolvedProduct', 'SKU-PUT-1')
        ->set('suggestedLocationId', (string) Str::uuid())
        ->set('suggestedBinCode', 'A-01-01-A')
        ->call('putAwayScanned')
        ->assertSet('scanBarcode', '')
        ->assertSet('resolvedSku', null);

    expect($bus->commands)->toHaveCount(1)
        ->and($bus->commands[0])->toBeInstanceOf(PutAwayScannedStock::class)
        ->and($component->get('feed'))->toHaveCount(1);
});
