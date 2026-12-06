<?php

declare(strict_types=1);

namespace Logistics\Inventory\Infrastructure\Dispatch;

use Logistics\Inventory\Application\Subscriber\ReceiveStockOnGoodsReceived;
use Logistics\Outbox\Application\Contract\MessageDispatcher;
use Logistics\Outbox\Domain\OutboxMessage;

/**
 * Adaptador de outbox que engancha la recepción de una ORDEN DE COMPRA (contexto `procurement`, OLA II) con
 * el inventario:
 *
 *   procurement.purchase_order_received  ──►  ReceiveStock (un lote por línea aceptada, stock PROPIO)
 *
 * Es el punto donde la mercadería comprada a un proveedor y recibida contra su PO se vuelve stock propio de
 * Dismac (owned). El evento llega como UN mensaje con sus líneas (`lines[]`); el subscriber
 * {@see ReceiveStockOnGoodsReceived} espera la forma PLANA por línea. Este adaptador aplana la cabecera
 * (almacén + propiedad + trazabilidad a la compra) sobre cada línea con cantidad aceptada > 0 y delega.
 *
 * Trazabilidad: el `goods_receipt_ref` lleva el número de la PO (p. ej. `PO-000123`), que es el puente al
 * proveedor y a la compra; NO se agregan columnas de proveedor al inventario.
 *
 * Se mantiene EXTRAÍBLE a microservicio a propósito: NO depende del package `procurement`; consume el evento
 * por su NOMBRE y su PAYLOAD primitivo (array plano), nada más. Reutiliza el subscriber existente.
 */
final readonly class PurchaseOrderReceivedStockDispatcher implements MessageDispatcher
{
    private const EVENT = 'procurement.purchase_order_received';

    public function __construct(
        private ReceiveStockOnGoodsReceived $subscriber,
    ) {}

    public function dispatch(OutboxMessage $message): void
    {
        if ($message->eventName() !== self::EVENT) {
            return;
        }

        $payload = $message->payload();

        $lines = $payload['lines'] ?? [];
        if (!is_array($lines)) {
            return;
        }

        $warehouseId = $this->string($payload, 'warehouse_id');
        $fulfillmentMode = $this->string($payload, 'fulfillment_mode') ?? 'owned';
        $ownerPartyId = $this->string($payload, 'owner_party_id');
        $currency = $this->string($payload, 'currency') ?? 'BOB';
        // Trazabilidad a la compra: el ref explícito manda; si no viene, cae al número de la PO.
        $goodsReceiptRef = $this->string($payload, 'goods_receipt_ref') ?? $this->string($payload, 'number');

        foreach ($lines as $line) {
            if (!is_array($line)) {
                continue;
            }

            $accepted = $this->int($line, 'accepted');
            $sku = $this->string($line, 'sku');
            if ($accepted === null || $accepted <= 0 || $sku === null) {
                continue;
            }

            $this->subscriber->handle([
                'warehouse_id' => $warehouseId,
                'sku' => $sku,
                'accepted_quantity' => $accepted,
                'fulfillment_mode' => $fulfillmentMode,
                'owner_party_id' => $ownerPartyId,
                // La PO no referencia SKU de seller: compra propia.
                'seller_sku_ref' => null,
                // Costo de compra por línea (centavos); 0 si no viaja en el payload.
                'unit_cost_cents' => $this->int($line, 'unit_cost_cents') ?? 0,
                'currency' => $currency,
                // La recepción se registra al procesar el evento (null = ahora).
                'received_at' => null,
                'goods_receipt_ref' => $goodsReceiptRef,
                // FEFO: vencimiento del lote (opcional) por línea.
                'expires_at' => $this->string($line, 'expires_at'),
            ]);
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function string(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return is_scalar($value) ? (string) $value : null;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function int(array $data, string $key): ?int
    {
        $value = $data[$key] ?? null;

        return is_numeric($value) ? (int) $value : null;
    }
}
