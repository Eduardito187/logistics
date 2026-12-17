<?php

declare(strict_types=1);

use Logistics\Access\Domain\ValueObject\TokenStatus;
use Logistics\Access\Domain\ValueObject\UserStatus;

/**
 * Cobertura pura (sin BD) de los enums de estado del contexto access: TokenStatus y UserStatus.
 * Ejercita cada case, from/tryFrom, el factory case-insensitive del trait compartido y label().
 */
it('resuelve y etiqueta cada estado de token', function (): void {
    expect(TokenStatus::from('active'))->toBe(TokenStatus::Active)
        ->and(TokenStatus::from('revoked'))->toBe(TokenStatus::Revoked)
        ->and(TokenStatus::tryFrom('nope'))->toBeNull()
        ->and(TokenStatus::Active->label())->toBe('Active')
        ->and(TokenStatus::Revoked->label())->toBe('Revoked');
});

it('acepta el estado de token en cualquier caja (case-insensitive)', function (): void {
    expect(TokenStatus::fromLoose('ACTIVE'))->toBe(TokenStatus::Active)
        ->and(TokenStatus::fromLoose('  Revoked '))->toBe(TokenStatus::Revoked)
        ->and(TokenStatus::tryFromLoose('REVOKED'))->toBe(TokenStatus::Revoked)
        ->and(TokenStatus::tryFromLoose(null))->toBeNull()
        ->and(TokenStatus::tryFromLoose('   '))->toBeNull()
        ->and(TokenStatus::tryFromLoose('basura'))->toBeNull();
});

it('lanza ValueError ante un estado de token inexistente', function (): void {
    expect(fn () => TokenStatus::fromLoose('expired'))->toThrow(ValueError::class);
});

it('resuelve y etiqueta cada estado de usuario', function (): void {
    expect(UserStatus::from('active'))->toBe(UserStatus::Active)
        ->and(UserStatus::from('suspended'))->toBe(UserStatus::Suspended)
        ->and(UserStatus::from('invited'))->toBe(UserStatus::Invited)
        ->and(UserStatus::Active->label())->toBe('Active')
        ->and(UserStatus::Suspended->label())->toBe('Suspended')
        ->and(UserStatus::Invited->label())->toBe('Invited');
});

it('acepta el estado de usuario en cualquier caja (case-insensitive)', function (): void {
    expect(UserStatus::fromLoose('SUSPENDED'))->toBe(UserStatus::Suspended)
        ->and(UserStatus::fromLoose(' Invited '))->toBe(UserStatus::Invited)
        ->and(UserStatus::tryFromLoose('active'))->toBe(UserStatus::Active)
        ->and(UserStatus::tryFromLoose(null))->toBeNull()
        ->and(UserStatus::tryFromLoose('fantasma'))->toBeNull();
});

it('expone exactamente los estados de usuario esperados', function (): void {
    $values = array_map(fn (UserStatus $s): string => $s->value, UserStatus::cases());

    expect($values)->toBe(['active', 'suspended', 'invited']);
});
