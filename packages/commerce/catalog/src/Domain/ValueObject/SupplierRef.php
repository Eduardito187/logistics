<?php

declare(strict_types=1);

namespace Commerce\Catalog\Domain\ValueObject;

/**
 * Referencia LIGERA al proveedor de un producto (F4.2): solo datos maestros (código y/o nombre) guardados
 * en el propio producto. NO es el agregado Supplier (eso llega en la OLA II): es forward-compatible, el
 * `code` será la clave natural con la que enlazar cuando exista ese agregado.
 *
 * Ambos campos son opcionales: una referencia vacía es válida (el producto todavía no tiene proveedor
 * asignado). Value object inmutable.
 */
final readonly class SupplierRef
{
    private function __construct(
        public ?string $code,
        public ?string $name,
    ) {}

    public static function empty(): self
    {
        return new self(null, null);
    }

    /**
     * Construye una referencia normalizando ambos campos (trim; un string vacío queda como null).
     */
    public static function of(?string $code = null, ?string $name = null): self
    {
        return new self(self::clean($code), self::clean($name));
    }

    /**
     * Reconstituye desde su forma primitiva (columnas o JSON).
     *
     * @param array{code?: ?string, name?: ?string} $data
     */
    public static function fromArray(array $data): self
    {
        return new self(self::clean($data['code'] ?? null), self::clean($data['name'] ?? null));
    }

    public function isEmpty(): bool
    {
        return $this->code === null && $this->name === null;
    }

    /**
     * @return array{code: ?string, name: ?string}
     */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'name' => $this->name,
        ];
    }

    public function equals(self $other): bool
    {
        return $this->code === $other->code && $this->name === $other->name;
    }

    private static function clean(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
