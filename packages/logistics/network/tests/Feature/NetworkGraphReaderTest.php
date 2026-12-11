<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Logistics\Network\Application\Command\DefineLeg\DefineLegCommand;
use Logistics\Network\Application\Command\RegisterNode\RegisterNodeCommand;
use Logistics\Network\Application\Query\GetNetworkGraph\GetNetworkGraph;
use Logistics\Network\Application\ReadModel\NetworkGraphView;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\QueryBus;

/**
 * Grafo de la red de punta a punta contra PostgreSQL (base logistics_test): se registran dos nodos y un
 * tramo entre ellos, y el read model del grafo los devuelve como nodos (por CÓDIGO, nunca UUID) y una arista
 * que referencia esos códigos. Sin tramos de envío, las métricas degradan a volumen 0 / SLA «unknown».
 */
it('builds the network graph referencing nodes by code (never uuid)', function (): void {
    /** @var CommandBus $commands */
    $commands = app(CommandBus::class);
    /** @var QueryBus $queries */
    $queries = app(QueryBus::class);

    $commands->dispatch(new RegisterNodeCommand('CD-SCZ', 'Centro Distribución SCZ', 'distribution_center', -17.78, -63.18, 'santa_cruz'));
    $commands->dispatch(new RegisterNodeCommand('T-SCZ-01', 'Tienda Centro', 'store', -17.79, -63.19, 'santa_cruz'));

    $fromId = (string) DB::table('network_nodes')->where('code', 'CD-SCZ')->value('id');
    $toId = (string) DB::table('network_nodes')->where('code', 'T-SCZ-01')->value('id');

    // CD → tienda: corredor válido entre un centro de distribución y una tienda.
    $commands->dispatch(new DefineLegCommand($fromId, $toId, 'cd_to_store'));

    $view = $queries->ask(new GetNetworkGraph());
    expect($view)->toBeInstanceOf(NetworkGraphView::class);

    $graph = $view->toArray();
    $nodeKeys = array_map(static fn (array $n): string => $n['key'], $graph['nodes']);

    expect($nodeKeys)->toContain('CD-SCZ')->toContain('T-SCZ-01');

    // Ningún key tiene forma de UUID (regla: sin UUID visible).
    foreach ($nodeKeys as $key) {
        expect($key)->not->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i');
    }

    // La arista referencia nodos por código y, sin tramos de envío, degrada a volumen 0 / SLA desconocido.
    $edge = collect($graph['edges'])->firstWhere('from', 'CD-SCZ');
    expect($edge)->not->toBeNull()
        ->and($edge['to'])->toBe('T-SCZ-01')
        ->and($edge['corridor'])->toBe('cd_to_store')
        ->and($edge['volume'])->toBe(0)
        ->and($edge['sla'])->toBe('unknown');
});
