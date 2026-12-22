<?php

declare(strict_types=1);

namespace Logistics\Rules\Domain\ValueObject;

use Logistics\Shared\Domain\ValueObject\AbstractId;

/**
 * Identidad tipada de una regla de negocio. Por dentro es un UUID v7 (ver AbstractId).
 */
final readonly class BusinessRuleId extends AbstractId {}
