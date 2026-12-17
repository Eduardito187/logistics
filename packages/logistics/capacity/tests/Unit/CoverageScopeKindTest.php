<?php

declare(strict_types=1);

use Logistics\Capacity\Domain\ValueObject\ScopeKind;

/**
 * Cobertura pura (sin BD) del enum ScopeKind: el discriminador scope_kind de capacity_buckets.
 * Ejercita cada case, from/tryFrom y label().
 */
it('resuelve cada eje de cupo', function (): void {
    expect(ScopeKind::from('dispatch'))->toBe(ScopeKind::Dispatch)
        ->and(ScopeKind::from('inbound'))->toBe(ScopeKind::Inbound)
        ->and(ScopeKind::tryFrom('otro'))->toBeNull();
});

it('etiqueta cada eje de cupo en inglés', function (): void {
    expect(ScopeKind::Dispatch->label())->toBe('Dispatch')
        ->and(ScopeKind::Inbound->label())->toBe('Inbound');
});

it('expone exactamente los ejes esperados', function (): void {
    $values = array_map(fn (ScopeKind $s): string => $s->value, ScopeKind::cases());

    expect($values)->toBe(['dispatch', 'inbound']);
});
