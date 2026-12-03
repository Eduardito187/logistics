<?php

declare(strict_types=1);

namespace Logistics\Procurement\Presentation\Filament\Resources\SupplierResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Logistics\Procurement\Application\Command\RegisterSupplier\RegisterSupplier;
use Logistics\Procurement\Infrastructure\Persistence\Eloquent\Model\SupplierRecord;
use Logistics\Procurement\Presentation\Filament\Resources\SupplierResource;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Alta de un proveedor desde el admin.
 *
 * No persiste con Eloquent: despacha RegisterSupplier al bus CQRS (el dominio genera el id). El NIT es
 * único, así que recupera el record recién creado por su NIT para la redirección del admin.
 */
final class CreateSupplier extends CreateRecord
{
    protected static string $resource = SupplierResource::class;

    /**
     * @param array<string, mixed> $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $taxId = (string) $data['tax_id'];
        $phone = isset($data['contact_phone']) && $data['contact_phone'] !== ''
            ? (string) $data['contact_phone']
            : null;

        app(CommandBus::class)->dispatch(new RegisterSupplier(
            legalName: (string) $data['legal_name'],
            taxId: $taxId,
            country: (string) $data['country'],
            currency: (string) $data['currency'],
            defaultIncoterm: (string) $data['default_incoterm'],
            contactName: (string) $data['contact_name'],
            email: (string) $data['contact_email'],
            phone: $phone,
        ));

        return SupplierRecord::query()->where('tax_id', $taxId)->firstOrFail();
    }
}
