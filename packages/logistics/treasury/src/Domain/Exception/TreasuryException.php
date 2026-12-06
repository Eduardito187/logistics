<?php

declare(strict_types=1);

namespace Logistics\Treasury\Domain\Exception;

use Logistics\Shared\Domain\Exception\DomainException;

/**
 * Violación de una regla de negocio de tesorería (caja/COD): sesión inexistente, moneda inválida, monto
 * negativo, conciliación de una caja que ya no está abierta.
 *
 * Extiende la `DomainException` compartida (no la nativa): así el renderer global de la plataforma la
 * traduce a un cuerpo RFC 7807 uniforme (contrato de error único), igual que el resto de contextos.
 */
final class TreasuryException extends DomainException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
