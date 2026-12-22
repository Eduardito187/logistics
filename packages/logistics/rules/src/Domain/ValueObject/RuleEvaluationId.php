<?php

declare(strict_types=1);

namespace Logistics\Rules\Domain\ValueObject;

use Logistics\Shared\Domain\ValueObject\AbstractId;

/**
 * Identidad tipada de un registro de evaluación (traza de auditoría). Por dentro es un UUID v7.
 */
final readonly class RuleEvaluationId extends AbstractId {}
