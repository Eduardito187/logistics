<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Domain\Service;

use Logistics\Replenishment\Domain\ValueObject\ReorderDecision;
use Logistics\Replenishment\Domain\ValueObject\ReorderRule;

/**
 * PUERTA DE REORDEN (B3): decide, para una regla de punto de reorden y el disponible real (ATP) de su nodo,
 * si corresponde sugerir una reposición y por qué cantidad. Servicio de dominio PURO: recibe los hechos ya
 * resueltos (la regla y el disponible) y no hace I/O ni conoce inventory; así es determinista y testeable.
 *
 * Regla única: si la regla está activa y el disponible es MENOR O IGUAL al punto de reorden, se repone hasta
 * el nivel objetivo (cantidad = objetivo − disponible). En cualquier otro caso no se sugiere nada. El humano
 * aprueba después: esta puerta solo PROPONE.
 */
final readonly class ReorderGate
{
    public function evaluate(ReorderRule $rule, int $available): ReorderDecision
    {
        $quantity = $rule->reorderUpTo - $available;

        // Única regla: regla activa, disponible ≤ punto de reorden y cantidad a reponer positiva.
        if (!$rule->active || $available > $rule->reorderPoint || $quantity <= 0) {
            return ReorderDecision::skip();
        }

        return ReorderDecision::reorder($quantity);
    }
}
