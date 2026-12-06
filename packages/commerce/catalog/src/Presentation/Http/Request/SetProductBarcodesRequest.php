<?php

declare(strict_types=1);

namespace Commerce\Catalog\Presentation\Http\Request;

use Commerce\Catalog\Application\Command\SetProductBarcodes\SetProductBarcodes;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Cuerpo de `PUT /integrations/catalog/products/{sku}/barcodes` (F4.1): el integrador envía el juego
 * completo de códigos de barras de fábrica del producto por su SKU canónico.
 *
 * Semántica PUT: la lista reemplaza a la anterior (una lista vacía borra todos los códigos). El dígito
 * verificador del GTIN se valida en el dominio (Gtin::of → 422); aquí se valida la forma.
 */
final class SetProductBarcodesRequest extends FormRequest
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
            'barcodes' => ['present', 'array'],
            'barcodes.*.gtin' => ['required', 'string', 'regex:/^\d+$/'],
            'barcodes.*.pack_level' => ['required', 'string', 'in:each,inner,case'],
            'barcodes.*.sku' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function toCommand(string $sku): SetProductBarcodes
    {
        /** @var array{barcodes?: list<array{gtin: string, pack_level: string, sku?: ?string}>} $data */
        $data = $this->validated();

        return new SetProductBarcodes(
            productId: null,
            sku: $sku,
            barcodes: array_values($data['barcodes'] ?? []),
        );
    }
}
