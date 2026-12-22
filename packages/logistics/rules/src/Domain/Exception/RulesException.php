<?php

declare(strict_types=1);

namespace Logistics\Rules\Domain\Exception;

use Logistics\Shared\Domain\Exception\DomainException;

/**
 * Error de regla de negocio del motor de reglas. Extiende la DomainException COMPARTIDA (no la nativa)
 * para que el renderer global la traduzca a un cuerpo RFC 7807 unificado (motivo en `detail` Y
 * `error.message`), igual que el resto de la plataforma.
 */
final class RulesException extends DomainException
{
    public static function emptyName(): self
    {
        return new self('A business rule needs a name.');
    }

    public static function emptyTriggerEvent(): self
    {
        return new self('A business rule needs a trigger event name.');
    }

    public static function conditionNeedsField(string $operator): self
    {
        return new self(sprintf('The "%s" operator needs a payload field.', $operator));
    }

    public static function conditionNeedsValue(string $operator): self
    {
        return new self(sprintf('The "%s" operator needs a comparison value.', $operator));
    }

    public static function negativePriority(): self
    {
        return new self('Rule priority cannot be negative.');
    }

    public static function negativeWindow(): self
    {
        return new self('The condition time window cannot be negative.');
    }

    public static function ruleNotFound(string $id): self
    {
        return new self(sprintf('Business rule "%s" was not found.', $id));
    }
}
