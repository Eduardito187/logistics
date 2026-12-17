<?php

declare(strict_types=1);

use Logistics\Execution\Domain\Exception\ExecutionException;
use Logistics\Execution\Domain\ValueObject\ArrivalSource;
use Logistics\Execution\Domain\ValueObject\EvidenceKind;
use Logistics\Execution\Domain\ValueObject\EvidenceValidationStatus;
use Logistics\Execution\Domain\ValueObject\IncidentSeverity;
use Logistics\Execution\Domain\ValueObject\IncidentType;
use Logistics\Execution\Domain\ValueObject\MissingUnitReason;
use Logistics\Execution\Domain\ValueObject\NodeKind;
use Logistics\Execution\Domain\ValueObject\NodeReceptionStatus;
use Logistics\Execution\Domain\ValueObject\RouteStatus;
use Logistics\Execution\Domain\ValueObject\RouteStopStatus;

/**
 * Cobertura pura de los enums de valor del dominio de Ejecución que no tenían pruebas propias: casos,
 * fábricas (from/fromLoose/fromCode), labels y predicados de negocio. Sin BD ni Laravel. GOTCHA del
 * proyecto: un match() sin default rompe si falta un caso, por eso se recorren TODOS los casos de cada
 * label/predicado.
 */

// ── ArrivalSource ───────────────────────────────────────────────────────────

it('expone los orígenes de llegada a una parada', function (): void {
    expect(ArrivalSource::Geofence->value)->toBe('geofence')
        ->and(ArrivalSource::Manual->value)->toBe('manual')
        ->and(ArrivalSource::cases())->toHaveCount(2);
});

// ── IncidentSeverity ──────────────────────────────────────────────────────────

it('expone la gravedad del incidente con su label en inglés (recorrido exhaustivo)', function (): void {
    expect(IncidentSeverity::Minor->value)->toBe('MINOR')
        ->and(IncidentSeverity::Major->value)->toBe('MAJOR')
        ->and(IncidentSeverity::Minor->label())->toBe('Minor')
        ->and(IncidentSeverity::Major->label())->toBe('Major');

    foreach (IncidentSeverity::cases() as $severity) {
        expect($severity->label())->not->toBe('');
    }
});

// ── IncidentType ──────────────────────────────────────────────────────────────

it('expone el tipo de incidente con su label y resuelve ignorando la caja', function (): void {
    expect(IncidentType::Breakdown->value)->toBe('BREAKDOWN')
        ->and(IncidentType::Accident->value)->toBe('ACCIDENT')
        ->and(IncidentType::Breakdown->label())->toBe('Breakdown')
        ->and(IncidentType::Accident->label())->toBe('Accident')
        ->and(IncidentType::fromLoose('breakdown'))->toBe(IncidentType::Breakdown)
        ->and(IncidentType::tryFromLoose('accident'))->toBe(IncidentType::Accident)
        ->and(IncidentType::tryFromLoose('nope'))->toBeNull();

    foreach (IncidentType::cases() as $type) {
        expect($type->label())->not->toBe('');
    }
});

// ── MissingUnitReason ──────────────────────────────────────────────────────────

it('expone los motivos de faltante y lista sus valores para el contrato', function (): void {
    expect(MissingUnitReason::NotArrived->value)->toBe('not_arrived')
        ->and(MissingUnitReason::Damaged->value)->toBe('damaged')
        ->and(MissingUnitReason::WrongStore->value)->toBe('wrong_store')
        ->and(MissingUnitReason::Other->value)->toBe('other')
        ->and(MissingUnitReason::values())->toBe(['not_arrived', 'damaged', 'wrong_store', 'other']);
});

// ── NodeReceptionStatus ────────────────────────────────────────────────────────

it('expone el estado de la recepción en nodo y resuelve ignorando la caja', function (): void {
    expect(NodeReceptionStatus::Open->value)->toBe('OPEN')
        ->and(NodeReceptionStatus::Reconciled->value)->toBe('RECONCILED')
        ->and(NodeReceptionStatus::fromLoose('open'))->toBe(NodeReceptionStatus::Open)
        ->and(NodeReceptionStatus::tryFromLoose('reconciled'))->toBe(NodeReceptionStatus::Reconciled)
        ->and(NodeReceptionStatus::tryFromLoose('otro'))->toBeNull();
});

// ── EvidenceValidationStatus ────────────────────────────────────────────────────

