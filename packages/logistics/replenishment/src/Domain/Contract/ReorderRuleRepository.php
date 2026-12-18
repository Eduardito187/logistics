<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Domain\Contract;

use Logistics\Replenishment\Domain\ValueObject\ReorderRule;

/**
 * Puerto de LECTURA de las reglas de punto de reorden (B3). La escritura (CRUD) vive en el admin Filament
 * sobre el modelo Eloquent, por ser configuración; la corrida automática solo necesita leer las activas.
 */
interface ReorderRuleRepository
{
    /**
     * Devuelve las reglas ACTIVAS, opcionalmente acotadas a un nodo a reponer. Las filas que no formen una
     * regla válida (p. ej. objetivo ≤ punto) se omiten para que una fila mala no tumbe la corrida entera.
     *
     * @return list<ReorderRule>
     */
    public function activeRules(?string $nodeId = null): array;
}
