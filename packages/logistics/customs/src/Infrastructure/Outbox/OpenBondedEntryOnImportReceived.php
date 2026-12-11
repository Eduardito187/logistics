<?php

declare(strict_types=1);

namespace Logistics\Customs\Infrastructure\Outbox;

use Logistics\Customs\Application\Command\RegisterBondedEntry\RegisterBondedEntry;
use Logistics\Outbox\Application\Contract\MessageDispatcher;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Domain\Clock\Clock;

/**
 * Reactor del outbox que CONECTA procurement → customs (I-081): al recibir una OC de IMPORTACIÓN
 * (`procurement.import_goods_received`) ABRE la entrada en depósito transitorio aduanero (bonded) ligada a
 * esa OC, para que luego se nacionalice y nazca el stock por un camino ÚNICO (I-040/I-082).
 *
 *   procurement.import_goods_received  ──►  RegisterBondedEntry (una entrada bonded por OC de importación)
 *
 * Idempotente: el handler de RegisterBondedEntry dedup­lica por `purchase_order_id` (no abre dos entradas
 * por la misma OC), y el outbox reentrega at-least-once. Se mantiene EXTRAÍBLE a microservicio: NO depende
 * del package procurement; consume el evento por su NOMBRE y su payload primitivo.
 *
 * DECISIONES DE NEGOCIO (defaults; confirmar con el dueño):
 *  - El nodo de depósito transitorio y el almacén destino se toman del `warehouse_id` de la recepción (al
 *    nacionalizar se puede override­ar el destino). Si el depósito bonded fuera un nodo distinto del almacén
 *    de recepción, habrá que mapearlo (config/settings) en una ola posterior.
 *  - El plazo del régimen = hoy + `logistics-customs.bonded.default_regime_days` días.
 */
final readonly class OpenBondedEntryOnImportReceived implements MessageDispatcher
{
    private const EVENT = 'procurement.import_goods_received';

    public function __construct(
        private CommandBus $commands,
        private Clock $clock,
        private int $defaultRegimeDays,
    ) {}

    public function dispatch(OutboxMessage $message): void
    {
        if ($message->eventName() !== self::EVENT) {
            return;
        }

        $payload = $message->payload();

        $warehouseId = $this->string($payload, 'warehouse_id');
        $purchaseOrderId = $this->string($payload, 'purchase_order_id') ?? $message->aggregateId();
        $currency = $this->string($payload, 'currency') ?? 'BOB';

        $rawLines = $payload['lines'] ?? [];
        if (!is_array($rawLines) || $warehouseId === null) {
            return;
        }

        $lines = [];
        foreach ($rawLines as $line) {
            if (!is_array($line)) {
                continue;
            }
            $sku = $this->string($line, 'sku');
            $quantity = $this->int($line, 'accepted');
            if ($sku === null || $quantity === null || $quantity <= 0) {
                continue;
            }
            $lines[] = [
                'sku' => $sku,
                'quantity' => $quantity,
                'unit_cost_cents' => $this->int($line, 'unit_cost_cents') ?? 0,
            ];
        }

        if ($lines === []) {
            return;
        }

        $deadline = $this->clock->now()
            ->modify('+'.max(1, $this->defaultRegimeDays).' days')
            ->format('Y-m-d');

        $this->commands->dispatch(new RegisterBondedEntry(
            bondedNodeId: $warehouseId,
            destinationWarehouseId: $warehouseId,
            currency: $currency,
            deadline: $deadline,
            lines: $lines,
            supplierId: $this->string($payload, 'supplier_id'),
            purchaseOrderNumber: $this->string($payload, 'number'),
            incoterm: $this->string($payload, 'incoterm'),
            purchaseOrderId: $purchaseOrderId,
        ));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function string(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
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
