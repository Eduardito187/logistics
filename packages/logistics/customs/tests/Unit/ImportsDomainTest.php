<?php

declare(strict_types=1);

use Logistics\Customs\Domain\Event\BondedEntryAbandoned;
use Logistics\Customs\Domain\Event\BondedEntryStatusChanged;
use Logistics\Customs\Domain\Event\GoodsNationalized;
use Logistics\Customs\Domain\Event\ImportDeclarationPresented;
use Logistics\Customs\Domain\Exception\CustomsException;
use Logistics\Customs\Domain\Model\BondedEntry;
use Logistics\Customs\Domain\ValueObject\BondedEntryId;
use Logistics\Customs\Domain\ValueObject\BondedEntryStatus;
use Logistics\Customs\Domain\ValueObject\BondedLine;
use Logistics\Customs\Domain\ValueObject\CustomsRegime;
use Logistics\Customs\Domain\ValueObject\DuiNumber;
use Logistics\Customs\Domain\ValueObject\ExchangeRate;
use Logistics\Customs\Domain\ValueObject\ImportCharges;

// Forma canónica del número de DUI reutilizada en el archivo (prefijo único para no colisionar).
const IMPORTS_DOMAIN_DUI_CANONICAL = '2026-731-C-12345';

/**
 * @param list<BondedLine> $lines
 */
function importsEntry(?array $lines = null, ?ImportCharges $charges = null): BondedEntry
{
    return BondedEntry::register(
        BondedEntryId::generate(),
        'BOND-000500',
        '01935000-0000-7000-8000-0000000cb001',
        '01935000-0000-7000-8000-0000000cb0d0',
        'BOB',
        new DateTimeImmutable('2026-12-31'),
        $lines ?? [BondedLine::of('DIS-TV-55', 10, 100)],
        null,
        null,
        'CIF',
        [],
        $charges,
    );
}

// --- DuiNumber ---------------------------------------------------------------------------------

it('valida y normaliza el número de DUI a su forma canónica', function (): void {
    $dui = DuiNumber::of('2026 731 C 12345');

    expect($dui->value)->toBe(IMPORTS_DOMAIN_DUI_CANONICAL)
        ->and($dui->year)->toBe(2026)
        ->and($dui->customsOfficeCode)->toBe('731')
        ->and($dui->kind)->toBe('C')
        ->and($dui->sequence)->toBe('12345');

    // Round-trip: la forma canónica vuelve a parsear a sí misma.
    expect(DuiNumber::of($dui->value)->value)->toBe(IMPORTS_DOMAIN_DUI_CANONICAL);
});

it('rechaza un número de DUI con formato inválido', function (): void {
    expect(fn () => DuiNumber::of('no-es-una-dui'))->toThrow(CustomsException::class);
    expect(fn () => DuiNumber::of('1899 731 C 1'))->toThrow(CustomsException::class);
});

// --- CustomsRegime -----------------------------------------------------------------------------

it('resuelve el régimen por caja insensible y da plazo + label', function (): void {
    expect(CustomsRegime::fromLoose('BONDED_WAREHOUSE'))->toBe(CustomsRegime::BondedWarehouse)
        ->and(CustomsRegime::TemporaryAdmission->defaultDeadlineDays())->toBe(360)
        ->and(CustomsRegime::BondedWarehouse->label())->toBe('Bonded warehouse')
        ->and(CustomsRegime::tryFromLoose(null))->toBeNull();
});

// --- ExchangeRate ------------------------------------------------------------------------------

it('convierte centavos con el tipo de cambio en micros', function (): void {
    $rate = ExchangeRate::of('USD', 'BOB', 6_960_000); // 6,96 BOB/USD

    expect($rate->convertCents(10000))->toBe(69600)
        ->and($rate->rate())->toBe(6.96)
        ->and(ExchangeRate::fromArray($rate->toArray())->rateMicros)->toBe(6_960_000);

    expect(fn () => ExchangeRate::of('USD', 'BOB', 0))->toThrow(CustomsException::class);
});

// --- Máquina de estados (I-008) ----------------------------------------------------------------

