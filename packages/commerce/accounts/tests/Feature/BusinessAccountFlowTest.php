<?php

declare(strict_types=1);

use Commerce\Accounts\Application\Command\RegisterAccount\RegisterAccount;
use Commerce\Accounts\Application\Command\SetBusinessTerms\SetBusinessTerms;
use Commerce\Accounts\Application\Query\GetAccount\GetAccount;
use Commerce\Accounts\Application\Query\ListAccounts\ListAccounts;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Circuito de cuenta B2B contra PostgreSQL real (logistics_test, RefreshDatabase): registrar una empresa,
 * fijarle condiciones comerciales y consultarla. Atraviesa CommandBus → SetBusinessTermsHandler → agregado
 * → mapper → columnas aditivas → QueryBus → ReadModel enriquecido (is_business + business_terms).
 */
beforeEach(function (): void {
    $this->commands = app(CommandBus::class);
    $this->queries = app(QueryBus::class);
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('registra una empresa, le fija condiciones B2B y las consulta', function (): void {
    $this->commands->dispatch(new RegisterAccount('company', Uuid::generate()->value, 'Dismac SRL', '1023456789'));

    $companies = $this->queries->ask(new ListAccounts('company'));
    expect($companies)->toHaveCount(1);
    $accountId = $companies[0]->id;

    $this->commands->dispatch(new SetBusinessTerms($accountId, 'corporate', 'net_30', 'own_fleet'));

    $view = $this->queries->ask(new GetAccount($accountId));
    expect($view)->not->toBeNull()
        ->and($view->isBusiness)->toBeTrue()
        ->and($view->businessTerms)->toBe([
            'segment' => 'corporate',
            'payment_term' => 'net_30',
            'default_transport_mode' => 'own_fleet',
        ]);
});

it('actualiza las condiciones B2B vigentes', function (): void {
    $this->commands->dispatch(new RegisterAccount('company', Uuid::generate()->value, 'Mayorista Sur', '9988776655'));
    $accountId = $this->queries->ask(new ListAccounts('company'))[0]->id;

    $this->commands->dispatch(new SetBusinessTerms($accountId, 'wholesale', 'prepaid', 'customer_pickup_own_vehicle'));
    $this->commands->dispatch(new SetBusinessTerms($accountId, 'corporate', 'net_60', 'third_party'));

    $view = $this->queries->ask(new GetAccount($accountId));
    expect($view->businessTerms['segment'])->toBe('corporate')
        ->and($view->businessTerms['default_transport_mode'])->toBe('third_party');
});

it('fijar condiciones B2B sobre una cuenta B2C (persona) falla', function (): void {
    $this->commands->dispatch(new RegisterAccount('person', Uuid::generate()->value, 'Juan Pérez'));
    $accountId = $this->queries->ask(new ListAccounts('person'))[0]->id;

    // `Throwable` debe ir COMPLETAMENTE calificado: en el contexto que Pest evalúa, un `Throwable::class`
    // a secas no resuelve a la interfaz global y `toThrow` degrada a comparar el MENSAJE (y falla aunque la
    // excepción sí se lance). El agregado rechaza condiciones B2B sobre una cuenta B2C.
    expect(fn () => $this->commands->dispatch(new SetBusinessTerms($accountId, 'corporate', 'net_30', 'own_fleet')))
        ->toThrow(\Throwable::class);
});

it('una cuenta B2C expone is_business false y sin condiciones', function (): void {
    $this->commands->dispatch(new RegisterAccount('person', Uuid::generate()->value, 'Ana López'));
    $accountId = $this->queries->ask(new ListAccounts('person'))[0]->id;

    $view = $this->queries->ask(new GetAccount($accountId));
    expect($view->isBusiness)->toBeFalse()
        ->and($view->businessTerms)->toBeNull();
});
