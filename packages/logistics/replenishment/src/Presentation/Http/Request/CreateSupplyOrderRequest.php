<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Presentation\Http\Request;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validación de entrada para crear una orden de abastecimiento/reposición.
 */
final class CreateSupplyOrderRequest extends FormRequest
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
            'origin_node_id' => ['required', 'string', 'uuid'],
            'destination_node_id' => ['required', 'string', 'uuid', 'different:origin_node_id'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.sku' => ['required', 'string', 'max:64'],
            'lines.*.quantity' => ['required', 'integer', 'min:1'],
        ];
    }
}
