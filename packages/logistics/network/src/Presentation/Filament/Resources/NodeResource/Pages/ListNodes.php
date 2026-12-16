<?php

declare(strict_types=1);

namespace Logistics\Network\Presentation\Filament\Resources\NodeResource\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Logistics\Network\Domain\ValueObject\NodeType;
use Logistics\Network\Infrastructure\Persistence\Eloquent\NodeRecord;
use Logistics\Network\Presentation\Filament\Resources\NodeResource;
use Logistics\Network\Presentation\Filament\Support\NodeTypePresentation;

/**
 * Listado de nodos en el admin. El alta es un flujo de negocio: despacha RegisterNodeCommand (ver
 * CreateNode), no un CRUD plano.
 *
 * El directorio llega SEGMENTADO por FAMILIA de nodo (tiendas · centros de distribución · puntos de recojo ·
 * almacenes · hubs), con conteo por pestaña: así no se ven los 8 tipos revueltos en una sola lista plana.
 */
final class ListNodes extends ListRecords
{
    protected static string $resource = NodeResource::class;

    /**
     * Familias del directorio: etiqueta llana → tipos de nodo que agrupa. Agrupar mantiene pocas pestañas
     * (una tienda, un CD y un punto de recojo sueltos; los almacenes y los hubs juntos por parecerse).
     *
     * @var array<string, array{label: string, types: list<NodeType>}>
     */
    private const FAMILIES = [
        'stores' => ['label' => 'Stores', 'types' => [NodeType::Store]],
        'distribution_centers' => ['label' => 'Distribution centers', 'types' => [NodeType::DistributionCenter]],
        'pickup_points' => ['label' => 'Pickup points', 'types' => [NodeType::PickupPoint]],
        'warehouses' => ['label' => 'Warehouses', 'types' => [NodeType::CentralWarehouse, NodeType::RegionalWarehouse, NodeType::BondedWarehouse]],
        'hubs' => ['label' => 'Hubs & agencies', 'types' => [NodeType::CarrierHub, NodeType::Agency]],
    ];

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(__('Register node'))
                ->icon('heroicon-o-plus'),
        ];
    }

    /**
     * Pestañas por familia de nodo, con conteo. "Todos" primero; cada familia filtra por sus tipos.
     *
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $tabs = ['all' => Tab::make(__('All'))->badge(NodeRecord::query()->count())];

        foreach (self::FAMILIES as $key => $family) {
            $values = array_map(static fn (NodeType $type): string => $type->value, $family['types']);
            $icon = NodeTypePresentation::icon($family['types'][0]);
            $tabs[$key] = Tab::make(__($family['label']))
                ->icon($icon)
                ->badge(NodeRecord::query()->whereIn('type', $values)->count())
                ->modifyQueryUsing(static function (Builder $query) use ($values): Builder {
                    /** @var Builder<NodeRecord> $query */
                    return $query->whereIn('type', $values);
                });
        }

        return $tabs;
    }
}
