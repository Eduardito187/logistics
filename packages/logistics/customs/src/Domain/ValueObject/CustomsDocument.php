<?php

declare(strict_types=1);

namespace Logistics\Customs\Domain\ValueObject;

use Logistics\Customs\Domain\Exception\CustomsException;

/**
 * Documento aduanero que respalda una entrada en depósito transitorio: su tipo (DUI, póliza, manifiesto,
 * otro), su referencia (p. ej. el número de DUI) y, opcionalmente, su fecha de emisión (ISO date).
 *
 * Value object inmutable que vive DENTRO del agregado BondedEntry (se persiste como JSONB en la fila de
 * la entrada, no en tabla aparte).
 */
final readonly class CustomsDocument
{
    private function __construct(
        public CustomsDocumentType $type,
        public string $reference,
        public ?string $issuedAt,
    ) {}

    public static function of(CustomsDocumentType $type, string $reference, ?string $issuedAt = null): self
    {
        $reference = trim($reference);
        if ($reference === '') {
            throw CustomsException::because('La referencia del documento aduanero no puede estar vacía.');
        }
        $issuedAt = $issuedAt !== null && trim($issuedAt) !== '' ? trim($issuedAt) : null;

        return new self($type, $reference, $issuedAt);
    }

    /**
     * Reconstituye un documento desde su forma primitiva (columna JSONB).
     *
     * @param array{type: string, reference: string, issued_at?: ?string} $data
     */
    public static function fromArray(array $data): self
    {
        $issuedAt = $data['issued_at'] ?? null;

        return self::of(
            CustomsDocumentType::fromLoose((string) $data['type']),
            (string) $data['reference'],
            is_string($issuedAt) ? $issuedAt : null,
        );
    }

    /**
     * @return array{type: string, reference: string, issued_at: ?string}
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type->value,
            'reference' => $this->reference,
            'issued_at' => $this->issuedAt,
        ];
    }
}
