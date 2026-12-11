<?php

declare(strict_types=1);

namespace Logistics\Customs\Presentation\Http\Request;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validación de entrada para registrar una entrada en depósito transitorio.
 */
final class RegisterBondedEntryRequest extends FormRequest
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
            'bonded_node_id' => ['required', 'string', 'uuid'],
            'destination_warehouse_id' => ['required', 'string', 'uuid'],
            'currency' => ['required', 'string', 'size:3'],
            'deadline' => ['required', 'date'],
            'incoterm' => ['nullable', 'string', 'max:16'],
            'supplier_id' => ['nullable', 'string', 'uuid'],
            'purchase_order_number' => ['nullable', 'string', 'max:64'],
            // Vínculo explícito a la OC de importación de procurement (I-081) + clave de idempotencia.
            'purchase_order_id' => ['nullable', 'string', 'uuid'],
            // Gastos de cabecera de la importación (centavos) para el landed cost (I-002/I-089/I-090).
            'freight_cents' => ['sometimes', 'integer', 'min:0'],
            'insurance_cents' => ['sometimes', 'integer', 'min:0'],
            'clearance_cents' => ['sometimes', 'integer', 'min:0'],
            'storage_cents' => ['sometimes', 'integer', 'min:0'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.sku' => ['required', 'string', 'max:64'],
            'lines.*.quantity' => ['required', 'integer', 'min:1'],
            'lines.*.unit_cost_cents' => ['required', 'integer', 'min:0'],
            // Peso por línea (gramos), opcional: habilita el prorrateo del landed cost por peso.
            'lines.*.weight_grams' => ['nullable', 'integer', 'min:0'],
            'documents' => ['sometimes', 'array'],
            'documents.*.type' => ['required_with:documents', 'string', 'in:dui,poliza,manifiesto,other'],
            'documents.*.reference' => ['required_with:documents', 'string', 'max:128'],
            'documents.*.issued_at' => ['nullable', 'date'],
        ];
    }
}
