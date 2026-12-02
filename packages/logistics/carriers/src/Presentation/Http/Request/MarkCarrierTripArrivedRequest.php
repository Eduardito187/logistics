<?php

declare(strict_types=1);

namespace Logistics\Carriers\Presentation\Http\Request;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validación de la marca de llegada del viaje tercerizado. La autorización por dueño la hace
 * EnsureCarrierScope (modo trip). Campos opcionales: si falta `arrived_at` se usa la hora actual.
 */
final class MarkCarrierTripArrivedRequest extends FormRequest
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
            'destination_municipality' => ['sometimes', 'nullable', 'string', 'max:120'],
            'arrived_at' => ['sometimes', 'nullable', 'date'],
        ];
    }
}
