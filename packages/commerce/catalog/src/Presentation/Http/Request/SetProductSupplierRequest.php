<?php

declare(strict_types=1);

namespace Commerce\Catalog\Presentation\Http\Request;

use Commerce\Catalog\Application\Command\SetProductSupplier\SetProductSupplier;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Cuerpo de `PUT /integrations/catalog/products/{sku}/supplier` (F4.2): el integrador asigna la referencia
 * de proveedor (código y/o nombre) del producto por su SKU canónico. Ambos campos son opcionales: enviarlos
 * vacíos limpia la referencia.
 */
final class SetProductSupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'code' => ['nullable', 'string', 'max:64'],
            'name' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function toCommand(string $sku): SetProductSupplier
    {
        /** @var array{code?: ?string, name?: ?string} $data */
        $data = $this->validated();

        return new SetProductSupplier(
            productId: null,
            sku: $sku,
            code: $data['code'] ?? null,
            name: $data['name'] ?? null,
        );
    }
}
