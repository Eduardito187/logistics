<?php

declare(strict_types=1);

namespace Logistics\Service\Presentation\Http\Request;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validación de entrada para resolver una orden de servicio: fotos obligatorias (la prueba del servicio) y
 * un checklist técnico opcional de ítems (etiqueta + resultado + nota).
 */
final class ResolveServiceOrderRequest extends FormRequest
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
            'photo_urls' => ['required', 'array', 'min:1'],
            'photo_urls.*' => ['required', 'string'],
            'checklist' => ['sometimes', 'array'],
            'checklist.*.label' => ['required_with:checklist', 'string'],
            'checklist.*.passed' => ['required_with:checklist', 'boolean'],
            'checklist.*.note' => ['nullable', 'string'],
        ];
    }
}
