<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Dispatch;

/**
 * Colaborador del {@see SyncCatalogBarcodesDispatcher} que RETIRA los mapeos código→SKU obsoletos cuando el
 * catálogo (fuente de verdad) publica el juego vigente de códigos de un producto.
 *
 * El dispatcher da de alta/actualiza los códigos del payload (upsert idempotente); este reconciliador cierra
 * el ciclo borrando los que YA NO vienen, para que un GTIN que el catálogo quitó deje de resolver a un SKU
 * viejo. Es un contrato de infraestructura (no de dominio) a propósito: el adaptador sigue siendo extraíble
 * a microservicio y la implementación de prueba puede ser un espía sin base de datos.
 */
interface BarcodeMappingReconciler
{
    /**
     * Retira los mapeos obsoletos de un producto: las filas que apuntan a alguno de sus SKU pero cuyo código
     * (normalizado) ya no está en el juego vigente del catálogo. Idempotente y tolerante.
     *
     * @param  list<string> $productSkus     SKU del producto (canónico + concretos del payload)
     * @param  list<string> $currentBarcodes códigos normalizados que SÍ vienen en el payload (se conservan)
     * @param  ?string      $nodeId          alcance de nodo del evento (null = mapeos globales)
     * @return int          número de mapeos retirados
     */
    public function reconcile(array $productSkus, array $currentBarcodes, ?string $nodeId): int;
}
