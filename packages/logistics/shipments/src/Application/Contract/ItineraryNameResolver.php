<?php

declare(strict_types=1);

namespace Logistics\Shipments\Application\Contract;

/**
 * Resolutor de NOMBRES legibles para el itinerario (cross-context, sin acoplar el dominio): traduce en lote
 * los ids técnicos de nodo y de transportadora a su nombre, para que la exposición nunca muestre UUID (regla
 * del dueño). El contrato vive en Application; la implementación con query builder vive en Infrastructure
 * (lee `network_nodes` y `carriers` en solo lectura), igual que el resto de lectores del contexto.
 */
interface ItineraryNameResolver
{
    /**
     * Nombres de nodo por id (`network_nodes.name`). Devuelve solo los que existen.
     *
     * @param  list<string>          $nodeIds
     * @return array<string, string>
     */
    public function nodeNames(array $nodeIds): array;

    /**
     * Nombres de transportadora por id (`carriers.name`). Devuelve solo los que existen.
     *
     * @param  list<string>          $carrierIds
     * @return array<string, string>
     */
    public function carrierNames(array $carrierIds): array;
}
