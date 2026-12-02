<?php

declare(strict_types=1);

namespace Logistics\Execution\Presentation\Http\Request;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validación del pick de un bulto. El bulto se identifica por su etiqueta (`unit_id`) o por el código de
 * barras del producto (`barcode`); la exigencia de que venga al menos uno y la resolución del bulto la hace
 * el handler (422 problem+json con el motivo). `occurred_at` es opcional (por defecto, ahora).
 */
final class ConfirmPickRequest extends FormRequest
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
            'unit_id' => ['sometimes', 'nullable', 'string', 'max:64'],
            'barcode' => ['sometimes', 'nullable', 'string', 'max:128'],
            'occurred_at' => ['sometimes', 'nullable', 'date'],
        ];
    }
}
