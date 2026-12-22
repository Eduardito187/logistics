<?php

declare(strict_types=1);

namespace Commerce\Cart\Presentation\Http\Request;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validación del cuerpo para aplicar un cupón al carrito. El código es opcional: null (o ausente) limpia
 * el cupón del carrito.
 */
final class ApplyCouponRequest extends FormRequest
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
            'coupon_code' => ['nullable', 'string', 'max:64'],
        ];
    }
}
