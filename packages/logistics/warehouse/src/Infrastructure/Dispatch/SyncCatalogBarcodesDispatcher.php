<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Dispatch;

use Logistics\Outbox\Application\Contract\MessageDispatcher;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Warehouse\Application\Command\RegisterProductBarcode\RegisterProductBarcode;
use Logistics\Warehouse\Domain\Model\ProductBarcode;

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
 *   - node_id        string   alcance de nodo del juego de códigos (null = global)       [opc] (W-074)
 *
 * RECONCILIACIÓN (W-073): tras dar de alta/actualizar los códigos del payload, RETIRA los mapeos de este
 * producto que el catálogo ya no incluye (vía {@see BarcodeMappingReconciler}), para que un GTIN que el
 * catálogo quitó deje de resolver a un SKU viejo. Sin reconciliador (default no-op) solo hace el upsert.
 */
final readonly class SyncCatalogBarcodesDispatcher implements MessageDispatcher
{
    public function __construct(
        private CommandBus $commands,
        // Tipo NO nullable con default concreto (PHP 8.1+): el contenedor inyecta el reconciliador real al
        // resolver la clase; `new ...(bus)` a mano cae al no-op. Así NO se dispara la fuga del parámetro
        // nullable del contenedor (memoria container-nullable-dependency-gotcha) y las pruebas puras no
        // tocan la base.
        private BarcodeMappingReconciler $reconciler = new NullBarcodeMappingReconciler,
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
        // Alcance de nodo opcional del evento (W-074): por defecto, mapeo global.
        $nodeId = $this->string($payload, 'node_id');
        $nodeId = $nodeId !== null && $nodeId !== '' ? $nodeId : null;

        // SKU del producto y códigos vigentes (normalizados) que vamos reuniendo para la reconciliación.
        /** @var list<string> $productSkus */
        $productSkus = [];
        /** @var list<string> $currentBarcodes */
        $currentBarcodes = [];
        if ($canonicalSku !== null && $canonicalSku !== '') {
            $productSkus[] = $canonicalSku;
        }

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
                nodeId: $nodeId,
            ));

            $productSkus[] = $sku;
            // El código vigente se compara contra lo almacenado, que está NORMALIZADO (trim + mayúsculas).
            $currentBarcodes[] = ProductBarcode::normalizeBarcode($gtin);
        }

        // Reconciliación: retira los códigos de este producto que ya no vienen en el payload.
        $this->reconciler->reconcile(
            array_values(array_unique($productSkus)),
            array_values(array_unique($currentBarcodes)),
            $nodeId,
        );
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
