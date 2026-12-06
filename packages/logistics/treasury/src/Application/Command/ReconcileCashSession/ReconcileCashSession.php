<?php

declare(strict_types=1);

namespace Logistics\Treasury\Application\Command\ReconcileCashSession;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de conciliar una sesión de caja (COD): la oficina declara el efectivo contado y se fija la
 * diferencia contra lo cobrado.
 *
 * La caja se identifica por su id, o —si no se tiene— por la clave natural (`actorId` + `sessionDate`).
 * Debe venir uno de los dos caminos; el handler resuelve.
 */
final readonly class ReconcileCashSession implements Command
{
    public function __construct(
        public int $declaredCents,
        public string $reconciledBy,
        public ?string $cashSessionId = null,
        public ?string $actorId = null,
        public ?string $sessionDate = null,
    ) {}
}
