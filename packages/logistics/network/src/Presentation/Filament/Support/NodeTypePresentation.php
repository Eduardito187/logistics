<?php

declare(strict_types=1);

namespace Logistics\Network\Presentation\Filament\Support;

use Logistics\Network\Domain\ValueObject\NodeType;

/**
 * Presentación de los TIPOS de nodo para el admin: color e ícono por tipo, para distinguir de un vistazo una
 * tienda de un centro de distribución o un punto de recojo (antes salían todos con el mismo badge). Vive en la
 * capa de Presentación —no en el dominio— porque es solo apariencia; el dominio solo conoce el tipo y su label.
 *
 * El criterio de agrupación "familia" (CD · Tienda · Punto de recojo · Almacén · Hub) también sale de acá, y lo
 * reusan el directorio segmentado (pestañas de la lista) y el hub de la red (tarjetas por tipo).
 */
final class NodeTypePresentation
{
    /** Color de badge de Filament por tipo. */
    public static function color(NodeType $type): string
    {
        return match ($type) {
            NodeType::DistributionCenter => 'info',
            NodeType::Store => 'success',
            NodeType::PickupPoint => 'warning',
            NodeType::CentralWarehouse => 'primary',
            NodeType::RegionalWarehouse => 'info',
            NodeType::BondedWarehouse => 'gray',
            NodeType::CarrierHub => 'warning',
            NodeType::Agency => 'gray',
        };
    }

    /** Ícono heroicon por tipo. */
    public static function icon(NodeType $type): string
    {
        return match ($type) {
            NodeType::DistributionCenter => 'heroicon-o-building-office-2',
            NodeType::Store => 'heroicon-o-building-storefront',
            NodeType::PickupPoint => 'heroicon-o-archive-box',
            NodeType::CentralWarehouse => 'heroicon-o-home-modern',
            NodeType::RegionalWarehouse => 'heroicon-o-building-office',
            NodeType::BondedWarehouse => 'heroicon-o-lock-closed',
            NodeType::CarrierHub => 'heroicon-o-truck',
            NodeType::Agency => 'heroicon-o-briefcase',
        };
    }

    /** Color por el valor string del tipo (tolerante), para columnas que reciben el estado como string. */
    public static function colorFor(string $typeValue): string
    {
        return self::color(NodeType::fromLoose($typeValue));
    }

    /** Ícono por el valor string del tipo (tolerante). */
    public static function iconFor(string $typeValue): string
    {
        return self::icon(NodeType::fromLoose($typeValue));
    }
}
