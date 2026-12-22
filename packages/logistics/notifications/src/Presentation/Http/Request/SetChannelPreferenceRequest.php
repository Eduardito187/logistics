<?php

declare(strict_types=1);

namespace Logistics\Notifications\Presentation\Http\Request;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validación del opt-in/out de un canal de notificación (I4): el body solo trae `enabled` (bool). El
 * canal viaja en la ruta ({channel}) y el cliente en el contexto del canal (X-Customer-Id); ninguno se
 * acepta por el body. `enabled=true` = el cliente quiere recibir avisos por ese canal (opt-in);
 * `false` = opt-out.
 */
final class SetChannelPreferenceRequest extends FormRequest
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
            'enabled' => ['required', 'boolean'],
        ];
    }
}
