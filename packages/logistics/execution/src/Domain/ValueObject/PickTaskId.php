<?php

declare(strict_types=1);

namespace Logistics\Execution\Domain\ValueObject;

use Logistics\Shared\Domain\ValueObject\AbstractId;

/**
 * Identidad tipada de una lista de picking (qué recoger para un envío y de qué ubicación). Por dentro
 * es un UUID v7.
 */
final readonly class PickTaskId extends AbstractId {}
