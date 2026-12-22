<?php

declare(strict_types=1);

use Logistics\Replenishment\Domain\Exception\ReplenishmentException;
use Logistics\Replenishment\Domain\ValueObject\ReorderRule;

/** Valores únicos de prueba (evita literales repetidos ≥3 veces). */
const RULE_NODE = '11111111-1111-7111-8111-111111111111';
const RULE_ORIGIN = '22222222-2222-7222-8222-222222222222';
const RULE_SKU = 'DIS-001';

it('builds a valid rule and normalizes the sku to uppercase', function (): void {
    $rule = ReorderRule::of('dis-001', RULE_NODE, 5, 30, RULE_ORIGIN, true);

    expect($rule->sku)->toBe(RULE_SKU)
        ->and($rule->nodeId)->toBe(RULE_NODE)
        ->and($rule->reorderPoint)->toBe(5)
        ->and($rule->reorderUpTo)->toBe(30)
        ->and($rule->originNodeId)->toBe(RULE_ORIGIN)
        ->and($rule->active)->toBeTrue();
});

it('leaves the origin null when it is empty', function (): void {
    $rule = ReorderRule::of(RULE_SKU, RULE_NODE, 5, 30, '  ');

    expect($rule->originNodeId)->toBeNull();
});

it('rejects an empty sku', function (): void {
    expect(fn () => ReorderRule::of('  ', RULE_NODE, 5, 30))
        ->toThrow(ReplenishmentException::class, 'SKU');
});

it('rejects a negative reorder point', function (): void {
    expect(fn () => ReorderRule::of(RULE_SKU, RULE_NODE, -1, 30))
        ->toThrow(ReplenishmentException::class, 'no puede ser negativo');
});

it('rejects a target not greater than the reorder point', function (): void {
    expect(fn () => ReorderRule::of(RULE_SKU, RULE_NODE, 10, 10))
        ->toThrow(ReplenishmentException::class, 'mayor que el punto');
});

it('rejects an origin equal to the node being restocked', function (): void {
    expect(fn () => ReorderRule::of(RULE_SKU, RULE_NODE, 5, 30, RULE_NODE))
        ->toThrow(ReplenishmentException::class, 'no puede ser el propio nodo');
});
