<?php

declare(strict_types=1);

namespace Logistics\Customs\Presentation\Http\Request;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validación de entrada para nacionalizar una entrada en depósito. El almacén destino es opcional
 * (override); si no viene, se usa el almacén destino declarado en la entrada.
 */
final class NationalizeBondedEntryRequest extends FormRequest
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
            'warehouse_id' => ['nullable', 'string', 'uuid'],
        ];
    }
}
