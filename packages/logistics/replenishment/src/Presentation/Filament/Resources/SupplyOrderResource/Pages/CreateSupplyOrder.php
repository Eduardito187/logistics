<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Presentation\Filament\Resources\SupplyOrderResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Logistics\Replenishment\Application\Command\CreateSupplyOrder\CreateSupplyOrder as CreateSupplyOrderCommand;
use Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Model\SupplyOrderRecord;
use Logistics\Replenishment\Presentation\Filament\Resources\SupplyOrderResource;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Alta de una orden de abastecimiento desde el admin.
 *
 * No persiste con Eloquent: despacha CreateSupplyOrder al bus CQRS (el dominio genera id y referencia).
 * La referencia es correlativa creciente, así que la fila recién creada es la de mayor referencia.
 */
final class CreateSupplyOrder extends CreateRecord
{
    protected static string $resource = SupplyOrderResource::class;

    /**
     * @param array<string, mixed> $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $lines = [];
        foreach (is_array($data['lines'] ?? null) ? $data['lines'] : [] as $line) {
            if (!is_array($line)) {
                continue;
            }
            $lines[] = [
                'sku' => (string) ($line['sku'] ?? ''),
                'quantity' => (int) ($line['quantity'] ?? 0),
            ];
        }

        app(CommandBus::class)->dispatch(new CreateSupplyOrderCommand(
            originNodeId: (string) ($data['origin_node_id'] ?? ''),
            destinationNodeId: (string) ($data['destination_node_id'] ?? ''),
            lines: $lines,
        ));

        // La referencia es monotónica: la orden recién creada es la de mayor referencia.
        return SupplyOrderRecord::query()->orderByDesc('reference')->firstOrFail();
    }
}
