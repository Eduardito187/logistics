<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Presentation\Filament\Resources\CollectionOrderResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Logistics\Replenishment\Application\Command\CreateCollectionOrder\CreateCollectionOrder as CreateCollectionOrderCommand;
use Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Model\CollectionOrderRecord;
use Logistics\Replenishment\Presentation\Filament\Resources\CollectionOrderResource;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Alta de una orden de recojo multi-origen desde el admin.
 *
 * No persiste con Eloquent: despacha CreateCollectionOrder al bus CQRS (el dominio genera id y referencia).
 * La referencia es correlativa creciente, así que la fila recién creada es la de mayor referencia.
 */
final class CreateCollectionOrder extends CreateRecord
{
    protected static string $resource = CollectionOrderResource::class;

    /**
     * @param array<string, mixed> $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $pickups = [];
        foreach (is_array($data['pickups'] ?? null) ? $data['pickups'] : [] as $pickup) {
            if (!is_array($pickup)) {
                continue;
            }
            $address = $pickup['address'] ?? null;
            $pickups[] = [
                'node_id' => (string) ($pickup['node_id'] ?? ''),
                'lat' => is_numeric($pickup['lat'] ?? null) ? (float) $pickup['lat'] : null,
                'lng' => is_numeric($pickup['lng'] ?? null) ? (float) $pickup['lng'] : null,
                'address' => is_string($address) && $address !== '' ? $address : null,
            ];
        }

        app(CommandBus::class)->dispatch(new CreateCollectionOrderCommand(
            pickups: $pickups,
            consolidationNodeId: (string) ($data['consolidation_node_id'] ?? ''),
        ));

        // La referencia es monotónica: la orden recién creada es la de mayor referencia.
        return CollectionOrderRecord::query()->orderByDesc('reference')->firstOrFail();
    }
}
