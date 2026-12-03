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
     * @param list<array{sku: string, accepted: int, unit_cost_cents: int, expires_at: ?string}> $lines
     */
    public function __construct(
        string $aggregateId,
        public string $reference,
        public string $warehouseId,
        public string $currency,
        public array $lines,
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
            'lines' => $this->lines,
        ];
    }
}
