<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\ApproveSlottingMoves;

use Logistics\Shared\Application\Command\Command;
use Logistics\Warehouse\Application\Command\ApplySlottingMove\ApplySlottingMove;

/**
 * Aprobar EN LOTE un conjunto de movimientos del plan de auto-slotting y EJECUTARLOS como put-away reales (B2):
 * cierra el lazo que hasta ahora solo sugería + aplicaba de a uno. Cada movimiento se despacha como un
 * {@see ApplySlottingMove} (reusa el flujo de
 * movimiento de stock existente, no lo reimplementa), de forma IDEMPOTENTE por `moveKey` (clave estable por
 * propuesta: reaplicar el lote no mueve stock dos veces) y MIDIENDO el ahorro antes/después.
 *
 * `source` distingue la aprobación humana (`manual`, por defecto; mueve stock real → SIEMPRE requiere humano)
 * del auto-apply bajo umbral de confianza (`auto`, opt-in y por defecto apagado). Un movimiento que falla no
 * corta el lote: se cuenta como omitido y se sigue (cada put-away corre en su propia transacción).
 *
 * No se despacha por el CommandBus: lo invoca directo la página de Filament y el comando de consola del
 * auto-apply, que resuelven el handler para leer sus contadores de la última corrida.
 */
final readonly class ApproveSlottingMoves implements Command
{
    public const string SOURCE_MANUAL = 'manual';

    public const string SOURCE_AUTO = 'auto';

    /**
     * @param list<SlottingMoveApproval> $moves
     */
    public function __construct(
        public string $nodeId,
        public array $moves,
        public string $source = self::SOURCE_MANUAL,
    ) {}
}
