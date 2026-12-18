<?php

declare(strict_types=1);

use Logistics\Fleet\Domain\ValueObject\ChecklistEvaluation;

/**
 * Resultado de evaluar un checklist pre-salida contra su plantilla: solo un crítico fallido bloquea.
 */
it('es apto cuando no hay críticos fallidos y reindexa las listas', function (): void {
    $evaluation = ChecklistEvaluation::of('tpl-1', [], ['tires'], ['fuel'], ['engine']);

    expect($evaluation->fitToDispatch)->toBeTrue()
        ->and($evaluation->templateId)->toBe('tpl-1')
        ->and($evaluation->failedCritical)->toBe([])
        ->and($evaluation->failedMajor)->toBe(['tires'])
        ->and($evaluation->failedMinor)->toBe(['fuel'])
        ->and($evaluation->missingCritical)->toBe(['engine']);
});

it('no es apto cuando hay al menos un crítico fallido', function (): void {
    $evaluation = ChecklistEvaluation::of('tpl-1', ['brakes']);

    expect($evaluation->fitToDispatch)->toBeFalse()
        ->and($evaluation->failedCritical)->toBe(['brakes'])
        ->and($evaluation->failedMajor)->toBe([])
        ->and($evaluation->failedMinor)->toBe([])
        ->and($evaluation->missingCritical)->toBe([]);
});

it('reindexa claves no contiguas con array_values', function (): void {
    $evaluation = ChecklistEvaluation::of('tpl-1', [3 => 'brakes', 7 => 'engine']);

    expect($evaluation->failedCritical)->toBe(['brakes', 'engine']);
});

it('sin plantilla no bloquea y deja todo vacío', function (): void {
    $evaluation = ChecklistEvaluation::withoutTemplate();

    expect($evaluation->fitToDispatch)->toBeTrue()
        ->and($evaluation->templateId)->toBeNull()
        ->and($evaluation->failedCritical)->toBe([])
        ->and($evaluation->failedMajor)->toBe([])
        ->and($evaluation->failedMinor)->toBe([])
        ->and($evaluation->missingCritical)->toBe([]);
});

it('reconstruye desde su forma primitiva y tolera claves ausentes', function (): void {
    $evaluation = ChecklistEvaluation::fromArray('tpl-2', [
        'failed_critical' => ['brakes'],
        'failed_minor' => ['fuel'],
    ]);

    expect($evaluation->templateId)->toBe('tpl-2')
        ->and($evaluation->fitToDispatch)->toBeFalse()
        ->and($evaluation->failedCritical)->toBe(['brakes'])
        ->and($evaluation->failedMajor)->toBe([])
        ->and($evaluation->failedMinor)->toBe(['fuel'])
        ->and($evaluation->missingCritical)->toBe([]);
});

it('toArray devuelve la forma primitiva con las cuatro listas', function (): void {
    $evaluation = ChecklistEvaluation::of('tpl-1', ['brakes'], ['tires'], ['fuel'], ['engine']);

    expect($evaluation->toArray())->toBe([
        'failed_critical' => ['brakes'],
        'failed_major' => ['tires'],
        'failed_minor' => ['fuel'],
        'missing_critical' => ['engine'],
    ]);
});

it('round-trip toArray → fromArray preserva el estado', function (): void {
    $original = ChecklistEvaluation::of('tpl-3', ['brakes'], ['tires'], ['fuel'], ['engine']);
    $restored = ChecklistEvaluation::fromArray('tpl-3', $original->toArray());

    expect($restored->toArray())->toBe($original->toArray())
        ->and($restored->fitToDispatch)->toBe($original->fitToDispatch);
});
