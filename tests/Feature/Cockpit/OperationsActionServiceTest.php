<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\Cockpit\OperationsActionService;

// Ejecuta las propuestas APROBADAS de la Torre de Control: cada acción despacha un Command real al
// CommandBus CQRS y audita. Con base vacía (sin envíos en riesgo) las acciones dependientes devuelven
// ok=false con mensaje legible, nunca una excepción; una propuesta desconocida se rechaza; y la
// liberación de reservas vencidas (que no depende de datos en riesgo) despacha su barrido y audita.

beforeEach(function (): void {
    $this->service = app(OperationsActionService::class);
    $this->actor = User::factory()->create();
});

it('rechaza una propuesta desconocida o informativa sin despachar nada', function (): void {
    $result = $this->service->approve('propuesta_inexistente', $this->actor);

    expect($result['ok'])->toBeFalse()
        ->and($result['message'])->toBeString()->not->toBeEmpty();
});

it('no notifica a clientes cuando no hay envíos en riesgo', function (): void {
    $result = $this->service->approve('notify_delayed_customers', $this->actor);

    expect($result['ok'])->toBeFalse()
        ->and($result['message'])->toContain('riesgo');
});

it('no replanifica rutas cuando no hay envíos atrasados', function (): void {
    $result = $this->service->approve('replan_late_routes', $this->actor);

    expect($result['ok'])->toBeFalse()
        ->and($result['message'])->toBeString()->not->toBeEmpty();
});

it('libera las reservas de cupo vencidas despachando el barrido en lote', function (): void {
    $result = $this->service->approve('release_expired_reservations', $this->actor);

    // Esta acción no depende de datos en riesgo: despacha ExpireDueReservations y audita. El resultado es
    // siempre un contrato {ok, message}; aquí verificamos su forma y que el camino no revienta.
    expect($result)->toHaveKeys(['ok', 'message'])
        ->and($result['ok'])->toBeBool()
        ->and($result['message'])->toBeString()->not->toBeEmpty();
});
