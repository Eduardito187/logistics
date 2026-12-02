<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Outbox;

use Logistics\Outbox\Application\Contract\MessageDispatcher;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Warehouse\Application\Command\RecordValuedReentry\RecordValuedReentry;

/**
 * Adaptador de outbox que engancha el servicio técnico (5.1) con la valorización de bodega (5.2):
 *
 *   service.service_order_resolved (type = repair, con activo)  ──►  RecordValuedReentry (reingreso valorizado)
 *
 * Cuando una orden de REPARACIÓN se resuelve y trae el activo reparado (`restock` en el payload: SKU,
 * cantidad, valor base, condición y nodo), el reactor deriva la condición (explícita o por defecto según el
 * tipo) y despacha el comando que registra el reingreso con su valor ajustado. El FACTOR lo resuelve el
 * handler desde el catálogo configurable; acá no se calcula valor.
 *
 * TOLERANTE: si el tipo no es `repair` o el evento no trae el bloque del activo, NO hace nada. IDEMPOTENTE:
 * el handler se desduplica por (origen, SKU), así la reentrega at-least-once del outbox no duplica. Se
 * mantiene EXTRAÍBLE: no depende del package `service`; consume el evento por nombre y payload.
 */
final readonly class RecordValuedReentryOnServiceResolved implements MessageDispatcher
{
    private const string EVENT = 'service.service_order_resolved';

    /** Tipos de orden que valorizan un activo al resolverse. */
    private const string TYPE_REPAIR = 'repair';

    /** Condición por defecto según el tipo de orden, cuando el evento no la trae explícita. */
    private const array DEFAULT_CONDITION_BY_TYPE = [
        self::TYPE_REPAIR => 'repaired',
    ];

    public function __construct(
        private CommandBus $commandBus,
    ) {}

    public function dispatch(OutboxMessage $message): void
    {
        if ($message->eventName() !== self::EVENT) {
            return;
        }

        $payload = $message->payload();
        $type = $this->string($payload, 'type');
        if ($type !== self::TYPE_REPAIR) {
            return;
        }

        $restock = $payload['restock'] ?? null;
        if (!is_array($restock)) {
            return;
        }

        $sku = $this->string($restock, 'sku');
        $nodeId = $this->string($restock, 'node_id');
        $quantity = $this->int($restock, 'quantity');
        $baseValueCents = $this->int($restock, 'base_value_cents');
        if ($sku === null || $sku === '' || $nodeId === null || $nodeId === '' || $quantity === null || $quantity <= 0 || $baseValueCents === null || $baseValueCents < 0) {
            return;
        }

        $condition = $this->string($restock, 'condition');
        if ($condition === null || $condition === '') {
            // Condición no provista: se deriva del tipo de orden (reparación → repaired). Acá $type ya está
            // acotado a 'repair' por la guarda de arriba, así que la clave siempre existe en el mapa.
            $condition = self::DEFAULT_CONDITION_BY_TYPE[$type];
        }
        $currency = $this->string($restock, 'currency');
        if ($currency === null || $currency === '') {
            $currency = 'BOB';
        }

        $this->commandBus->dispatch(new RecordValuedReentry(
            nodeId: $nodeId,
            sku: $sku,
            quantity: $quantity,
            conditionCode: $condition,
            baseValueCents: $baseValueCents,
            sourceType: 'service_order',
            sourceReference: $message->aggregateId(),
            currency: $currency,
        ));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function string(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return is_scalar($value) ? trim((string) $value) : null;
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
