<?php

declare(strict_types=1);

use Logistics\Execution\Domain\ValueObject\DeliveryIssueId;
use Logistics\Execution\Domain\ValueObject\VehicleIncidentId;
use Logistics\Shared\Domain\ValueObject\Uuid;

/*
| IDs tipados del contexto de ejecución (UUID v7). Comparten la base AbstractId: se prueba el ciclo
| generate()/fromString()/fromUuid(), el round-trip y la igualdad tipada (el tipo evita cruzar ids
| de distintos agregados aunque el UUID coincida).
*/

it('genera un DeliveryIssueId con un UUID v7 válido y round-trip por cadena', function (): void {
    $id = DeliveryIssueId::generate();

    expect($id)->toBeInstanceOf(DeliveryIssueId::class)
        ->and($id->toString())->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[0-9a-f]{4}-[0-9a-f]{12}$/')
        ->and((string) $id)->toBe($id->toString());

    $rebuilt = DeliveryIssueId::fromString($id->toString());

    expect($rebuilt->toString())->toBe($id->toString())
        ->and($rebuilt->equals($id))->toBeTrue();
});

it('genera un VehicleIncidentId con un UUID v7 válido y round-trip por cadena', function (): void {
    $id = VehicleIncidentId::generate();

    expect($id)->toBeInstanceOf(VehicleIncidentId::class)
        ->and($id->toString())->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[0-9a-f]{4}-[0-9a-f]{12}$/');

    $rebuilt = VehicleIncidentId::fromString($id->toString());

    expect($rebuilt->equals($id))->toBeTrue();
});

it('reconstruye desde un Uuid existente conservando su valor', function (): void {
    $uuid = Uuid::generate();

    expect(DeliveryIssueId::fromUuid($uuid)->toString())->toBe($uuid->value)
        ->and(VehicleIncidentId::fromUuid($uuid)->toString())->toBe($uuid->value);
});

it('dos ids distintos del mismo tipo no son iguales', function (): void {
    expect(DeliveryIssueId::generate()->equals(DeliveryIssueId::generate()))->toBeFalse();
});

it('ids de tipos distintos con el MISMO UUID no son iguales (igualdad tipada)', function (): void {
    $uuid = Uuid::generate();
    $issue = DeliveryIssueId::fromUuid($uuid);
    $incident = VehicleIncidentId::fromUuid($uuid);

    expect($issue->toString())->toBe($incident->toString())
        ->and($issue->equals($incident))->toBeFalse();
});

it('rechaza una cadena que no es un UUID', function (): void {
    DeliveryIssueId::fromString('no-es-uuid');
})->throws(InvalidArgumentException::class);
