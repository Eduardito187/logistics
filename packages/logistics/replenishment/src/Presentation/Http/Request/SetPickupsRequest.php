<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Presentation\Http\Request;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validación de entrada para reemplazar los puntos de recojo de una orden.
 */
final class SetPickupsRequest extends FormRequest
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
            'pickups' => ['required', 'array', 'min:1'],
            'pickups.*.node_id' => ['required', 'string', 'uuid'],
            'pickups.*.lat' => ['nullable', 'numeric', 'between:-90,90'],
            'pickups.*.lng' => ['nullable', 'numeric', 'between:-180,180'],
            'pickups.*.address' => ['nullable', 'string', 'max:255'],
        ];
    }
}
