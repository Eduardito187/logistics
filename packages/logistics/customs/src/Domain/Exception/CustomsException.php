<?php

declare(strict_types=1);

namespace Logistics\Customs\Domain\Exception;

use Logistics\Shared\Domain\Exception\DomainException;

/**
 * Violación de una regla de negocio de aduanas (depósito transitorio): entrada inexistente, línea con
 * SKU vacío o cantidad no positiva, documento aduanero sin referencia, nacionalización o anulación de
 * una entrada que ya no está en depósito, transición de estado inválida.
 *
 * Extiende la `DomainException` compartida (no la nativa): así el renderer global de la plataforma la
 * traduce a un cuerpo RFC 7807 uniforme (regla de contrato de error único), igual que el resto de contextos.
 */
final class CustomsException extends DomainException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
