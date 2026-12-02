<?php

declare(strict_types=1);

namespace Logistics\Service\Domain\ValueObject;

use Logistics\Shared\Domain\ValueObject\AbstractId;

/**
 * Identidad tipada de una orden de servicio (ServiceOrder). Por dentro es un UUID v7 (ver AbstractId).
 */
final readonly class ServiceOrderId extends AbstractId {}
