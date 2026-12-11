<?php

declare(strict_types=1);

use Logistics\Network\Application\Contract\NetworkGraphReader;
use Logistics\Network\Application\Query\GetNetworkGraph\GetNetworkGraph;
use Logistics\Network\Application\Query\GetNetworkGraph\GetNetworkGraphHandler;
use Logistics\Network\Application\ReadModel\NetworkGraphView;

/**
 * El handler del grafo delega en el lector de Infrastructure y devuelve su read model tal cual, sin lógica
 * propia. No necesita base: el lector se reemplaza por un doble en memoria.
 */
it('returns the graph read model from the reader', function (): void {
    $expected = new NetworkGraphView(
        nodes: [[
            'key' => 'CD-SCZ', 'label' => 'CD-SCZ', 'name' => 'Centro', 'type' => 'warehouse',
            'status' => 'active', 'volume' => 10, 'sla' => 'good', 'lat' => -17.78, 'lng' => -63.18,
        ]],
        edges: [['from' => 'CD-SCZ', 'to' => 'T-01', 'corridor' => 'intra_city', 'volume' => 10, 'sla' => 'good']],
        generatedAt: '2026-12-11T00:00:00+00:00',
    );

    $reader = new class($expected) implements NetworkGraphReader
    {
        public function __construct(private readonly NetworkGraphView $view) {}

        public function graph(): NetworkGraphView
        {
            return $this->view;
        }
    };

    $result = (new GetNetworkGraphHandler($reader))->handle(new GetNetworkGraph);

    expect($result)->toBe($expected)
        ->and($result->toArray()['nodes'][0]['key'])->toBe('CD-SCZ');
});
