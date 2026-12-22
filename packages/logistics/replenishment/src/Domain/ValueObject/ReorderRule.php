<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Domain\ValueObject;

use Logistics\Replenishment\Domain\Exception\ReplenishmentException;

/**
 * Regla de PUNTO DE REORDEN por SKU×nodo (B3, auto-reposición por UMBRAL, sin forecast): dato puro e
 * inmutable que configura cuándo un nodo necesita reponerse de un SKU y hasta qué nivel.
 *
 * - `reorderPoint` (mínimo): si el disponible real (ATP) del nodo CAE A o POR DEBAJO de este punto, el SKU
 *   se considera por debajo del umbral y se sugiere reponer.
 * - `reorderUpTo` (máximo/objetivo): nivel objetivo hasta el que se repone; la cantidad sugerida es
 *   `reorderUpTo − disponible`. Debe ser estrictamente mayor que `reorderPoint` (si no, nunca repondría nada
 *   útil al estar bajo el punto).
 * - `originNodeId`: nodo de origen OPCIONAL de la reposición (el CD que surte este nodo). Si es null, el
 *   comando usa el CD por defecto configurable (`config('replenishment.default_origin_node_id')`).
 * - `active`: solo las reglas activas participan de la corrida automática.
 *
 * El SKU es el puente 1:1 con el catálogo (no es un UUID); se normaliza a mayúsculas para casar con las
 * líneas de las órdenes ({@see SupplyLine}).
 */
final readonly class ReorderRule
{
    private function __construct(
        public string $sku,
        public string $nodeId,
        public int $reorderPoint,
        public int $reorderUpTo,
        public ?string $originNodeId,
        public bool $active,
    ) {}

    /**
     * Construye la regla validando los rangos y normalizando el SKU/ids.
     */
    public static function of(
        string $sku,
        string $nodeId,
        int $reorderPoint,
        int $reorderUpTo,
        ?string $originNodeId = null,
        bool $active = true,
    ): self {
        $sku = strtoupper(trim($sku));
        if ($sku === '') {
            throw ReplenishmentException::because('El SKU de la regla de reorden no puede estar vacío.');
        }
        $nodeId = trim($nodeId);
        if ($nodeId === '') {
            throw ReplenishmentException::because('El nodo de la regla de reorden es obligatorio.');
        }
        if ($reorderPoint < 0) {
            throw ReplenishmentException::because('El punto de reorden no puede ser negativo.');
        }
        if ($reorderUpTo <= $reorderPoint) {
            throw ReplenishmentException::because('El nivel objetivo debe ser mayor que el punto de reorden.');
        }

        $origin = $originNodeId !== null ? trim($originNodeId) : '';
        if ($origin !== '' && $origin === $nodeId) {
            throw ReplenishmentException::because('El origen de la reposición no puede ser el propio nodo a reponer.');
        }

        return new self($sku, $nodeId, $reorderPoint, $reorderUpTo, $origin !== '' ? $origin : null, $active);
    }
}
