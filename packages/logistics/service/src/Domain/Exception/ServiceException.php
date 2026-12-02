<?php

declare(strict_types=1);

namespace Logistics\Service\Domain\Exception;

use Logistics\Shared\Domain\Exception\DomainException;

/**
 * Violación de una regla de negocio de service: transición de estado inválida, resolver sin evidencia,
 * marcar en sitio sin técnico asignado, agenda vacía, etc.
 */
final class ServiceException extends DomainException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
