<?php

declare(strict_types=1);

namespace Logistics\Network\Application\ReadModel;

/**
 * Modelo de lectura del GRAFO de la red logística (NET-001): nodos (CD, tiendas, hubs de transportadora) y
 * aristas (tramos/corredores entre nodos). Forma plana y primitiva, lista para serializar a JSON y alimentar
 * el visor force-directed del admin o el embed público.
 *
 * Diseño de identidad SIN PII / SIN UUID visible (regla dura del proyecto): el nodo se identifica por su
 * CÓDIGO legible (p. ej. «CD-SCZ»), nunca por su UUID. Las aristas referencian nodos por ese mismo código,
 * así que el grafo entero es dibujable sin exponer identificadores crudos.
 *
 * Métricas para la visualización: `volume` (grosor de la arista / tamaño del nodo) y `sla` (color), donde
 * `sla` es un semáforo acotado — good | warn | bad | unknown — derivado del estado de los tramos reales.
 *
 * No expone objetos de dominio; si se cachea, se cachea su `toArray()` (regla 7 del proyecto).
 */
final readonly class NetworkGraphView
{
    /**
     * @param list<array{key: string, label: string, name: string, type: string, status: string, volume: int, sla: string, lat: float|null, lng: float|null}> $nodes
     * @param list<array{from: string, to: string, corridor: string, volume: int, sla: string}>                                                                 $edges
     */
    public function __construct(
        public array $nodes,
        public array $edges,
        public string $generatedAt,
    ) {}

    /**
     * @return array{nodes: list<array{key: string, label: string, name: string, type: string, status: string, volume: int, sla: string, lat: float|null, lng: float|null}>, edges: list<array{from: string, to: string, corridor: string, volume: int, sla: string}>, generated_at: string}
     */
    public function toArray(): array
    {
        return [
            'nodes' => $this->nodes,
            'edges' => $this->edges,
            'generated_at' => $this->generatedAt,
        ];
    }
}
