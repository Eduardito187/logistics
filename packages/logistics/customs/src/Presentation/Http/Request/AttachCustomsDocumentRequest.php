<?php

declare(strict_types=1);

namespace Logistics\Customs\Presentation\Http\Request;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validación de entrada para adjuntar un documento aduanero a una entrada en depósito.
 */
final class AttachCustomsDocumentRequest extends FormRequest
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
            'type' => ['required', 'string', 'in:dui,poliza,manifiesto,other'],
            'reference' => ['required', 'string', 'max:128'],
            'issued_at' => ['nullable', 'date'],
        ];
    }
}
