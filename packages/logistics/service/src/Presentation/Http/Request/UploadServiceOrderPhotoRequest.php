<?php

declare(strict_types=1);

namespace Logistics\Service\Presentation\Http\Request;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\File;

/**
 * Validación de la subida de una foto de evidencia de una orden de servicio.
 *
 * La foto se persiste detrás de la puerta ServicePhotoStorage y el endpoint devuelve su referencia
 * (`url`), que luego viaja en `resolve.photo_urls`. El alcance (técnico) lo deriva el servidor del token.
 */
final class UploadServiceOrderPhotoRequest extends FormRequest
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
            // Regla-objeto `File::image()` con tope explícito de 10 MB (10·1024 KB); patrón limpio para el
            // análisis de content-length (en vez del string 'max:10240').
            'photo' => ['required', File::image()->max(10 * 1024)],
            // Respaldo de la cabecera Idempotency-Key (la app offline puede mandarla como campo del form).
            'idempotency_key' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
