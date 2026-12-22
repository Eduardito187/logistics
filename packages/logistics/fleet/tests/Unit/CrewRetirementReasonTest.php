<?php

declare(strict_types=1);

use Logistics\Fleet\Domain\ValueObject\CrewRetirementReason;

/**
 * Motivo por el que una tripulación dejó de estar vigente: enum string-backed con tres casos.
 */
it('tiene exactamente los tres casos conocidos', function (): void {
    expect(CrewRetirementReason::cases())->toBe([
        CrewRetirementReason::Replaced,
        CrewRetirementReason::Displaced,
        CrewRetirementReason::Disbanded,
    ]);
});

it('mapea cada caso a su backing value', function (CrewRetirementReason $reason, string $value): void {
    expect($reason->value)->toBe($value);
})->with([
    'reemplazada' => [CrewRetirementReason::Replaced, 'replaced'],
    'desplazada' => [CrewRetirementReason::Displaced, 'displaced'],
    'deshecha' => [CrewRetirementReason::Disbanded, 'disbanded'],
]);

it('from resuelve un valor válido', function (): void {
    expect(CrewRetirementReason::from('displaced'))->toBe(CrewRetirementReason::Displaced);
});

it('from lanza ValueError ante un valor inválido', function (): void {
    expect(fn () => CrewRetirementReason::from('unknown'))->toThrow(ValueError::class);
});

it('tryFrom devuelve null ante un valor inválido', function (): void {
    expect(CrewRetirementReason::tryFrom('unknown'))->toBeNull()
        ->and(CrewRetirementReason::tryFrom('disbanded'))->toBe(CrewRetirementReason::Disbanded);
});
