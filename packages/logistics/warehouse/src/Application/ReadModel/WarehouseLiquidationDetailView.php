<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\ReadModel;

/**
 * Detalle de una liquidación de bodega: su cabecera más los reingresos valorizados que consumió.
 */
final readonly class WarehouseLiquidationDetailView
{
    /**
     * @param list<ValuedReentryView> $reentries
     */
    public function __construct(
        public WarehouseLiquidationView $liquidation,
        public array $reentries,
    ) {}

    /**
     * @return array{liquidation: array<string, mixed>, reentries: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return [
            'liquidation' => $this->liquidation->toArray(),
            'reentries' => array_map(static fn (ValuedReentryView $v): array => $v->toArray(), $this->reentries),
        ];
    }
}