it('recorre el trámite: presenta DUI, aforo, tributos y nacionaliza', function (): void {
    $entry = importsEntry();
    $entry->releaseEvents();

    $entry->presentDeclaration(DuiNumber::of('2026 731 C 12345'), 'Aduana El Alto', CustomsRegime::BondedWarehouse);
    expect($entry->status())->toBe(BondedEntryStatus::DeclarationPresented)
        ->and($entry->duiNumber()?->value)->toBe(IMPORTS_DOMAIN_DUI_CANONICAL)
        ->and($entry->duiReferences())->toBe([IMPORTS_DOMAIN_DUI_CANONICAL])
        ->and($entry->releaseEvents()[0])->toBeInstanceOf(ImportDeclarationPresented::class);

    $entry->markAssessed();
    expect($entry->status())->toBe(BondedEntryStatus::Assessed)
        ->and($entry->releaseEvents()[0])->toBeInstanceOf(BondedEntryStatusChanged::class);

    $entry->markTaxesPaid();
    expect($entry->status())->toBe(BondedEntryStatus::TaxesPaid);
    $entry->releaseEvents();

    $entry->nationalize();
    expect($entry->status())->toBe(BondedEntryStatus::Nationalized)
        ->and($entry->releaseEvents()[0])->toBeInstanceOf(GoodsNationalized::class);
});

it('rechaza transiciones inválidas de la máquina de estados', function (): void {
    $entry = importsEntry();

    // No se puede saltar de in_bond directo a taxes_paid.
    expect(fn () => $entry->markTaxesPaid())->toThrow(CustomsException::class);
});

it('abandona una entrada vencida (terminal) y bloquea nacionalizar luego', function (): void {
    $entry = importsEntry();
    $entry->releaseEvents();

    $entry->abandon('Plazo vencido sin nacionalizar');
    expect($entry->status())->toBe(BondedEntryStatus::Abandoned)
        ->and($entry->releaseEvents()[0])->toBeInstanceOf(BondedEntryAbandoned::class);

    expect(fn () => $entry->nationalize())->toThrow(CustomsException::class);
});

// --- Nacionalización parcial (I-015/I-016) -----------------------------------------------------

it('nacionaliza por partes con saldo pendiente y cierra al agotarlo', function (): void {
    $entry = importsEntry([BondedLine::of('DIS-TV-55', 10, 100)]);
    $entry->releaseEvents();

    $entry->nationalizePartial([['sku' => 'DIS-TV-55', 'accepted' => 4]]);
    expect($entry->status())->toBe(BondedEntryStatus::PartiallyNationalized)
        ->and($entry->remainingForSku('DIS-TV-55'))->toBe(6);

    /** @var GoodsNationalized $event */
    $event = $entry->releaseEvents()[0];
    expect($event->payload()['lines'][0]['accepted'])->toBe(4);

    // Acepta 4 más y rechaza 2 (merma): consume el saldo → nacionalizada total.
    $entry->nationalizePartial([['sku' => 'DIS-TV-55', 'accepted' => 4, 'rejected' => 2]]);
    expect($entry->status())->toBe(BondedEntryStatus::Nationalized)
        ->and($entry->remainingForSku('DIS-TV-55'))->toBe(0)
        ->and($entry->rejectedQuantities())->toBe(['DIS-TV-55' => 2])
        ->and($entry->nationalizedQuantities())->toBe(['DIS-TV-55' => 8]);
});

it('rechaza nacionalizar parcial más allá del saldo', function (): void {
    $entry = importsEntry([BondedLine::of('DIS-TV-55', 5, 100)]);

    expect(fn () => $entry->nationalizePartial([['sku' => 'DIS-TV-55', 'accepted' => 6]]))
        ->toThrow(CustomsException::class);
});

// --- Valoración (I-012) ------------------------------------------------------------------------

it('deriva el CIF de la valoración = FOB + flete + seguro', function (): void {
    $entry = importsEntry(
        [BondedLine::of('DIS-TV-55', 10, 100)],
        ImportCharges::of(freightCents: 2000, insuranceCents: 500),
    );

    $valuation = $entry->customsValuation();
    expect($valuation->fobCents)->toBe(1000)
        ->and($valuation->cifCents)->toBe(3500);
});
