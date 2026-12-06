<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Dispatch;

use Logistics\Outbox\Application\Contract\MessageDispatcher;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Warehouse\Application\Command\RegisterProductBarcode\RegisterProductBarcode;

/**
 * Adaptador de outbox que hace del GTIN del catálogo la fuente de verdad del escaneo (OLA I):
 *
 *   catalog.product_barcodes_changed  ──►  RegisterProductBarcode (uno por cada GTIN del producto)
 *
 * Cuando el catálogo publica el nuevo juego de códigos de un producto, este adaptador sincroniza el mapeo
 * código de barras → SKU del WMS: por CADA entrada de `barcodes[]` despacha un `RegisterProductBarcode`
 * (upsert por la clave natural `barcode`, por lo que es idempotente ante la reentrega at-least-once del
 * outbox). El `gtin` es el código escaneado; el `sku` concreto de la entrada es el destino (si faltara, se
 * usa el `canonical_sku` de la cabecera como respaldo, aunque el contrato garantiza sku concreto).
 *
 * Se mantiene EXTRAÍBLE a microservicio a propósito: NO depende del package `catalog`. Lee el payload
 * primitivo como array plano (igual que GoodsReceivedStockDispatcher) y habla con el CommandBus del núcleo.
 *
 * Nombre de evento esperado: `catalog.product_barcodes_changed`.
 *
 * Payload esperado (array<string, mixed>):
 *   - canonical_sku  string   SKU canónico del producto (respaldo del destino)          [opc]
 *   - barcodes       array[]   lista de { gtin, pack_level, sku } del producto           [requerido]
 *       · gtin        string   código de barras (dígitos) que se escanea                [requerido por entrada]
 *       · sku         string   SKU concreto al que apunta ese código                    [opc; cae a canonical_sku]
 *       · pack_level  string   each|inner|case (no afecta el mapeo código → sku)         [opc; ignorado]
 */
final readonly class SyncCatalogBarcodesDispatcher implements MessageDispatcher
{
    public function __construct(
        private CommandBus $commands,
    ) {}

    public function dispatch(OutboxMessage $message): void
    {
        if ($message->eventName() !== 'catalog.product_barcodes_changed') {
            return;
        }

        $payload = $message->payload();

        $barcodes = $payload['barcodes'] ?? [];
        if (!is_array($barcodes)) {
            return;
        }

        $canonicalSku = $this->string($payload, 'canonical_sku');

        foreach ($barcodes as $entry) {
            if (!is_array($entry)) {
                continue;
            }

            // Sin GTIN no hay código que mapear: se ignora la entrada.
            $gtin = $this->string($entry, 'gtin');
            if ($gtin === null || $gtin === '') {
                continue;
            }

            // El SKU concreto de la entrada manda; si faltara, cae al SKU canónico del producto.
            $sku = $this->string($entry, 'sku') ?? $canonicalSku;
            if ($sku === null || $sku === '') {
                continue;
            }

            $this->commands->dispatch(new RegisterProductBarcode(
                barcode: $gtin,
                sku: $sku,
                nodeId: null,
            ));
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
}
