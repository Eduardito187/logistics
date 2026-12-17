<?php

declare(strict_types=1);

use Logistics\Network\Domain\Node;
use Logistics\Network\Domain\ValueObject\CorridorType;
use Logistics\Network\Domain\ValueObject\Department;
use Logistics\Network\Domain\ValueObject\GeoPoint;
use Logistics\Network\Domain\ValueObject\NodeCode;
use Logistics\Network\Domain\ValueObject\NodeId;
use Logistics\Network\Domain\ValueObject\NodeType;
use Logistics\Network\Domain\ValueObject\OperationalCorridor;

/**
 * Cobertura del value object OperationalCorridor (resultado de OperationalCorridorResolver): el corredor
 * que une dos nodos y el corredor terminal (sin nodo de destino). PHP puro, sin base de datos.
 */

/**
 * Arma un nodo de prueba del tipo pedido.
 */
function corridorNode(NodeType $type, string $code): Node
{
    return Node::register(
        NodeId::generate(),
        NodeCode::fromString($code),
        'Nodo '.$code,
        $type,
        GeoPoint::of(-16.5, -68.15),
        Department::LaPaz,
    );
}

it('arma un corredor que une dos nodos de la red', function (): void {
    $origin = corridorNode(NodeType::DistributionCenter, 'CD-LP-01');
    $destination = corridorNode(NodeType::Store, 'T-LP-01');

    $corridor = OperationalCorridor::betweenNodes(
        CorridorType::CdToStore,
        Department::LaPaz,
        $origin,
        $destination,
    );

    expect($corridor->corridor)->toBe(CorridorType::CdToStore)
        ->and($corridor->department)->toBe(Department::LaPaz)
        ->and($corridor->origin)->toBe($origin)
        ->and($corridor->destination)->toBe($destination);
});

it('arma un corredor terminal sin nodo de destino', function (): void {
    $origin = corridorNode(NodeType::DistributionCenter, 'CD-SCZ-01');

    $corridor = OperationalCorridor::terminal(
        CorridorType::CdToCustomer,
        Department::SantaCruz,
        $origin,
    );

    expect($corridor->corridor)->toBe(CorridorType::CdToCustomer)
        ->and($corridor->department)->toBe(Department::SantaCruz)
        ->and($corridor->origin)->toBe($origin)
        ->and($corridor->destination)->toBeNull();
});
