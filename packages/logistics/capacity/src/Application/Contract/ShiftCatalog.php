<?php

declare(strict_types=1);

namespace Logistics\Capacity\Application\Contract;

use Logistics\Capacity\Application\ReadModel\ShiftView;

/**
 * Puerto de lectura del catálogo de turnos de servicio configurados por municipio y ámbito.
 *
 * Es el contrato que consumen otros contextos (reprogramación de envíos, operación del tercerizado) para
 * conocer los turnos vigentes sin acoplarse a cómo se persisten. El ámbito distingue la operación de
 * entrega (flota propia) de la de transportadoras.
 */
interface ShiftCatalog
{
    /**
     * Turnos configurados para un municipio en un ámbito ('delivery'|'carrier'), ordenados por hora de inicio.
     *
     * @return list<ShiftView>
     */
    public function shiftsFor(string $municipalityId, string $scope): array;

    /**
     * Un turno concreto por su id dentro del municipio/ámbito ('delivery'|'carrier'), o null si no existe.
     */
    public function findShift(string $municipalityId, string $scope, string $shiftId): ?ShiftView;
}
