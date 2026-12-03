<?php

declare(strict_types=1);

namespace Logistics\Procurement\Presentation\Filament\Resources\SupplierResource\Pages;

use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Logistics\Procurement\Application\Command\UpdateSupplier\UpdateSupplier;
use Logistics\Procurement\Presentation\Filament\Resources\SupplierResource;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Edición de un proveedor desde el admin.
 *
 * No persiste con Eloquent: despacha UpdateSupplier al bus CQRS (respeta invariantes + outbox). El NIT no
 * se cambia (campo deshabilitado en el formulario).
 */
final class EditSupplier extends EditRecord
{
    protected static string $resource = SupplierResource::class;

    /**
     * @param Model                $record
     * @param array<string, mixed> $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $phone = isset($data['contact_phone']) && $data['contact_phone'] !== ''
            ? (string) $data['contact_phone']
            : null;

        app(CommandBus::class)->dispatch(new UpdateSupplier(
            supplierId: (string) $record->getKey(),
            legalName: (string) $data['legal_name'],
            country: (string) $data['country'],
            currency: (string) $data['currency'],
            defaultIncoterm: (string) $data['default_incoterm'],
            contactName: (string) $data['contact_name'],
            email: (string) $data['contact_email'],
            phone: $phone,
        ));

        return $record->refresh();
    }
}
