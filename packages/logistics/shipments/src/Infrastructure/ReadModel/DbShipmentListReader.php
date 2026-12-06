<?php

declare(strict_types=1);

namespace Logistics\Shipments\Infrastructure\ReadModel;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Logistics\Shipments\Application\Contract\ShipmentListReader;
use Logistics\Shipments\Application\ReadModel\ShipmentLineView;
use Logistics\Shipments\Application\ReadModel\ShipmentListFilter;
use Logistics\Shipments\Application\ReadModel\ShipmentPage;
use Logistics\Shipments\Application\ReadModel\ShipmentView;
use Logistics\Shipments\Domain\ValueObject\AddressConfidenceLevel;
use Logistics\Shipments\Infrastructure\Persistence\Eloquent\ShipmentLineRecord;
use Logistics\Shipments\Infrastructure\Persistence\Eloquent\ShipmentRecord;

/**
 * Implementación SQL del lado de lectura del listado de envíos (CQRS).
 *
 * Empuja TODOS los filtros a la base (WHERE indexables) y arma los ShipmentView directamente desde las
 * filas, sin reconstruir el agregado ni tocar la tabla de bultos. Dos consultas acotadas a la página
 * pedida —cabeceras + sus líneas por whereIn— en vez de materializar la tabla completa.
 *
 * ShipmentRecord/ShipmentLineRecord son el mapeo de filas de Infrastructure (no el agregado de Domain):
 * usarlos aquí no viola la separación de capas y mantiene el tipado para el análisis estático.
 */
final class DbShipmentListReader implements ShipmentListReader
{
    public function list(
        ShipmentListFilter $filter = new ShipmentListFilter,
        ?int $limit = null,
        ?int $offset = null,
    ): array {
        // Orden estable por id (UUID v7 = orden temporal), igual que el listado histórico.
        $query = $this->filtered($filter)
            ->orderBy('id');

        if ($offset !== null) {
            $query->offset($offset);
        }
        if ($limit !== null) {
            $query->limit($limit);
        }

        /** @var Collection<int, ShipmentRecord> $records */
        $records = $query->get();

        return $this->toViews($records);
    }

    public function listKeyset(
        int $limit,
        ?string $afterId = null,
        ShipmentListFilter $filter = new ShipmentListFilter,
    ): ShipmentPage {
        $query = $this->filtered($filter);

        // Keyset: avanza por el último id visto en vez de OFFSET. `id > $afterId` se apoya en el índice de
        // la PK (UUID v7, orden temporal), así la página profunda no escanea-y-descarta.
        if ($afterId !== null && $afterId !== '') {
            $query->where('id', '>', $afterId);
        }

        // Se pide un elemento de más para saber si hay página siguiente, sin COUNT(*) del universo.
        $pageSize = max(1, $limit);
        /** @var Collection<int, ShipmentRecord> $records */
        $records = $query->orderBy('id')->limit($pageSize + 1)->get();

        $hasMore = $records->count() > $pageSize;
        $pageRecords = $hasMore ? $records->take($pageSize) : $records;

        $nextCursor = null;
        if ($hasMore) {
            $last = $pageRecords->last();
            $nextCursor = $last instanceof ShipmentRecord ? $last->id : null;
        }

        return new ShipmentPage($this->toViews($pageRecords), $nextCursor);
    }

    public function count(ShipmentListFilter $filter = new ShipmentListFilter): int
    {
        // COUNT(*) acotado al filtro (no toca la tabla de líneas ni reconstruye agregados).
        return $this->filtered($filter)
            ->count();
    }

