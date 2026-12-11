<?php

declare(strict_types=1);

use Logistics\Customs\Domain\Event\BondedEntryCancelled;
use Logistics\Customs\Domain\Event\BondedEntryRegistered;
use Logistics\Customs\Domain\Event\CustomsDocumentAttached;
use Logistics\Customs\Domain\Event\GoodsNationalized;
use Logistics\Customs\Domain\Exception\CustomsException;
use Logistics\Customs\Domain\Model\BondedEntry;
use Logistics\Customs\Domain\Service\ImportLandedCostCalculator;
use Logistics\Customs\Domain\ValueObject\BondedEntryId;
use Logistics\Customs\Domain\ValueObject\BondedEntryStatus;
use Logistics\Customs\Domain\ValueObject\BondedLine;
use Logistics\Customs\Domain\ValueObject\CustomsDocument;
use Logistics\Customs\Domain\ValueObject\CustomsDocumentType;
use Logistics\Customs\Domain\ValueObject\ImportCharges;
use Logistics\Customs\Domain\ValueObject\TaxRate;

// Almacén destino reutilizado en el archivo (prefijo único para no colisionar con otros tests).
const BONDED_ENTRY_WAREHOUSE_ID = '01935000-0000-7000-8000-0000000cb0d0';

function customsEntry(?array $lines = null, array $documents = []): BondedEntry
{
    return BondedEntry::register(
        BondedEntryId::generate(),
        'BOND-000123',
        '01935000-0000-7000-8000-0000000cb001',
        BONDED_ENTRY_WAREHOUSE_ID,
        'BOB',
        new DateTimeImmutable('2026-12-31'),
        $lines ?? [BondedLine::of('DIS-TV-55', 10, 123450)],
        null,
        null,
        'CIF',
        $documents,
    );
}

it('registra una entrada en depósito (in_bond) y graba el evento', function (): void {
    $entry = customsEntry();

    expect($entry->status())->toBe(BondedEntryStatus::InBond);

    $events = $entry->releaseEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(BondedEntryRegistered::class);
});

it('adjunta un documento aduanero solo mientras está en depósito', function (): void {
    $entry = customsEntry();
    $entry->releaseEvents();

    $entry->attachDocument(CustomsDocument::of(CustomsDocumentType::Dui, 'DUI-2026-114477', '2026-11-01'));

    $events = $entry->releaseEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(CustomsDocumentAttached::class);
});

it('nacionaliza (in_bond → nationalized) y emite el PIN con el payload EXACTO', function (): void {
    $entry = customsEntry([BondedLine::of('DIS-TV-55', 10, 123450)]);
    $entry->releaseEvents();

    $entry->nationalize();

    expect($entry->status())->toBe(BondedEntryStatus::Nationalized);

    $events = $entry->releaseEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(GoodsNationalized::class);

    /** @var GoodsNationalized $event */
    $event = $events[0];
    expect($event->eventName())->toBe('customs.goods_nationalized');
    expect($event->payload())->toBe([
        'bonded_entry_id' => $entry->id()->toString(),
        'reference' => 'BOND-000123',
        'warehouse_id' => BONDED_ENTRY_WAREHOUSE_ID,
        'fulfillment_mode' => 'owned',
        'owner_party_id' => null,
        'currency' => 'BOB',
        'goods_receipt_ref' => 'BOND-000123',
        // Sin OC de importación ni costeo (nacionalización directa): claves ADITIVAS en su valor neutro.
        'purchase_order_id' => null,
        'lines' => [
            ['sku' => 'DIS-TV-55', 'accepted' => 10, 'unit_cost_cents' => 123450, 'expires_at' => null],
        ],
        'cost_totals' => [],
    ]);
});

it('nacionaliza con costeo: propaga el landed cost como unit_cost_cents y enriquece el payload', function (): void {
    $entry = BondedEntry::register(
        BondedEntryId::generate(),
        'BOND-000900',
        '01935000-0000-7000-8000-0000000cb001',
        BONDED_ENTRY_WAREHOUSE_ID,
        'BOB',
        new DateTimeImmutable('2026-12-31'),
        [BondedLine::of('DIS-TV-55', 2, 10000)],
        null,
        'PO-000900',
        'CIF',
        [],
        ImportCharges::of(freightCents: 2000),
        '01999000-0000-7000-8000-0000000c0900',
    );
    $entry->releaseEvents();

    $costing = (new ImportLandedCostCalculator)->calculate(
        $entry->lines(),
        $entry->charges(),
        TaxRate::of(0.10, 0.0, 0.1494),
    );

    $entry->nationalize(null, $costing);

    /** @var GoodsNationalized $event */
    $event = $entry->releaseEvents()[0];
    $payload = $event->payload();
    $line = $payload['lines'][0];

    // CIF = 20000 + 2000 flete = 22000 ; GA 2200 ; IVA no capitalizado → landed 24200 ; unitario 12100.
    expect($line['unit_cost_cents'])->toBe(12100)
        ->and($line['accepted'])->toBe(2)
        ->and($line['cif_cents'])->toBe(22000)
        ->and($line['ga_cents'])->toBe(2200)
        ->and($line['landed_total_cents'])->toBe(24200)
        ->and($payload['purchase_order_id'])->toBe('01999000-0000-7000-8000-0000000c0900')
        ->and($payload['cost_totals']['landed_total_cents'])->toBe(24200);
});

it('nacionaliza con override de almacén destino', function (): void {
    $entry = customsEntry();
    $entry->releaseEvents();

    $entry->nationalize('01935000-0000-7000-8000-0000000cbeee');

    /** @var GoodsNationalized $event */
    $event = $entry->releaseEvents()[0];
    expect($event->payload()['warehouse_id'])->toBe('01935000-0000-7000-8000-0000000cbeee');
});

it('anula (in_bond → cancelled) con motivo', function (): void {
    $entry = customsEntry();
    $entry->releaseEvents();

    $entry->cancel('Documentación observada por aduana');

    expect($entry->status())->toBe(BondedEntryStatus::Cancelled);
    $events = $entry->releaseEvents();
    expect($events[0])->toBeInstanceOf(BondedEntryCancelled::class);
});

it('no permite nacionalizar dos veces (transición inválida)', function (): void {
    $entry = customsEntry();
    $entry->nationalize();

    expect(fn () => $entry->nationalize())->toThrow(CustomsException::class);
});

it('no permite anular una entrada ya nacionalizada', function (): void {
    $entry = customsEntry();
    $entry->nationalize();

    expect(fn () => $entry->cancel('tarde'))->toThrow(CustomsException::class);
});

it('rechaza una entrada sin líneas', function (): void {
    expect(fn () => customsEntry([]))->toThrow(CustomsException::class);
});
