<?php

declare(strict_types=1);

use Commerce\Accounts\Domain\Event\BusinessTermsSet;
use Commerce\Accounts\Domain\Exception\AccountsException;
use Commerce\Accounts\Domain\Model\Account;
use Commerce\Accounts\Domain\ValueObject\AccountId;
use Commerce\Accounts\Domain\ValueObject\AccountType;
use Commerce\Accounts\Domain\ValueObject\BusinessTerms;
use Commerce\Accounts\Domain\ValueObject\TransportMode;
use Logistics\Shared\Domain\ValueObject\Uuid;

function accountsRegisterCompany(): Account
{
    return Account::register(
        AccountId::generate(),
        AccountType::Company,
        Uuid::generate(),
        'Dismac SRL',
        '1023456789',
    );
}

it('una cuenta recién registrada no tiene condiciones B2B', function (): void {
    $company = accountsRegisterCompany();

    expect($company->businessTerms())->toBeNull()
        ->and($company->isBusiness())->toBeTrue();
});

it('setBusinessTerms fija las condiciones y graba BusinessTermsSet', function (): void {
    $company = accountsRegisterCompany();
    $company->releaseEvents(); // descarta el AccountRegistered del alta

    $company->setBusinessTerms(BusinessTerms::of('corporate', 'net_30', 'own_fleet'));

    expect($company->businessTerms())->not->toBeNull()
        ->and($company->businessTerms()->defaultTransportMode)->toBe(TransportMode::OwnFleet);

    $events = $company->releaseEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(BusinessTermsSet::class);
    expect($events[0]->payload())->toBe([
        'segment' => 'corporate',
        'payment_term' => 'net_30',
        'default_transport_mode' => 'own_fleet',
    ]);
});

it('setBusinessTerms sobre una cuenta B2C (persona) falla', function (): void {
    $person = Account::register(AccountId::generate(), AccountType::Person, Uuid::generate(), 'Juan Pérez');

    expect(fn () => $person->setBusinessTerms(BusinessTerms::of('corporate', 'net_30', 'own_fleet')))
        ->toThrow(AccountsException::class);
    expect($person->isBusiness())->toBeFalse();
});

it('setBusinessTerms reemplaza las condiciones vigentes', function (): void {
    $company = accountsRegisterCompany();
    $company->setBusinessTerms(BusinessTerms::of('corporate', 'net_30', 'own_fleet'));
    $company->setBusinessTerms(BusinessTerms::of('wholesale', 'prepaid', 'customer_pickup_own_vehicle'));

    expect($company->businessTerms()->toArray())->toBe([
        'segment' => 'wholesale',
        'payment_term' => 'prepaid',
        'default_transport_mode' => 'customer_pickup_own_vehicle',
    ]);
});
