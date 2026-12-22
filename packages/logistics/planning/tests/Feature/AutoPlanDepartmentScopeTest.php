<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use Logistics\Fleet\Database\Factories\VehicleFactory;
use Logistics\Network\Database\Factories\NodeFactory;
use Logistics\Network\Domain\ValueObject\Department;
use Logistics\Planning\Domain\ValueObject\DeliveryCandidate;
use Logistics\Planning\Domain\ValueObject\PlanDate;
use Logistics\Planning\Domain\ValueObject\PlanStrategy;
use Logistics\Planning\Infrastructure\Adapter\EloquentPendingDeliveryProvider;
use Logistics\Planning\Infrastructure\Adapter\FleetVehicleAvailabilityProvider;
use Logistics\Planning\Infrastructure\Settings\ConfiguredAutoPlanSettings;
use Logistics\Shipments\Infrastructure\Persistence\Eloquent\Factories\ShipmentRecordFactory;

// Alcance por departamento (B1) del auto-planificador, extremo a extremo de los adaptadores de lectura:
// los pedidos pendientes y la flota disponible se acotan al departamento pedido (origen/destino del envío;
// departamento del nodo base del camión), reusando el mismo predicado que la puerta de alcance por ciudad
// del admin. Sin alcance (null) se mantiene el comportamiento histórico (todos los departamentos). OSRM se
// falsea para no depender de la red.

const AUTOPLAN_FEAT_LP = 'la_paz';
const AUTOPLAN_FEAT_SC = 'santa_cruz';

beforeEach(function (): void {
    if (config('database.default') !== 'pgsql') {
        $this->markTestSkipped('requiere pgsql');
    }

    Http::fake(['*' => Http::response(null, 500)]);
});

/**
 * Fecha del plan: hoy, para que los envíos RECEIVED con `delivery_date` = hoy entren por la regla de fecha.
 */
function autoPlanScopeToday(): PlanDate
{
    return PlanDate::fromString((new DateTimeImmutable('today'))->format('Y-m-d'));
}

/**
 * Ids de los candidatos devueltos, para comparar conjuntos sin depender del orden.
 *
 * @param  list<DeliveryCandidate> $candidates
 * @return list<string>
 */
function autoPlanScopeIds(array $candidates): array
{
    $ids = array_map(static fn ($candidate): string => $candidate->shipmentId, $candidates);
    sort($ids);

    return $ids;
}

// ──────────────────────────── EloquentPendingDeliveryProvider: alcance por departamento ────────────────────────────

it('acota los pedidos pendientes al departamento (origen o destino), incluidos los sin resolver', function (): void {
    $date = autoPlanScopeToday();
    $day = $date->toString();

    // En alcance por ORIGEN.
    $origen = ShipmentRecordFactory::new()->create([
        'status' => 'RECEIVED',
        'delivery_date' => $day,
        'origin_department' => AUTOPLAN_FEAT_LP,
        'destination_department' => AUTOPLAN_FEAT_SC,
    ]);
    // En alcance por DESTINO.
    $destino = ShipmentRecordFactory::new()->create([
        'status' => 'RECEIVED',
        'delivery_date' => $day,
        'origin_department' => AUTOPLAN_FEAT_SC,
        'destination_department' => AUTOPLAN_FEAT_LP,
    ]);
    // Sin ninguno de los dos resueltos: se incluye igual (no se esconde por un dato faltante).
    $sinResolver = ShipmentRecordFactory::new()->create([
        'status' => 'RECEIVED',
        'delivery_date' => $day,
        'origin_department' => null,
        'destination_department' => null,
    ]);
    // Fuera de alcance: ambos de otro departamento.
    ShipmentRecordFactory::new()->create([
        'status' => 'RECEIVED',
        'delivery_date' => $day,
        'origin_department' => AUTOPLAN_FEAT_SC,
        'destination_department' => AUTOPLAN_FEAT_SC,
    ]);

    $provider = app(EloquentPendingDeliveryProvider::class);

    // El candidato lleva `shipmentId = (string) $record->id`, así que el esperado se arma con el id de los
    // modelos creados (no con el helper, que espera DeliveryCandidate, no un ShipmentRecord).
    $esperado = [(string) $origen->id, (string) $destino->id, (string) $sinResolver->id];
    sort($esperado);
    expect(autoPlanScopeIds($provider->pendingFor($date, AUTOPLAN_FEAT_LP)))->toBe($esperado)
        // Sin alcance: entran los cuatro (comportamiento histórico, retrocompatible).
        ->and($provider->pendingFor($date))->toHaveCount(4);
});

// ──────────────────────────── FleetVehicleAvailabilityProvider: alcance por departamento ────────────────────────────

it('acota la flota disponible a los camiones con base en el departamento', function (): void {
    $date = autoPlanScopeToday();

    $nodoLp = NodeFactory::new()->distributionCenter()->inDepartment(Department::LaPaz)->create();
    $nodoSc = NodeFactory::new()->distributionCenter()->inDepartment(Department::SantaCruz)->create();

    $camionLp = VehicleFactory::new()->homeBase((string) $nodoLp->getKey())->create(['status' => 'available']);
    VehicleFactory::new()->homeBase((string) $nodoSc->getKey())->create(['status' => 'available']);

    $provider = app(FleetVehicleAvailabilityProvider::class);

    $acotado = $provider->availableFor($date, AUTOPLAN_FEAT_LP);
    expect($acotado)->toHaveCount(1)
        ->and($acotado[0]->vehicleId)->toBe((string) $camionLp->getKey())
        // Sin alcance: los dos camiones (comportamiento histórico).
        ->and($provider->availableFor($date))->toHaveCount(2);
});

// ──────────────────────────── ConfiguredAutoPlanSettings: normalización del departamento ────────────────────────────

it('normaliza el departamento del alcance a código (nombre o código → slug)', function (): void {
    $settings = new ConfiguredAutoPlanSettings(app('config'));
    $date = autoPlanScopeToday();

    // Nombre legible con mayúsculas y espacio → código normalizado.
    $porNombre = $settings->parametersFor($date, PlanStrategy::Optimization, ['department' => 'Santa Cruz']);
    // Código ya normalizado → se mantiene.
    $porCodigo = $settings->parametersFor($date, PlanStrategy::Optimization, ['department' => AUTOPLAN_FEAT_LP]);
    // Sin override → null (sin acotar).
    $sinAlcance = $settings->parametersFor($date, PlanStrategy::Optimization, []);

    expect($porNombre->department)->toBe(AUTOPLAN_FEAT_SC)
        ->and($porCodigo->department)->toBe(AUTOPLAN_FEAT_LP)
        ->and($sinAlcance->department)->toBeNull();
});
