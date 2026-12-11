<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\GetWarehouseNarration;

use Logistics\Warehouse\Domain\ValueObject\NarrationStop;

/**
 * ReadModel del recorrido narrado (AI-004): paradas ordenadas con la clave de plantilla del título y los
 * bullets (clave + params con los números reales). El cliente resuelve las plantillas (es.json, inglés con
 * placeholders) y vuela la cámara a `location_ids`. Primitivo puro; NO trae prosa (la arma el cliente).
 */
final readonly class WarehouseNarrationView
{
    /**
     * @param list<NarrationStop> $stops
     */
    public function __construct(
        public string $nodeId,
        public array $stops,
    ) {}

    /**
     * @return array{node_id: string, count: int, stops: list<array{order: int, focus_type: string, focus_key: ?string, location_ids: list<string>, title_key: string, bullets: list<array{key: string, params: array<string, string|int|float>}>}>}
     */
    public function toArray(): array
    {
        return [
            'node_id' => $this->nodeId,
            'count' => count($this->stops),
            'stops' => array_map(static fn (NarrationStop $stop): array => [
                'order' => $stop->order,
                'focus_type' => $stop->focusType,
                'focus_key' => $stop->focusKey,
                'location_ids' => $stop->locationIds,
                'title_key' => $stop->titleKey,
                'bullets' => $stop->bullets,
            ], $this->stops),
        ];
    }
}
