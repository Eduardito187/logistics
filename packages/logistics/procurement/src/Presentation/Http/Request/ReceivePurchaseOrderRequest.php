<?php

declare(strict_types=1);

namespace Logistics\Procurement\Presentation\Http\Request;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validación de entrada para recibir mercadería contra una orden de compra.
 */
final class ReceivePurchaseOrderRequest extends FormRequest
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
            'warehouse_id' => ['required', 'string', 'uuid'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.sku' => ['required', 'string', 'max:64'],
            'lines.*.accepted' => ['required', 'integer', 'min:1'],
            'lines.*.expires_at' => ['sometimes', 'nullable', 'date'],
        ];
    }
}
