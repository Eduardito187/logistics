<?php

declare(strict_types=1);

namespace Commerce\Catalog\Presentation\Http\Request;

use Commerce\Catalog\Application\Command\SetProductPriority\SetProductPriority;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Cuerpo de `PUT /integrations/catalog/products/{sku}/priority` (F3 catálogo): el integrador fija la
 * prioridad operativa del producto por su SKU canónico. Valores: hot | normal.
 */
final class SetProductPriorityRequest extends FormRequest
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
            'priority' => ['required', 'string', 'in:hot,normal'],
        ];
    }

    public function toCommand(string $sku): SetProductPriority
    {
        /** @var array{priority: string} $data */
        $data = $this->validated();

        return new SetProductPriority(
            productId: null,
            sku: $sku,
            priority: $data['priority'],
        );
    }
}
