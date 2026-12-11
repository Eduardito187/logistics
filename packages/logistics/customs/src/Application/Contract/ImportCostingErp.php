<?php

declare(strict_types=1);

namespace Logistics\Customs\Application\Contract;

/**
 * Puerto de salida para reflejar el COSTEO NACIONALIZADO de una importación en el ERP (SAP): el costo
 * nacionalizado por línea (CIF + tributos + landed cost) y sus totales (I-039/I-083).
 *
 * El dominio/Application NO conoce SAP: define el contrato y la Infrastructure lo implementa (hoy un
 * adaptador que loguea; el conector SAP real lo liga el coordinador). Se invoca SIEMPRE por el outbox
 * (nunca HTTP síncrono en el request): el envío de verdad a SAP viaja por la cola `sap` fire-and-forget.
 */
interface ImportCostingErp
{
    /**
     * Refleja en el ERP el costeo nacionalizado de una entrada. `$costing` es el payload primitivo del
     * evento `customs.goods_nationalized` (bonded_entry_id, reference, warehouse_id, purchase_order_id,
     * currency, lines[] con el desglose, cost_totals). Debe ser idempotente/tolerante a reentregas.
     *
     * @param array<string, mixed> $costing
     */
    public function postNationalizedCosting(array $costing): void;
}
