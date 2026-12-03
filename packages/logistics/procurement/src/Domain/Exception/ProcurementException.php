<?php

declare(strict_types=1);

namespace Logistics\Procurement\Domain\Exception;

use Logistics\Shared\Domain\Exception\DomainException;

/**
 * Violación de una regla de negocio de procurement: proveedor inexistente, NIT vacío, incoterm vacío,
 * recepción que excede lo ordenado, cancelación de una orden ya recibida, transición de estado inválida.
 *
 * Extiende la `DomainException` compartida (no la nativa): así el renderer global de la plataforma la
 * traduce a un cuerpo RFC 7807 uniforme (regla de contrato de error único), igual que el resto de contextos.
 */
final class ProcurementException extends DomainException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
