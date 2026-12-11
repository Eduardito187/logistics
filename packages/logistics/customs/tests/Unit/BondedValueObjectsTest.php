<?php

declare(strict_types=1);

use Logistics\Customs\Domain\Exception\CustomsException;
use Logistics\Customs\Domain\ValueObject\BondedEntryStatus;
use Logistics\Customs\Domain\ValueObject\BondedLine;
use Logistics\Customs\Domain\ValueObject\CustomsDocument;
use Logistics\Customs\Domain\ValueObject\CustomsDocumentType;

it('normaliza el SKU de una línea (upper/trim) y hace round-trip', function (): void {
    $line = BondedLine::of('  dis-tv-55 ', 10, 123450);

    expect($line->sku)->toBe('DIS-TV-55')
        ->and($line->toArray())->toBe([
            'sku' => 'DIS-TV-55',
            'quantity' => 10,
            'unit_cost_cents' => 123450,
            'weight_grams' => null,
        ]);

    expect(BondedLine::fromArray($line->toArray())->toArray())->toBe($line->toArray());

    // El peso es opcional y hace round-trip cuando se declara (habilita prorrateo por peso).
    $weighed = BondedLine::of('SKU-1', 2, 1000, 5000);
    expect($weighed->weightGrams)->toBe(5000)
        ->and(BondedLine::fromArray($weighed->toArray())->weightGrams)->toBe(5000);
});

it('rechaza una línea con cantidad no positiva o costo negativo', function (): void {
    expect(fn () => BondedLine::of('SKU', 0, 100))->toThrow(CustomsException::class);
    expect(fn () => BondedLine::of('SKU', 1, -1))->toThrow(CustomsException::class);
});

it('construye un documento aduanero y hace round-trip', function (): void {
    $doc = CustomsDocument::of(CustomsDocumentType::Dui, 'DUI-1', '2026-11-01');

    expect($doc->toArray())->toBe(['type' => 'dui', 'reference' => 'DUI-1', 'issued_at' => '2026-11-01']);
    expect(CustomsDocument::fromArray($doc->toArray())->toArray())->toBe($doc->toArray());

    $noDate = CustomsDocument::of(CustomsDocumentType::Manifiesto, 'MAN-1');
    expect($noDate->issuedAt)->toBeNull()
        ->and($noDate->toArray()['issued_at'])->toBeNull();
});

it('rechaza un documento sin referencia', function (): void {
    expect(fn () => CustomsDocument::of(CustomsDocumentType::Other, '  '))->toThrow(CustomsException::class);
});

it('resuelve los enums por caja insensible y da labels en inglés', function (): void {
    expect(BondedEntryStatus::fromLoose('IN_BOND'))->toBe(BondedEntryStatus::InBond)
        ->and(BondedEntryStatus::InBond->label())->toBe('In bond')
        ->and(BondedEntryStatus::Nationalized->label())->toBe('Nationalized')
        ->and(BondedEntryStatus::Cancelled->label())->toBe('Cancelled');

    expect(CustomsDocumentType::fromLoose('DUI'))->toBe(CustomsDocumentType::Dui)
        ->and(CustomsDocumentType::Dui->label())->toBe('Import declaration (DUI)')
        ->and(CustomsDocumentType::Poliza->label())->toBe('Import policy')
        ->and(CustomsDocumentType::Manifiesto->label())->toBe('Cargo manifest')
        ->and(CustomsDocumentType::Other->label())->toBe('Other');
});
