<?php

declare(strict_types=1);

use Logistics\Fleet\Domain\ValueObject\FleetDocumentType;

/**
 * Clasificación de documentos de flota: enum string-backed case-insensitive con etiquetas en inglés.
 */
it('tiene los ocho tipos conocidos', function (): void {
    expect(FleetDocumentType::cases())->toBe([
        FleetDocumentType::NationalId,
        FleetDocumentType::DriverLicense,
        FleetDocumentType::HealthCard,
        FleetDocumentType::CriminalRecord,
        FleetDocumentType::Photo,
        FleetDocumentType::TechnicalInspection,
        FleetDocumentType::Soat,
        FleetDocumentType::Other,
    ]);
});

it('mapea cada caso a su backing value', function (FleetDocumentType $type, string $value): void {
    expect($type->value)->toBe($value);
})->with([
    [FleetDocumentType::NationalId, 'national_id'],
    [FleetDocumentType::DriverLicense, 'driver_license'],
    [FleetDocumentType::HealthCard, 'health_card'],
    [FleetDocumentType::CriminalRecord, 'criminal_record'],
    [FleetDocumentType::Photo, 'photo'],
    [FleetDocumentType::TechnicalInspection, 'technical_inspection'],
    [FleetDocumentType::Soat, 'soat'],
    [FleetDocumentType::Other, 'other'],
]);

it('expone una etiqueta en inglés por caso', function (FleetDocumentType $type, string $label): void {
    expect($type->label())->toBe($label);
})->with([
    [FleetDocumentType::NationalId, 'National ID'],
    [FleetDocumentType::DriverLicense, 'Driver license'],
    [FleetDocumentType::HealthCard, 'Health card'],
    [FleetDocumentType::CriminalRecord, 'Criminal record'],
    [FleetDocumentType::Photo, 'Photo'],
    [FleetDocumentType::TechnicalInspection, 'Technical inspection'],
    [FleetDocumentType::Soat, 'SOAT insurance'],
    [FleetDocumentType::Other, 'Other'],
]);

it('from y tryFrom validan el backing value exacto', function (): void {
    expect(FleetDocumentType::from('driver_license'))->toBe(FleetDocumentType::DriverLicense)
        ->and(FleetDocumentType::tryFrom('soat'))->toBe(FleetDocumentType::Soat)
        ->and(FleetDocumentType::tryFrom('missing'))->toBeNull();
    expect(fn () => FleetDocumentType::from('missing'))->toThrow(ValueError::class);
});

it('fromLoose ignora la caja y los espacios al borde', function (): void {
    expect(FleetDocumentType::fromLoose('DRIVER_LICENSE'))->toBe(FleetDocumentType::DriverLicense)
        ->and(FleetDocumentType::fromLoose('  Health_Card  '))->toBe(FleetDocumentType::HealthCard);
});

it('fromLoose sigue validando: lanza ValueError ante un valor inexistente', function (): void {
    expect(fn () => FleetDocumentType::fromLoose('passport'))->toThrow(ValueError::class);
});

it('tryFromLoose devuelve null ante null, vacío o inexistente', function (): void {
    expect(FleetDocumentType::tryFromLoose(null))->toBeNull()
        ->and(FleetDocumentType::tryFromLoose('   '))->toBeNull()
        ->and(FleetDocumentType::tryFromLoose('passport'))->toBeNull()
        ->and(FleetDocumentType::tryFromLoose('photo'))->toBe(FleetDocumentType::Photo);
});
