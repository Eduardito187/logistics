<?php

declare(strict_types=1);

use Logistics\Network\Domain\ValueObject\NodeType;
use Logistics\Network\Presentation\Filament\Support\NodeTypePresentation;

// Presentación de los tipos de nodo en el admin: cada tipo DEBE tener color e ícono propios, para que una
// tienda, un centro de distribución y un punto de recojo se distingan de un vistazo (no "todo mezclado").

it('da un color de badge válido a CADA tipo de nodo (exhaustivo)', function (): void {
    $allowed = ['primary', 'danger', 'warning', 'success', 'info', 'gray'];
    foreach (NodeType::cases() as $type) {
        expect(NodeTypePresentation::color($type))->toBeIn($allowed);
    }
});

it('da un ícono heroicon a CADA tipo de nodo (exhaustivo)', function (): void {
    foreach (NodeType::cases() as $type) {
        expect(NodeTypePresentation::icon($type))->toStartWith('heroicon-');
    }
});

it('distingue tienda, centro de distribución y punto de recojo con colores distintos', function (): void {
    $store = NodeTypePresentation::color(NodeType::Store);
    $dc = NodeTypePresentation::color(NodeType::DistributionCenter);
    $pickup = NodeTypePresentation::color(NodeType::PickupPoint);

    expect([$store, $dc, $pickup])->toHaveCount(3)
        ->and($store)->not->toBe($dc)
        ->and($store)->not->toBe($pickup)
        ->and($dc)->not->toBe($pickup);
});

it('resuelve color e ícono tolerante desde el valor string del tipo', function (): void {
    expect(NodeTypePresentation::colorFor('store'))->toBe(NodeTypePresentation::color(NodeType::Store))
        ->and(NodeTypePresentation::iconFor('STORE'))->toBe(NodeTypePresentation::icon(NodeType::Store));
});
