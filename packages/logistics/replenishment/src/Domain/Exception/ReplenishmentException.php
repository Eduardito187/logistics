<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Domain\Exception;

use Logistics\Shared\Domain\Exception\DomainException;

/**
 * Violación de una regla de negocio de reposición/abastecimiento: orden sin líneas, línea con SKU vacío o
 * cantidad no positiva, recojo sin puntos de origen, transición de estado inválida.
 *
 * Extiende la `DomainException` COMPARTIDA (no la nativa): así el renderer global de la plataforma la
 * traduce a un cuerpo RFC 7807 uniforme (contrato de error único), igual que el resto de contextos.
 */
final class ReplenishmentException extends DomainException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
