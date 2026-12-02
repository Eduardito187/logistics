<?php

declare(strict_types=1);

use Logistics\Tracking\Domain\ValueObject\VisibleStatus;

// Estado nuevo «en destino, en coordinación» (ola 2): la carga del transportista llegó a la ciudad de
// destino y el proveedor coordina la entrega final. Se ENTRA desde «entregado a la transportadora»; se SALE
// hacia entregado, fallido o reprogramado. No es terminal.

it('admite el camino HandedToCarrier → AtDestinationCoordinating → Delivered', function (): void {
    expect(VisibleStatus::HandedToCarrier->canTransitionTo(VisibleStatus::AtDestinationCoordinating))->toBeTrue()
        ->and(VisibleStatus::AtDestinationCoordinating->canTransitionTo(VisibleStatus::Delivered))->toBeTrue();
});

it('admite salir de AtDestinationCoordinating hacia entregado, fallido o reprogramado', function (VisibleStatus $to): void {
    expect(VisibleStatus::AtDestinationCoordinating->canTransitionTo($to))->toBeTrue();
})->with([
    VisibleStatus::Delivered,
    VisibleStatus::Failed,
    VisibleStatus::Rescheduled,
]);

it('no admite salir de AtDestinationCoordinating hacia pasos previos ni a terminales', function (VisibleStatus $to): void {
    expect(VisibleStatus::AtDestinationCoordinating->canTransitionTo($to))->toBeFalse();
})->with([
    VisibleStatus::Pending,
    VisibleStatus::Processing,
    VisibleStatus::InProgress,
    VisibleStatus::Loaded,
    VisibleStatus::OnTheWay,
    VisibleStatus::HandedToCarrier,
    VisibleStatus::Cancelled,
    VisibleStatus::Returned,
]);

it('solo admite entrar a AtDestinationCoordinating desde HandedToCarrier', function (): void {
    expect(VisibleStatus::HandedToCarrier->canTransitionTo(VisibleStatus::AtDestinationCoordinating))->toBeTrue();

    foreach (VisibleStatus::cases() as $from) {
        if ($from === VisibleStatus::HandedToCarrier) {
            continue;
        }
        expect($from->canTransitionTo(VisibleStatus::AtDestinationCoordinating))->toBeFalse();
    }
});

it('AtDestinationCoordinating no es terminal y tiene etiqueta de cliente en español', function (): void {
    expect(VisibleStatus::AtDestinationCoordinating->isTerminal())->toBeFalse()
        ->and(VisibleStatus::AtDestinationCoordinating->label())->toBe('En destino, en coordinación')
        ->and(VisibleStatus::AtDestinationCoordinating->value)->toBe('AT_DESTINATION_COORDINATING');
});
