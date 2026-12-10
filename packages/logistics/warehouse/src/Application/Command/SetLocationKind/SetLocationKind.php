<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\SetLocationKind;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de fijar el TIPO físico de una ubicación (estantería/estante/armario) para el gemelo 3D. El
 * valor llega como string (p. ej. desde el editor o la importación) y el handler lo parsea de forma
 * tolerante a `LocationKind`.
 */
final readonly class SetLocationKind implements Command
{
    public function __construct(
        public string $locationId,
        public string $kind,
    ) {}
}
