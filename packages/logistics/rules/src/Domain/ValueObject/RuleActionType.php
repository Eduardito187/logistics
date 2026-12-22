<?php

declare(strict_types=1);

namespace Logistics\Rules\Domain\ValueObject;

use Logistics\Shared\Domain\Enum\CaseInsensitiveEnum;

/**
 * Catálogo ACOTADO y SEGURO de acciones que una regla puede declarar. Deliberadamente mínimo en esta
 * ola: solo «avisar al supervisor» (un aviso interno, reusando el flujo de notificaciones existente).
 *
 * IMPORTANTE: en esta ola la acción SOLO se registra en la auditoría; NO se ejecuta. Sumar un caso
 * nuevo acá NO habilita ninguna ejecución por sí solo (la ejecución vive detrás del flag
 * RULES_ENGINE_EXECUTE y, en esta ola, no existe camino de despacho real).
 */
enum RuleActionType: string
{
    use CaseInsensitiveEnum;

    case NotifySupervisor = 'notify_supervisor';

    /**
     * Texto en inglés para el admin y la API (regla de texto visible en inglés).
     */
    public function label(): string
    {
        return match ($this) {
            self::NotifySupervisor => 'Notify supervisor',
        };
    }
}
