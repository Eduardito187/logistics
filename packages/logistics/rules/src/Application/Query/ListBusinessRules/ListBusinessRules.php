<?php

declare(strict_types=1);

namespace Logistics\Rules\Application\Query\ListBusinessRules;

use Logistics\Shared\Application\Query\Query;

/**
 * Lista las reglas, con filtros opcionales por evento disparador y/o estado activo.
 */
final readonly class ListBusinessRules implements Query
{
    public function __construct(
        public ?string $triggerEvent = null,
        public ?bool $active = null,
    ) {}
}
