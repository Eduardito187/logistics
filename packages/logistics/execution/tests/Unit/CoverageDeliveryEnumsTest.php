<?php

declare(strict_types=1);

use Logistics\Execution\Domain\ValueObject\DeliveryIssueType;
use Logistics\Execution\Domain\ValueObject\DeliveryStatus;
use Logistics\Execution\Domain\ValueObject\FailureResolution;

/**
 * Cobertura pura de los enums de valor del dominio de Ejecución: casos, fábricas case-insensitive
 * (del trait CaseInsensitiveEnum), labels y métodos de negocio. Sin BD ni Laravel.
 */

// ── DeliveryStatus ──────────────────────────────────────────────────────────

it('expone todos los estados de entrega con su backing value canónico', function (): void {
    expect(DeliveryStatus::Pending->value)->toBe('PENDING')
        ->and(DeliveryStatus::Prepared->value)->toBe('PREPARED')
        ->and(DeliveryStatus::Loaded->value)->toBe('LOADED')
        ->and(DeliveryStatus::InTransit->value)->toBe('IN_TRANSIT')
        ->and(DeliveryStatus::PartiallyDelivered->value)->toBe('PARTIALLY_DELIVERED')
        ->and(DeliveryStatus::Delivered->value)->toBe('DELIVERED')
        ->and(DeliveryStatus::Failed->value)->toBe('FAILED')
        ->and(DeliveryStatus::cases())->toHaveCount(7);
});

it('solo la entrega parcial admite otra prueba de entrega', function (): void {
    expect(DeliveryStatus::PartiallyDelivered->allowsAnotherPod())->toBeTrue();

    foreach (DeliveryStatus::cases() as $status) {
        if ($status !== DeliveryStatus::PartiallyDelivered) {
            expect($status->allowsAnotherPod())->toBeFalse();
        }
    }
});

it('resuelve el estado de entrega ignorando la caja', function (): void {
    expect(DeliveryStatus::fromLoose('delivered'))->toBe(DeliveryStatus::Delivered)
        ->and(DeliveryStatus::fromLoose('  In_Transit '))->toBe(DeliveryStatus::InTransit)
        ->and(DeliveryStatus::tryFromLoose('failed'))->toBe(DeliveryStatus::Failed)
        ->and(DeliveryStatus::tryFromLoose('no-existe'))->toBeNull()
        ->and(DeliveryStatus::tryFromLoose(null))->toBeNull();
});

it('falla al resolver un estado de entrega inexistente', function (): void {
    DeliveryStatus::fromLoose('NOPE');
})->throws(ValueError::class);

// ── DeliveryIssueType ─────────────────────────────────────────────────────────

it('expone los tipos de inconveniente con su backing value', function (): void {
    expect(DeliveryIssueType::Delay->value)->toBe('DELAY')
        ->and(DeliveryIssueType::Access->value)->toBe('ACCESS')
        ->and(DeliveryIssueType::CustomerRequest->value)->toBe('CUSTOMER_REQUEST')
        ->and(DeliveryIssueType::AddressUnclear->value)->toBe('ADDRESS_UNCLEAR')
        ->and(DeliveryIssueType::Other->value)->toBe('OTHER')
        ->and(DeliveryIssueType::cases())->toHaveCount(5);
});

it('da una etiqueta en inglés para cada tipo de inconveniente', function (): void {
    expect(DeliveryIssueType::Delay->label())->toBe('Delay')
        ->and(DeliveryIssueType::Access->label())->toBe('Access blocked')
        ->and(DeliveryIssueType::CustomerRequest->label())->toBe('Customer request')
        ->and(DeliveryIssueType::AddressUnclear->label())->toBe('Address unclear')
        ->and(DeliveryIssueType::Other->label())->toBe('Other');

    // Toda etiqueta es no vacía (recorrido exhaustivo del match).
    foreach (DeliveryIssueType::cases() as $type) {
        expect($type->label())->not->toBe('');
    }
});

it('resuelve el tipo de inconveniente ignorando la caja', function (): void {
    expect(DeliveryIssueType::fromLoose('delay'))->toBe(DeliveryIssueType::Delay)
        ->and(DeliveryIssueType::tryFromLoose('customer_request'))->toBe(DeliveryIssueType::CustomerRequest)
        ->and(DeliveryIssueType::tryFromLoose('otro'))->toBeNull();
});

// ── FailureResolution ──────────────────────────────────────────────────────────

it('expone las resoluciones de fallo con su backing value', function (): void {
    expect(FailureResolution::Rescheduled->value)->toBe('RESCHEDULED')
        ->and(FailureResolution::RetryToday->value)->toBe('RETRY_TODAY')
        ->and(FailureResolution::ReturnToWarehouse->value)->toBe('RETURN_TO_WAREHOUSE')
        ->and(FailureResolution::cases())->toHaveCount(3);
});

it('lista los valores de resolución de fallo', function (): void {
    expect(FailureResolution::values())
        ->toBe(['RESCHEDULED', 'RETRY_TODAY', 'RETURN_TO_WAREHOUSE']);
});

it('resuelve la resolución de fallo ignorando la caja', function (): void {
    expect(FailureResolution::fromLoose('rescheduled'))->toBe(FailureResolution::Rescheduled)
        ->and(FailureResolution::tryFromLoose('RETRY_TODAY'))->toBe(FailureResolution::RetryToday)
        ->and(FailureResolution::tryFromLoose('  return_to_warehouse '))->toBe(FailureResolution::ReturnToWarehouse)
        ->and(FailureResolution::tryFromLoose(''))->toBeNull();
});
