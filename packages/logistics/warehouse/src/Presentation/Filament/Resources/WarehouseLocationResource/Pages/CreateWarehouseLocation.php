<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Filament\Resources\WarehouseLocationResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Warehouse\Application\Command\CreateLocation\CreateLocation;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseLocationRecord;
use Logistics\Warehouse\Presentation\Filament\Resources\WarehouseLocationResource;

/**
 * Alta de una ubicación desde el admin.
 *
 * No persiste con Eloquent: despacha el comando CreateLocation al bus CQRS (el dominio genera el id y
 * valida la unicidad del código por nodo). Como el comando no devuelve el id, se recupera el record recién
 * creado por su clave natural (nodo + código normalizado) para que Filament pueda redirigir a su vista.
 */
final class CreateWarehouseLocation extends CreateRecord
{
    protected static string $resource = WarehouseLocationResource::class;

    /**
     * @param array<string, mixed> $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $nodeId = (string) $data['node_id'];
        $code = strtoupper(trim((string) $data['code']));

        $aisle = isset($data['aisle']) ? trim((string) $data['aisle']) : '';
        $rack = isset($data['rack']) ? trim((string) $data['rack']) : '';
        $bin = isset($data['bin']) ? trim((string) $data['bin']) : '';

        app(CommandBus::class)->dispatch(new CreateLocation(
            nodeId: $nodeId,
            code: $code,
            zone: (string) $data['zone'],
            aisle: $aisle !== '' ? $aisle : null,
            rack: $rack !== '' ? $rack : null,
            bin: $bin !== '' ? $bin : null,
        ));

        // Clave natural (nodo + código): identifica el agregado recién creado para la redirección.
        return WarehouseLocationRecord::query()
            ->where('node_id', $nodeId)
            ->where('code', $code)
            ->firstOrFail();
    }
}
