<?php

declare(strict_types=1);

use Logistics\Replenishment\Domain\Service\ReorderGate;
use Logistics\Replenishment\Domain\ValueObject\ReorderRule;

/** Nodo de prueba reutilizado (evita literales repetidos ≥3 veces). */
const GATE_NODE = '33333333-3333-7333-8333-333333333333';

function gateRule(int $point = 10, int $upTo = 40, bool $active = true): ReorderRule
{
    return ReorderRule::of('DIS-GATE', GATE_NODE, $point, $upTo, null, $active);
}

it('suggests reorder when available is below the reorder point', function (): void {
    $decision = (new ReorderGate)->evaluate(gateRule(10, 40), 3);

    expect($decision->shouldReorder)->toBeTrue()
        ->and($decision->suggestedQuantity)->toBe(37);
});

it('suggests reorder when available equals the reorder point', function (): void {
    $decision = (new ReorderGate)->evaluate(gateRule(10, 40), 10);

    expect($decision->shouldReorder)->toBeTrue()
        ->and($decision->suggestedQuantity)->toBe(30);
});

it('does not suggest reorder when available is above the reorder point', function (): void {
    $decision = (new ReorderGate)->evaluate(gateRule(10, 40), 11);

    expect($decision->shouldReorder)->toBeFalse()
        ->and($decision->suggestedQuantity)->toBe(0);
});

it('never suggests reorder for an inactive rule', function (): void {
    $decision = (new ReorderGate)->evaluate(gateRule(10, 40, false), 0);

    expect($decision->shouldReorder)->toBeFalse();
});
