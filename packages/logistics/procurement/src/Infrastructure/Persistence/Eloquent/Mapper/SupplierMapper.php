<?php

declare(strict_types=1);

namespace Logistics\Procurement\Infrastructure\Persistence\Eloquent\Mapper;

use Logistics\Procurement\Domain\Model\Supplier;
use Logistics\Procurement\Domain\ValueObject\ContactInfo;
use Logistics\Procurement\Domain\ValueObject\SupplierId;
use Logistics\Procurement\Domain\ValueObject\SupplierStatus;
use Logistics\Procurement\Infrastructure\Persistence\Eloquent\Model\SupplierRecord;

/**
 * Traduce entre el agregado Supplier (dominio) y su fila Eloquent. Único punto que conoce ambos lados.
 */
final class SupplierMapper
{
    public function toDomain(SupplierRecord $record): Supplier
    {
        return Supplier::reconstitute(
            SupplierId::fromString($record->id),
            $record->legal_name,
            $record->tax_id,
            $record->country,
            $record->currency,
            $record->default_incoterm,
            ContactInfo::of($record->contact_name, $record->contact_email, $record->contact_phone),
            SupplierStatus::fromLoose($record->status),
        );
    }

    /**
     * @return array{id: string, legal_name: string, tax_id: string, country: string, currency: string, default_incoterm: string, status: string, contact_name: string, contact_email: string, contact_phone: ?string}
     */
    public function toRow(Supplier $supplier): array
    {
        $contact = $supplier->contact();

        return [
            'id' => $supplier->id()->toString(),
            'legal_name' => $supplier->legalName(),
            'tax_id' => $supplier->taxId(),
            'country' => $supplier->country(),
            'currency' => $supplier->currency(),
            'default_incoterm' => $supplier->defaultIncoterm(),
            'status' => $supplier->status()->value,
            'contact_name' => $contact->contactName,
            'contact_email' => $contact->email,
            'contact_phone' => $contact->phone,
        ];
    }
}
