<?php

declare(strict_types=1);

use Logistics\Labels\Domain\ValueObject\VerificationResult;

/**
 * Cobertura pura (sin BD) del enum VerificationResult: resultado de verificar la firma de una etiqueta.
 * Ejercita cada case, from/tryFrom e isValid().
 */
it('resuelve cada resultado de verificación', function (): void {
    expect(VerificationResult::from('valid'))->toBe(VerificationResult::Valid)
        ->and(VerificationResult::from('invalid_signature'))->toBe(VerificationResult::InvalidSignature)
        ->and(VerificationResult::from('unknown_key'))->toBe(VerificationResult::UnknownKey)
        ->and(VerificationResult::tryFrom('otro'))->toBeNull();
});

it('solo el resultado Valid es válido', function (): void {
    expect(VerificationResult::Valid->isValid())->toBeTrue()
        ->and(VerificationResult::InvalidSignature->isValid())->toBeFalse()
        ->and(VerificationResult::UnknownKey->isValid())->toBeFalse();
});

it('expone exactamente los resultados esperados', function (): void {
    $values = array_map(fn (VerificationResult $r): string => $r->value, VerificationResult::cases());

    expect($values)->toBe(['valid', 'invalid_signature', 'unknown_key']);
});
