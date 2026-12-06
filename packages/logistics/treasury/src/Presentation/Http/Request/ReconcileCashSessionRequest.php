<?php

declare(strict_types=1);

namespace Logistics\Treasury\Presentation\Http\Request;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validación de entrada para conciliar una sesión de caja: el efectivo declarado (centavos, >= 0) y quién
 * concilia. La caja se resuelve por el id de la ruta.
 */
final class ReconcileCashSessionRequest extends FormRequest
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
            'declared_cents' => ['required', 'integer', 'min:0'],
            'reconciled_by' => ['required', 'string', 'max:128'],
        ];
    }
}
