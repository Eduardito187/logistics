<?php

declare(strict_types=1);

namespace Logistics\Procurement\Domain\Model;

use Logistics\Procurement\Domain\Event\SupplierActivated;
use Logistics\Procurement\Domain\Event\SupplierRegistered;
use Logistics\Procurement\Domain\Event\SupplierSuspended;
use Logistics\Procurement\Domain\Event\SupplierUpdated;
use Logistics\Procurement\Domain\Exception\ProcurementException;
use Logistics\Procurement\Domain\ValueObject\ContactInfo;
use Logistics\Procurement\Domain\ValueObject\SupplierId;
use Logistics\Procurement\Domain\ValueObject\SupplierStatus;
use Logistics\Shared\Domain\Aggregate\AggregateRoot;

/**
 * Proveedor (party de compras): a quien Dismac le emite órdenes de compra para reponer stock propio.
 *
 * Custodia su identidad, razón social, NIT, país, moneda y el incoterm por defecto con el que se pactan
 * sus compras, además del contacto y el estado del ciclo de vida. El catálogo de SKUs del proveedor NO
 * vive acá: las líneas de cada compra referencian el SKU canónico del catálogo.
 */
final class Supplier extends AggregateRoot
{
    private function __construct(
        private readonly SupplierId $id,
        private string $legalName,
        private readonly string $taxId,
        private string $country,
        private string $currency,
        private string $defaultIncoterm,
        private ContactInfo $contact,
        private SupplierStatus $status,
    ) {}

    /**
     * Da de alta un proveedor nuevo. Arranca Active (habilitado a recibir órdenes de compra).
     */
    public static function register(
        SupplierId $id,
        string $legalName,
        string $taxId,
        string $country,
        string $currency,
        string $defaultIncoterm,
        ContactInfo $contact,
    ): self {
        $legalName = self::normalizeLegalName($legalName);
        $taxId = self::normalizeTaxId($taxId);
        $country = self::normalizeCountry($country);
        $currency = self::normalizeCurrency($currency);
        $defaultIncoterm = self::normalizeIncoterm($defaultIncoterm);

        $supplier = new self(
            $id,
            $legalName,
            $taxId,
            $country,
            $currency,
            $defaultIncoterm,
            $contact,
            SupplierStatus::Active,
        );
        $supplier->recordEvent(new SupplierRegistered(
            $id->toString(),
            $legalName,
            $taxId,
            $country,
            $currency,
            $defaultIncoterm,
            SupplierStatus::Active->value,
            $contact->contactName,
            $contact->email,
            $contact->phone,
        ));

        return $supplier;
    }

    /**
     * Reconstituye un proveedor desde persistencia, sin grabar eventos (ya ocurrieron).
     */
    public static function reconstitute(
        SupplierId $id,
        string $legalName,
        string $taxId,
        string $country,
        string $currency,
        string $defaultIncoterm,
        ContactInfo $contact,
        SupplierStatus $status,
    ): self {
        return new self($id, $legalName, $taxId, $country, $currency, $defaultIncoterm, $contact, $status);
    }

    /**
     * Actualiza los datos editables del proveedor (razón social, país, moneda, incoterm, contacto). El NIT
     * no se cambia (es la clave natural).
     */
    public function updateDetails(
        string $legalName,
        string $country,
        string $currency,
        string $defaultIncoterm,
        ContactInfo $contact,
    ): void {
        $this->legalName = self::normalizeLegalName($legalName);
        $this->country = self::normalizeCountry($country);
        $this->currency = self::normalizeCurrency($currency);
        $this->defaultIncoterm = self::normalizeIncoterm($defaultIncoterm);
        $this->contact = $contact;

        $this->recordEvent(new SupplierUpdated(
            $this->id->toString(),
            $this->legalName,
            $this->country,
            $this->currency,
            $this->defaultIncoterm,
            $contact->contactName,
            $contact->email,
            $contact->phone,
        ));
    }

    /**
     * Suspende al proveedor. Idempotente: si ya está suspendido, no hace nada ni graba evento.
     */
    public function suspend(): void
    {
        if ($this->status === SupplierStatus::Suspended) {
            return;
        }
        $this->status = SupplierStatus::Suspended;
        $this->recordEvent(new SupplierSuspended($this->id->toString()));
    }

    /**
     * Activa al proveedor. Idempotente: si ya está activo, no hace nada ni graba evento.
     */
    public function activate(): void
    {
        if ($this->status === SupplierStatus::Active) {
            return;
        }
        $this->status = SupplierStatus::Active;
        $this->recordEvent(new SupplierActivated($this->id->toString()));
    }

    private static function normalizeLegalName(string $legalName): string
    {
        $legalName = trim($legalName);
        if ($legalName === '') {
            throw ProcurementException::because('La razón social del proveedor no puede estar vacía.');
        }

        return $legalName;
    }

    private static function normalizeTaxId(string $taxId): string
    {
        $taxId = trim($taxId);
        if ($taxId === '') {
            throw ProcurementException::because('El NIT del proveedor no puede estar vacío.');
        }

        return $taxId;
    }

    private static function normalizeCountry(string $country): string
    {
        $country = strtoupper(trim($country));
        if (strlen($country) !== 2) {
            throw ProcurementException::because('El país del proveedor debe ser un código ISO-2 (p. ej. BO).');
        }

        return $country;
    }

    private static function normalizeCurrency(string $currency): string
    {
        $currency = strtoupper(trim($currency));
        if (strlen($currency) !== 3) {
            throw ProcurementException::because('La moneda del proveedor debe ser un código ISO-3 (p. ej. BOB).');
        }

        return $currency;
    }

    private static function normalizeIncoterm(string $incoterm): string
    {
        $incoterm = strtoupper(trim($incoterm));
        if ($incoterm === '') {
            throw ProcurementException::because('El incoterm por defecto del proveedor no puede estar vacío.');
        }

        return $incoterm;
    }

    public function id(): SupplierId
    {
        return $this->id;
    }

    public function legalName(): string
    {
        return $this->legalName;
    }

    public function taxId(): string
    {
        return $this->taxId;
    }

    public function country(): string
    {
        return $this->country;
    }

    public function currency(): string
    {
        return $this->currency;
    }

    public function defaultIncoterm(): string
    {
        return $this->defaultIncoterm;
    }

    public function contact(): ContactInfo
    {
        return $this->contact;
    }

    public function status(): SupplierStatus
    {
        return $this->status;
    }
}
