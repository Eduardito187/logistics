<?php

declare(strict_types=1);

use Logistics\Treasury\Domain\Event\CashCollectionRecorded;
use Logistics\Treasury\Domain\Event\CashSessionReconciled;
use Logistics\Treasury\Domain\Exception\TreasuryException;
use Logistics\Treasury\Domain\Model\CashSession;
use Logistics\Treasury\Domain\ValueObject\CashSessionId;
use Logistics\Treasury\Domain\ValueObject\CashSessionStatus;
use Logistics\Treasury\Domain\ValueObject\Money;
use Logistics\Treasury\Domain\ValueObject\PaymentMethod;

/**
 * Dominio puro de la sesión de caja (COD): acumulación, idempotencia por entrega, cálculo de la diferencia
 * y guardas de estado. Sin Laravel.
 */
function treasuryOpenSession(): CashSession
{
    return CashSession::openFor(
        CashSessionId::generate(),
        '9001',
        '2026-12-04',
        'BOB',
    );
}

it('abre una caja vacía, abierta y con total cero', function (): void {
    $session = treasuryOpenSession();

    expect($session->status())->toBe(CashSessionStatus::Open)
        ->and($session->collectedTotal()->cents)->toBe(0)
        ->and($session->collectedTotal()->currency)->toBe('BOB')
        ->and($session->entries())->toBe([])
        ->and($session->actorId())->toBe('9001')
        ->and($session->sessionDate())->toBe('2026-12-04');
});

it('acumula los cobros y agrega una línea por entrega', function (): void {
    $session = treasuryOpenSession();

    $a = $session->recordCollection('del-1', 'shp-1', PaymentMethod::Cash, Money::of(120000, 'BOB'), new DateTimeImmutable);
    $b = $session->recordCollection('del-2', 'shp-2', PaymentMethod::Qr, Money::of(65000, 'BOB'), new DateTimeImmutable);

    expect($a)->toBeTrue()
        ->and($b)->toBeTrue()
        ->and($session->collectedTotal()->cents)->toBe(185000)
        ->and($session->entries())->toHaveCount(2);
});

it('es idempotente por delivery_id: el cobro repetido es un no-op', function (): void {
    $session = treasuryOpenSession();

    $first = $session->recordCollection('del-1', 'shp-1', PaymentMethod::Cash, Money::of(120000, 'BOB'), new DateTimeImmutable);
    $again = $session->recordCollection('del-1', 'shp-1', PaymentMethod::Cash, Money::of(120000, 'BOB'), new DateTimeImmutable);

    expect($first)->toBeTrue()
        ->and($again)->toBeFalse()
        ->and($session->collectedTotal()->cents)->toBe(120000)
        ->and($session->entries())->toHaveCount(1);
});

it('graba un evento CashCollectionRecorded por cada cobro nuevo', function (): void {
    $session = treasuryOpenSession();
    $session->recordCollection('del-1', 'shp-1', PaymentMethod::Cash, Money::of(120000, 'BOB'), new DateTimeImmutable);

    $events = $session->releaseEvents();

    // CashSessionOpened + CashCollectionRecorded.
    expect($events)->toHaveCount(2)
        ->and($events[1])->toBeInstanceOf(CashCollectionRecorded::class);
});

it('concilia calculando variance = declarado - cobrado (faltante negativo)', function (): void {
    $session = treasuryOpenSession();
    $session->recordCollection('del-1', null, PaymentMethod::Cash, Money::of(120000, 'BOB'), new DateTimeImmutable);
    $session->releaseEvents();

    $session->reconcile(119500, 'office');

    expect($session->status())->toBe(CashSessionStatus::Reconciled)
        ->and($session->declaredCents())->toBe(119500)
        ->and($session->varianceCents())->toBe(-500)
        ->and($session->reconciledBy())->toBe('office')
        ->and($session->reconciledAt())->not->toBeNull();

    $events = $session->releaseEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(CashSessionReconciled::class);
});

it('calcula variance cero cuando lo declarado cuadra con lo cobrado', function (): void {
    $session = treasuryOpenSession();
    $session->recordCollection('del-1', null, PaymentMethod::Cash, Money::of(120000, 'BOB'), new DateTimeImmutable);

    $session->reconcile(120000, 'office');

    expect($session->varianceCents())->toBe(0);
});

it('no permite registrar un cobro en una caja ya conciliada', function (): void {
    $session = treasuryOpenSession();
    $session->reconcile(0, 'office');

    expect(fn () => $session->recordCollection('del-1', null, PaymentMethod::Cash, Money::of(1, 'BOB'), new DateTimeImmutable))
        ->toThrow(TreasuryException::class);
});

it('no permite conciliar dos veces', function (): void {
    $session = treasuryOpenSession();
    $session->reconcile(0, 'office');

    expect(fn () => $session->reconcile(0, 'office'))->toThrow(TreasuryException::class);
});

it('rechaza un efectivo declarado negativo', function (): void {
    $session = treasuryOpenSession();

    expect(fn () => $session->reconcile(-1, 'office'))->toThrow(TreasuryException::class);
});

it('rechaza mezclar monedas distintas en un cobro', function (): void {
    $session = treasuryOpenSession();

    expect(fn () => $session->recordCollection('del-1', null, PaymentMethod::Cash, Money::of(100, 'USD'), new DateTimeImmutable))
        ->toThrow(TreasuryException::class);
});
