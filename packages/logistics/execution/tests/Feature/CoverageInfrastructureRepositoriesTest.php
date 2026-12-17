<?php

declare(strict_types=1);

use Logistics\Execution\Domain\Model\FailureReason;
use Logistics\Execution\Domain\ValueObject\DeliveryId;
use Logistics\Execution\Domain\ValueObject\DeliveryStatus;
use Logistics\Execution\Domain\ValueObject\FailureReasonCode;
use Logistics\Execution\Domain\ValueObject\FailureReasonId;
use Logistics\Execution\Domain\ValueObject\FailureResolution;
use Logistics\Execution\Infrastructure\Persistence\Eloquent\DeliveryMapper;
use Logistics\Execution\Infrastructure\Persistence\Eloquent\DeliveryRecord;
use Logistics\Execution\Infrastructure\Persistence\Eloquent\EloquentDeliveryRepository;
use Logistics\Execution\Infrastructure\Persistence\Eloquent\EloquentFailureReasonRepository;
use Logistics\Execution\Infrastructure\Persistence\Eloquent\ScanEventRecord;
use Logistics\Execution\Infrastructure\ReadModel\DbFailureReasonCatalog;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Cobertura de la capa Infrastructure de execution (repos Eloquent de escritura, sus mappers y el lector del
 * catálogo de motivos) que estaba a 0%. Cada caso guarda/recupera contra la base real (logistics_test) y
 * asegura que el round-trip por el mapper devuelve los campos idénticos, más el camino "no encontrado".
 */
beforeEach(function (): void {
    if (config('database.default') !== 'pgsql') {
        $this->markTestSkipped('Requiere PostgreSQL (logistics_test).');
    }
});

// --- EloquentDeliveryRepository + DeliveryMapper ---

it('DeliveryRepository recupera la entrega con sus escaneos y hace round-trip al guardar', function (): void {
    $repo = new EloquentDeliveryRepository(new DeliveryMapper, app('db'));

    // Se siembra una entrega entregada (con POD) y un escaneo asociado vía factories.
    $record = DeliveryRecord::factory()->delivered()->create();
    ScanEventRecord::factory()->forDelivery($record->id)->create();

    $id = DeliveryId::fromString($record->id);
    $delivery = $repo->findById($id);

    expect($delivery)->not->toBeNull()
        ->and($delivery->id()->toString())->toBe($record->id)
        ->and($delivery->shipmentId())->toBe($record->shipment_id)
        ->and($delivery->vehicleId())->toBe($record->vehicle_id)
        ->and($delivery->status())->toBe(DeliveryStatus::Delivered)
        ->and($delivery->proofOfDelivery())->not->toBeNull()
        ->and($delivery->scans())->toHaveCount(1);

    // Round-trip: volver a guardar el agregado reconstituido no pierde datos.
    $repo->save($delivery);
    $again = $repo->findById($id);
    expect($again->status())->toBe(DeliveryStatus::Delivered)
        ->and($again->scans())->toHaveCount(1)
        ->and($again->proofOfDelivery()->confirmation)->toBe($delivery->proofOfDelivery()->confirmation);
});

it('DeliveryRepository busca por envío y por vehículo y cuenta por estado', function (): void {
    $repo = new EloquentDeliveryRepository(new DeliveryMapper, app('db'));
    $vehicleId = Uuid::generate()->value;

    $loaded = DeliveryRecord::factory()->create([
        'vehicle_id' => $vehicleId,
        'status' => DeliveryStatus::Loaded->value,
    ]);

    expect($repo->findByShipmentId($loaded->shipment_id))->not->toBeNull()
        ->and($repo->findByShipmentId(Uuid::generate()->value))->toBeNull();

    $onBoard = $repo->findByVehicleId($vehicleId, 10, 0, [DeliveryStatus::Loaded->value]);
    expect($onBoard)->toHaveCount(1)
        ->and($onBoard[0]->id()->toString())->toBe($loaded->id)
        ->and($repo->countByVehicleId($vehicleId, [DeliveryStatus::Loaded->value]))->toBe(1);
});

it('DeliveryRepository devuelve null para un id inexistente', function (): void {
    expect(new EloquentDeliveryRepository(new DeliveryMapper, app('db'))->findById(DeliveryId::generate()))->toBeNull();
});

// --- EloquentFailureReasonRepository + FailureReasonMapper ---

it('FailureReasonRepository guarda y recupera el motivo con sus banderas y resoluciones', function (): void {
    $repo = new EloquentFailureReasonRepository;
    $code = FailureReasonCode::fromString('COV_CUSTOMER_ABSENT');

    $reason = FailureReason::create(
        FailureReasonId::generate(),
        $code,
        'Customer absent',
        true,
        true,
        false,
        null,
        5,
        [FailureResolution::Rescheduled, FailureResolution::RetryToday],
        FailureResolution::Rescheduled,
    );
    $repo->save($reason);

    $found = $repo->findByCode($code);

    expect($found)->not->toBeNull()
        ->and($found->code()->value)->toBe('COV_CUSTOMER_ABSENT')
        ->and($found->label())->toBe('Customer absent')
        ->and($found->isActive())->toBeTrue()
        ->and($found->requiresPhoto())->toBeTrue()
        ->and($found->requiresNote())->toBeFalse()
        ->and($found->sortOrder())->toBe(5)
        ->and($found->allowedResolutions())->toBe([FailureResolution::Rescheduled, FailureResolution::RetryToday])
        ->and($found->defaultResolution())->toBe(FailureResolution::Rescheduled)
        ->and($repo->existsByCode($code))->toBeTrue()
        ->and($repo->findByCode(FailureReasonCode::fromString('NO_EXISTE')))->toBeNull();
});

it('FailureReasonRepository lista todos y solo los activos ordenados', function (): void {
    $repo = new EloquentFailureReasonRepository;

    $repo->save(FailureReason::create(FailureReasonId::generate(), FailureReasonCode::fromString('COV_A'), 'A', true, false, false, null, 1));
    $repo->save(FailureReason::create(FailureReasonId::generate(), FailureReasonCode::fromString('COV_B'), 'B', false, false, false, null, 2));

    expect($repo->all())->toHaveCount(2)
        ->and($repo->allActiveOrdered())->toHaveCount(1)
        ->and($repo->allActiveOrdered()[0]->code()->value)->toBe('COV_A');
});

// --- DbFailureReasonCatalog ---

it('DbFailureReasonCatalog respeta la bandera activa de la tabla y cae al fallback de fábrica', function (): void {
    $repo = new EloquentFailureReasonRepository;
    // Un motivo propio desactivado en la tabla.
    $repo->save(FailureReason::create(FailureReasonId::generate(), FailureReasonCode::fromString('COV_OFF'), 'Off', false, true, true, null, 1, [], null));

    $catalog = new DbFailureReasonCatalog(app('db')->connection());

    // En la tabla y desactivado → no activo; tolera minúsculas (normaliza a mayúsculas).
    expect($catalog->isActive('cov_off'))->toBeFalse()
        // Motivo de fábrica no sembrado → fallback true.
        ->and($catalog->isActive('CUSTOMER_ABSENT'))->toBeTrue()
        // Requisitos del motivo de la tabla.
        ->and($catalog->requirements('COV_OFF'))->toBe(['requires_photo' => true, 'requires_note' => true])
        // Motivo desconocido → sin requisitos.
        ->and($catalog->requirements('NADA'))->toBe(['requires_photo' => false, 'requires_note' => false]);
});
