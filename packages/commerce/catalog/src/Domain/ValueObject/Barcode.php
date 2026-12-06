<?php

declare(strict_types=1);

namespace Commerce\Catalog\Domain\ValueObject;

/**
 * Código de barras de fábrica de un producto (F4.1): el GTIN, el nivel de empaque al que corresponde y,
 * opcionalmente, el SKU concreto que identifica (una variante). Cuando el SKU es null se entiende que el
 * código apunta al SKU canónico del producto.
 *
 * Value object que vive DENTRO del agregado Product: se persiste como JSON en la fila del producto (igual
 * que variantes y medios), no en tabla aparte.
 */
final readonly class Barcode
{
    private function __construct(
        public Gtin $gtin,
        public PackLevel $packLevel,
        public ?string $sku,
    ) {}

    /**
     * Construye un código validando el SKU (un string vacío se toma como null = SKU canónico del producto).
     */
    public static function of(Gtin $gtin, PackLevel $packLevel, ?string $sku = null): self
    {
        $sku = $sku !== null ? trim($sku) : null;

        return new self($gtin, $packLevel, $sku === '' ? null : $sku);
    }

    /**
     * Reconstituye un código desde su forma primitiva (columna JSON). TOLERANTE con el GTIN (dato histórico):
     * usa {@see Gtin::ofTolerant()} para no romper la carga del agregado por un código sucio.
     *
     * @param array{gtin: string, pack_level?: string, sku?: ?string} $data
     */
    public static function fromArray(array $data): self
    {
        $sku = isset($data['sku']) && trim((string) $data['sku']) !== '' ? trim((string) $data['sku']) : null;

        return new self(
            Gtin::ofTolerant((string) $data['gtin']),
            PackLevel::tryFromLoose($data['pack_level'] ?? null) ?? PackLevel::Each,
            $sku,
        );
    }

    /**
     * @return array{gtin: string, pack_level: string, sku: ?string}
     */
    public function toArray(): array
    {
        return [
            'gtin' => $this->gtin->value,
            'pack_level' => $this->packLevel->value,
            'sku' => $this->sku,
        ];
    }

    public function equals(self $other): bool
    {
        return $this->gtin->equals($other->gtin)
            && $this->packLevel === $other->packLevel
            && $this->sku === $other->sku;
    }
}
