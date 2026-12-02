<?php

declare(strict_types=1);

namespace Logistics\Carriers\Presentation\Http\Request;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validación del POD por envío del tercerizado. La autorización por dueño la hace EnsureCarrierScope (modo
 * trip); aquí solo se valida la forma del cuerpo. Todos los campos son opcionales: si falta `delivered_at`
 * se usa la hora actual.
 */
final class RecordCarrierShipmentDeliveryRequest extends FormRequest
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
            'photo_url' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'evidence_id' => ['sometimes', 'nullable', 'string', 'max:64'],
            'delivered_at' => ['sometimes', 'nullable', 'date'],
        ];
    }
}
