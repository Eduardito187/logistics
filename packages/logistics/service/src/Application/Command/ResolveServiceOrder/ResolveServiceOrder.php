<?php

declare(strict_types=1);

namespace Logistics\Service\Application\Command\ResolveServiceOrder;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de resolver la visita técnica con evidencia (foto obligatoria + checklist técnico).
 */
final readonly class ResolveServiceOrder implements Command
{
    /**
     * `$restockAsset` (opcional, 5.2) describe el activo reparado/devuelto que reingresa a bodega: SKU,
     * cantidad, valor base en centavos, nodo y, opcional, su condición y moneda. Presente solo cuando la
     * resolución valoriza un activo (típicamente reparaciones); null en caso contrario.
     *
     * @param list<string>                                                                                                                    $photoUrls
     * @param list<array{label: string, passed: bool, note?: string|null}>                                                                    $checklist
     * @param array{sku: string, quantity: int, base_value_cents: int, node_id: string, condition?: string|null, currency?: string|null}|null $restockAsset
     */
    public function __construct(
        public string $serviceOrderId,
        public array $photoUrls,
        public array $checklist = [],
        public ?array $restockAsset = null,
    ) {}
}