    /**
     * Query base con los filtros calientes empujados a SQL (predicados indexables), combinados con AND.
     * Compartida por list()/count()/listKeyset() para no duplicar la forma del WHERE.
     *
     * @return Builder<ShipmentRecord>
     */
    private function filtered(ShipmentListFilter $filter): Builder
    {
        $query = ShipmentRecord::query();

        // Conjunto cerrado de envíos (consulta de pedidos): whereIn sobre la PK.
        if ($filter->shipmentIds !== null) {
            $query->whereIn('id', $filter->shipmentIds);
        }
        if ($filter->status !== null) {
            $query->where('status', $filter->status);
        }
        if ($filter->source !== null) {
            $query->where('source', $filter->source);
        }
        if ($filter->destinationNodeId !== null) {
            $query->where('destination_node_id', $filter->destinationNodeId);
        }
        if ($filter->lowConfidenceOnly) {
            $query->where('address_confidence_level', AddressConfidenceLevel::Low->value);
        }
        // Rango de fecha prometida (columna indexada `delivery_date`, ambos extremos inclusive). Un envío
        // sin fecha no cumple ninguna cota (comparar con NULL es falso), que es lo esperado.
        if ($filter->deliveryDateFrom !== null) {
            $query->where('delivery_date', '>=', $filter->deliveryDateFrom);
        }
        if ($filter->deliveryDateTo !== null) {
            $query->where('delivery_date', '<=', $filter->deliveryDateTo);
        }
        // Varios estados a la vez (IN sobre la columna indexada `status`).
        if ($filter->statuses !== null && $filter->statuses !== []) {
            $query->whereIn('status', $filter->statuses);
        }
        // Modalidad de entrega derivada del tipo del nodo destino (subconsulta a la tabla chica de nodos).
        if ($filter->deliveryMode !== null) {
            ShipmentSqlFilters::deliveryMode($query->getQuery(), $filter->deliveryMode);
        }
        // Pendientes de preparar (#1b): asignados sin escaneo PREPARATION (NOT EXISTS indexado).
        if ($filter->pendingPreparation) {
            ShipmentSqlFilters::pendingPreparation($query->getQuery());
        }
        // Búsqueda por código de pedido, nombre o documento del cliente.
        if ($filter->search !== null && trim($filter->search) !== '') {
            ShipmentSqlFilters::search($query->getQuery(), $filter->search, $filter->searchCustomerData);
        }
        // Solo los que ya están en la tienda listos para retirar.
        if ($filter->readyForPickup) {
            ShipmentSqlFilters::readyForPickup($query->getQuery());
        }
        // Ciudad: código de departamento (destino) o texto libre contra la ciudad / dirección.
        if ($filter->city !== null && trim($filter->city) !== '') {
            ShipmentSqlFilters::city($query->getQuery(), $filter->city);
        }
        // Asignados a un vehículo.
        if ($filter->vehicleId !== null && $filter->vehicleId !== '') {
            ShipmentSqlFilters::assignedToVehicle($query->getQuery(), $filter->vehicleId);
        }

        // Alcance por rol de quien lista (regla única: ShipmentSqlFilters::scope).
        if ($filter->scope !== null) {
            ShipmentSqlFilters::scope($query->getQuery(), $filter->scope);
        }

        return $query;
    }

    /**
     * Arma los ShipmentView de un conjunto de filas, cargando sus líneas en UNA sola consulta (sin N+1).
     *
     * @param  Collection<int, ShipmentRecord> $records
     * @return list<ShipmentView>
     */
    private function toViews(Collection $records): array
    {
        if ($records->isEmpty()) {
            return [];
        }

        $shipmentIds = $records->map(static fn (ShipmentRecord $record): string => $record->id)->values()->all();
        $linesByShipment = $this->linesFor($shipmentIds);

        $views = [];
        foreach ($records as $record) {
            $views[] = $this->toView($record, $linesByShipment[$record->id] ?? []);
        }

        return $views;
    }

    /**
     * Carga en UNA sola consulta las líneas de todos los envíos de la página y las agrupa por envío,
     * para evitar el N+1. Las líneas van ordenadas por id (orden de inserción, UUID v7).
     *
     * @param  array<int, string>                    $shipmentIds
     * @return array<string, list<ShipmentLineView>>
     */
    private function linesFor(array $shipmentIds): array
    {
        /** @var Collection<int, ShipmentLineRecord> $lineRecords */
        $lineRecords = ShipmentLineRecord::query()
            ->whereIn('shipment_id', $shipmentIds)
            ->orderBy('id')
            ->get();

        $grouped = [];
        foreach ($lineRecords as $line) {
            $hasPrice = $line->unit_price !== null;

            $grouped[$line->shipment_id][] = new ShipmentLineView(
                $line->id,
                $line->sku,
                $line->product_name,
                $line->quantity,
                $line->product_image_url,
                $hasPrice ? (float) $line->unit_price : null,
                $hasPrice ? ($line->unit_price_currency ?? 'BOB') : null,
            );
        }

        return $grouped;
    }

    /**
     * @param list<ShipmentLineView> $lines
     */
    private function toView(ShipmentRecord $record, array $lines): ShipmentView
    {
        return ShipmentView::fromPrimitives(
            $record->id,
            $record->source,
            $record->external_id,
            $record->customer_name,
            $record->customer_document_id,
            $record->customer_phone,
            $record->customer_email,
            $record->address_text,
            $record->address_reference,
            $record->lat !== null ? (float) $record->lat : null,
            $record->lng !== null ? (float) $record->lng : null,
            $record->address_confidence,
            $record->address_confidence_level,
            $record->status,
            $record->delivery_date,
            $record->delivery_window_start,
            $record->delivery_window_end,
            $record->destination_node_id,
            $lines,
            is_string($record->customer_id) ? $record->customer_id : null,
            $record->transport_mode,
            is_string($record->business_account_id) ? $record->business_account_id : null,
            $record->cod_amount_cents !== null ? (int) $record->cod_amount_cents : null,
            is_string($record->cod_currency) ? $record->cod_currency : null,
            $record->service_level,
            $record->sla_minutes !== null ? (int) $record->sla_minutes : null,
        );
    }
}
