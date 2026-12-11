<?php

declare(strict_types=1);

use Logistics\Tracking\Application\Contract\TrackingStateCountsReader;
use Logistics\Tracking\Application\Query\GetTrackingStateFlow\GetTrackingStateFlow;
use Logistics\Tracking\Application\Query\GetTrackingStateFlow\GetTrackingStateFlowHandler;
use Logistics\Tracking\Application\ReadModel\TrackingStateFlowView;
use Logistics\Tracking\Domain\ValueObject\VisibleStatus;

/**
 * El handler arma el diagrama de flujo desde la máquina de estados del dominio (VisibleStatus) cruzada con
 * los conteos vivos. No necesita base: el lector de conteos se reemplaza por un doble en memoria.
 */
it('builds states, transitions and live counts from the domain state machine', function (): void {
    $counts = new class implements TrackingStateCountsReader
    {
        public function countsByStatus(): array
        {
            return ['ON_THE_WAY' => 12, 'DELIVERED' => 340];
        }
    };

    $view = (new GetTrackingStateFlowHandler($counts))->handle(new GetTrackingStateFlow);

    expect($view)->toBeInstanceOf(TrackingStateFlowView::class);
    $data = $view->toArray();

    // Hay un estado por cada caso del enum.
    expect($data['states'])->toHaveCount(count(VisibleStatus::cases()));

    $states = collect($data['states'])->keyBy('code');

    // Conteos vivos mapeados; los no informados quedan en 0.
    expect($states['ON_THE_WAY']['count'])->toBe(12)
        ->and($states['DELIVERED']['count'])->toBe(340)
        ->and($states['PENDING']['count'])->toBe(0);

    // Inicial y terminales según el dominio.
    expect($states['PENDING']['initial'])->toBeTrue()
        ->and($states['CANCELLED']['terminal'])->toBeTrue()
        ->and($states['DELIVERED']['terminal'])->toBeFalse();

    // Las transiciones reflejan allowedNext(): pendiente → procesando existe; pendiente → entregado NO.
    $hasPendingToProcessing = collect($data['transitions'])
        ->contains(fn (array $t): bool => $t['from'] === 'PENDING' && $t['to'] === 'PROCESSING');
    $hasPendingToDelivered = collect($data['transitions'])
        ->contains(fn (array $t): bool => $t['from'] === 'PENDING' && $t['to'] === 'DELIVERED');

    expect($hasPendingToProcessing)->toBeTrue()
        ->and($hasPendingToDelivered)->toBeFalse();
});
