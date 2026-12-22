<?php

declare(strict_types=1);

namespace Commerce\Invoicing\Domain\ValueObject;

use Commerce\Invoicing\Domain\Exception\InvoicingException;

/**
 * Documento fiscal emitido por el sistema tributario (puerto `TaxDocumentGateway::issue()`).
 *
 * Es un value object inmutable con la identidad fiscal del documento en Bolivia:
 *   - `number`: número correlativo de la factura asignado al emitir (siempre presente).
 *   - `cuf`:  Código Único de Factura — identifica el documento ante el SIN (SFE). Nulo mientras no haya
 *     integración real (el stub no lo genera; el sandbox simula su forma).
 *   - `cufd`: Código Único de Facturación Diaria — habilita la emisión del día. Nulo igual que el CUF.
 *
 * El CUF/CUFD válidos ante el SIN exigen credenciales y firma del SIN (pendiente externo): hoy se simulan
 * con el adaptador sandbox. El dominio solo conoce esta forma; no sabe si vino del SIN real o del sandbox.
 */
final readonly class TaxDocument
{
    private function __construct(
        public string $number,
        public ?string $cuf,
        public ?string $cufd,
    ) {}

    public static function of(string $number, ?string $cuf = null, ?string $cufd = null): self
    {
        $number = trim($number);
        if ($number === '') {
            throw InvoicingException::because('El número fiscal no puede estar vacío.');
        }

        return new self($number, self::clean($cuf), self::clean($cufd));
    }

    /**
     * @return array{number: string, cuf: ?string, cufd: ?string}
     */
    public function toArray(): array
    {
        return ['number' => $this->number, 'cuf' => $this->cuf, 'cufd' => $this->cufd];
    }

    private static function clean(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);

        return $value !== '' ? $value : null;
    }
}