it('resuelve el estado de validación desde su código con respaldo a pendiente', function (): void {
    expect(EvidenceValidationStatus::cases())->toHaveCount(4)
        ->and(EvidenceValidationStatus::fromCode('ok'))->toBe(EvidenceValidationStatus::Ok)
        ->and(EvidenceValidationStatus::fromCode('MISMATCH'))->toBe(EvidenceValidationStatus::Mismatch)
        ->and(EvidenceValidationStatus::fromCode('review'))->toBe(EvidenceValidationStatus::Review)
        // Desconocido o null → pending (respaldo seguro).
        ->and(EvidenceValidationStatus::fromCode('no-existe'))->toBe(EvidenceValidationStatus::Pending)
        ->and(EvidenceValidationStatus::fromCode(null))->toBe(EvidenceValidationStatus::Pending);
});

// ── EvidenceKind ────────────────────────────────────────────────────────────────

it('resuelve el tipo de evidencia desde su código con respaldo a prueba de entrega', function (): void {
    expect(EvidenceKind::ProofOfDelivery->value)->toBe('pod')
        ->and(EvidenceKind::Damage->value)->toBe('damage')
        ->and(EvidenceKind::Signature->value)->toBe('signature')
        ->and(EvidenceKind::IdDocument->value)->toBe('id_document')
        ->and(EvidenceKind::fromCode('signature'))->toBe(EvidenceKind::Signature)
        ->and(EvidenceKind::fromCode('ID_DOCUMENT'))->toBe(EvidenceKind::IdDocument)
        // Desconocido, vacío o null → prueba de entrega (default de la subida de fotos).
        ->and(EvidenceKind::fromCode('otro'))->toBe(EvidenceKind::ProofOfDelivery)
        ->and(EvidenceKind::fromCode(null))->toBe(EvidenceKind::ProofOfDelivery);
});

// ── NodeKind ──────────────────────────────────────────────────────────────────

it('resuelve el tipo de nodo desde un código libre y lanza ante uno desconocido', function (): void {
    expect(NodeKind::Cd->value)->toBe('CD')
        ->and(NodeKind::Store->value)->toBe('STORE')
        ->and(NodeKind::fromCode('cd'))->toBe(NodeKind::Cd)
        ->and(NodeKind::fromCode('store'))->toBe(NodeKind::Store);
});

it('falla al resolver un tipo de nodo desconocido', function (): void {
    NodeKind::fromCode('AIRPORT');
})->throws(ExecutionException::class);

// ── RouteStatus ─────────────────────────────────────────────────────────────────

it('marca como cerradas solo Completed y ClosedWithExceptions', function (): void {
    expect(RouteStatus::cases())->toHaveCount(5)
        ->and(RouteStatus::Completed->isClosed())->toBeTrue()
        ->and(RouteStatus::ClosedWithExceptions->isClosed())->toBeTrue()
        ->and(RouteStatus::Planned->isClosed())->toBeFalse()
        ->and(RouteStatus::InProgress->isClosed())->toBeFalse()
        // Suspendida NO es terminal: la ruta sigue bloqueada esa jornada.
        ->and(RouteStatus::Suspended->isClosed())->toBeFalse();
});

// ── RouteStopStatus ──────────────────────────────────────────────────────────────

it('clasifica las paradas por terminal y por necesidad de atención', function (): void {
    expect(RouteStopStatus::cases())->toHaveCount(5)
        // Terminal = no Pending ni Skipped.
        ->and(RouteStopStatus::Completed->isTerminal())->toBeTrue()
        ->and(RouteStopStatus::Failed->isTerminal())->toBeTrue()
        ->and(RouteStopStatus::Rescheduled->isTerminal())->toBeTrue()
        ->and(RouteStopStatus::Pending->isTerminal())->toBeFalse()
        ->and(RouteStopStatus::Skipped->isTerminal())->toBeFalse()
        // Necesitan atención = Pending o Skipped (ambas siguen en la ruta).
        ->and(RouteStopStatus::Pending->needsAttention())->toBeTrue()
        ->and(RouteStopStatus::Skipped->needsAttention())->toBeTrue()
        ->and(RouteStopStatus::Completed->needsAttention())->toBeFalse()
        ->and(RouteStopStatus::Failed->needsAttention())->toBeFalse()
        ->and(RouteStopStatus::Rescheduled->needsAttention())->toBeFalse();
});
