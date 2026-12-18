<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\ApplySlottingMove;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de APLICAR un movimiento sugerido por el auto-slotting (AI-001): mover `quantity` unidades de un
 * SKU de un bin ORIGEN a un bin DESTINO DENTRO del mismo nodo, para adelantar la mercadería de alta rotación
 * al frente de picking/muelle. Cierra el lazo del plan que hoy solo SUGERÍA ({@see GetAutoSlottingPlan}): esta
 * es la escritura que lo ejecuta.
 *
 * Es stateless (sin tabla propia): se apoya en el mismo inventario por ubicación que el put-away. Baja el
 * disponible del origen y lo sube en el destino en una sola transacción (la abre el TransactionalCommandBus),
 * con motivo `reslotting` en ambos asientos del ledger. El `ref` opcional correlaciona los dos asientos; si no
 * viene, el handler genera uno.
 *
 * Reglas: la cantidad debe ser positiva, el origen y el destino no pueden ser la misma ubicación, y el origen
 * debe tener la cantidad (lo valida el agregado al bajar el saldo). El destino respeta la invariante de
 * capacidad del bin (W-005/W-078).
 */
final readonly class ApplySlottingMove implements Command
{
    public function __construct(
        public string $nodeId,
        public string $sku,
        public string $originLocationId,
        public string $destinationLocationId,
        public int $quantity,
        public ?string $reason = null,
        public ?string $ref = null,
    ) {}
}
