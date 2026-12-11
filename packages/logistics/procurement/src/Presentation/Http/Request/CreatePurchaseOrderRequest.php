<?php

declare(strict_types=1);

namespace Logistics\Procurement\Presentation\Http\Request;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validación de entrada para crear una orden de compra.
 */
final class CreatePurchaseOrderRequest extends FormRequest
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
            'supplier_id' => ['required', 'string', 'uuid'],
            'currency' => ['required', 'string', 'size:3'],
            'incoterm' => ['required', 'string', 'max:16'],
            // OC de importación: su recepción no crea stock directo (pasa por bonded/customs). Opcional.
            'is_import' => ['sometimes', 'boolean'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.sku' => ['required', 'string', 'max:64'],
            'lines.*.quantity' => ['required', 'integer', 'min:1'],
            'lines.*.unit_cost_cents' => ['required', 'integer', 'min:0'],
        ];
    }
}
