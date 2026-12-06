<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\SetNodeLayout;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de definir (o redefinir) la envolvente espacial de un nodo (OLA VI, F11.1): dimensiones
 * exteriores (ancho, fondo, alto) en METROS y, opcional, el punto de salida/muelle (exitX, exitY) que el
 * slotting usa para medir la distancia de cada bin a la salida. Un layout por nodo (upsert).
 */
final readonly class SetNodeLayout implements Command
{
    public function __construct(
        public string $nodeId,
        public float $width,
        public float $depth,
        public float $height,
        public ?float $exitX = null,
        public ?float $exitY = null,
    ) {}
}
