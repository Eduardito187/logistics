<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Exception;

use Logistics\Shared\Domain\Exception\DomainException;

/**
 * Violación de una regla de negocio del WMS (código duplicado por nodo, cantidad negativa, ubicación
 * inexistente, …). La capa HTTP la traduce a un 422 `business_rule_violation` (RFC 7807).
 */
final class WarehouseException extends DomainException
{
    public static function because(string $message): self
    {
        return new self($message);
    }
}
