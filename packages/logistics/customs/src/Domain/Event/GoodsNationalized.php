<?php

declare(strict_types=1);

namespace Logistics\Customs\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * La mercadería de una entrada en depósito transitorio se NACIONALIZÓ: pagó el régimen de importación y
 * pasa a ser stock PROPIO disponible en el almacén destino. Evento PIN: lo consume `inventory` por el
 * outbox para crear stock propio (ADR 017: owned ⇒ sin dueño, `owner_party_id` null).
 *
 * El payload replica el contrato de `procurement.purchase_order_received` (mismo shape que inventory ya
 * sabe consumir): `warehouse_id` es el almacén destino, `goods_receipt_ref` es la referencia humana de
 * la entrada (`BOND-000123`), cada línea lleva `accepted` = cantidad de la línea, su `unit_cost_cents` y
 * `expires_at` (null salvo que la línea lo modele). El contrato debe mantenerse EXACTO.
 */
final readonly class GoodsNationalized extends BaseDomainEvent
{
    /**
     * @param list<array<string, mixed>> $lines      cada línea cumple el contrato EXACTO que inventory consume
     *                                               (sku/accepted/unit_cost_cents/expires_at); cuando hay costeo nacionalizado trae además claves
     *                                               ADITIVAS de desglose (cif_cents, ga_cents, ice_cents, iva_cents, …) que inventory ignora y
     *                                               SAP aprovecha. `unit_cost_cents` es el LANDED COST unitario.
     * @param array<string, int>         $costTotals totales del costeo (cif_cents/taxes_cents/landed_total_cents); vacío
     *                                               si la entrada se nacionalizó sin costeo (costo crudo, retrocompatible).
     */
    public function __construct(
        string $aggregateId,
        public string $reference,
        public string $warehouseId,
        public string $currency,
        public array $lines,
        public array $costTotals = [],
        public ?string $purchaseOrderId = null,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'customs.goods_nationalized';
    }

    public function payload(): array
    {
        return [
            'bonded_entry_id' => $this->aggregateId,
            'reference' => $this->reference,
            'warehouse_id' => $this->warehouseId,
            // Nacionalización de mercadería propia: siempre owned y sin dueño de party (ADR 017).
            'fulfillment_mode' => 'owned',
            'owner_party_id' => null,
            'currency' => $this->currency,
            // El acuse se identifica por la referencia humana de la entrada en depósito.
            'goods_receipt_ref' => $this->reference,
            // Vínculo explícito a la OC de importación de procurement (I-081); null si fue entrada manual.
            'purchase_order_id' => $this->purchaseOrderId,
            'lines' => $this->lines,
            // Totales del costeo nacionalizado (para SAP/ERP). Vacío si se nacionalizó sin costeo.
            'cost_totals' => $this->costTotals,
        ];
    }
}
