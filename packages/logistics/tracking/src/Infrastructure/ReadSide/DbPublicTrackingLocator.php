<?php

declare(strict_types=1);

namespace Logistics\Tracking\Infrastructure\ReadSide;

use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Query\Builder;
use Logistics\Tracking\Application\Contract\PublicTrackingLocator;

/**
 * Resuelve referencia de pedido → token leyendo por el query builder, en solo lectura y sin acoplar el
 * seguimiento al dominio de shipments (mismo patrón que {@see DbShipmentOrderReferenceReader}).
 *
 * La referencia puede ser el id externo del pedido (normalmente el correlativo numérico del servicio), el
 * UUID del pedido o el UUID del envío. Camino caliente, UNA consulta indexada:
 *
 *   - `tracking_shipments.order_reference` (indexado) cubre el id externo del pedido y, en el flujo de un
 *     solo destino, también el UUID del pedido, porque `order_reference` se deriva del `external_id` del
 *     envío = id del pedido.
 *   - `tracking_shipments.shipment_id` (único) cubre el UUID del envío. SOLO se compara cuando la
 *     referencia tiene forma de UUID: comparar texto libre contra una columna `uuid` dispara un 22P02 en
 *     Postgres (ver memoria postgres-uuid-comparison-safety).
 *
 * Si eso no resuelve (filas sin `order_reference` relleno, o un UUID de pedido que vive solo en
 * `shipments.external_id`), cae a un JOIN con `shipments` (camino frío; las referencias que no resuelven se
 * cachean en negativo, así que un barrido no golpea la base). Varios seguimientos bajo una misma referencia
 * (hermanos de multishipping) se resuelven al más antiguo por `created_at`, igual que
 * `TrackingRepository::findByOrderReference`.
 */
final readonly class DbPublicTrackingLocator implements PublicTrackingLocator
{
    /** Forma canónica de UUID (cualquier versión): guarda antes de comparar contra columnas `uuid`. */
    private const string UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    public function __construct(
        private ConnectionResolverInterface $connections,
    ) {}

    public function tokenForReference(string $reference): ?string
    {
        $ref = trim($reference);
        if ($ref === '') {
            return null;
        }

        $isUuid = preg_match(self::UUID_PATTERN, $ref) === 1;

        $token = $this->tokenFromTracking($ref, $isUuid);
        if ($token !== null) {
            return $token;
        }

        return $this->tokenFromShipments($ref, $isUuid);
    }

    /** Camino caliente: `tracking_shipments` por `order_reference` (y `shipment_id` si la ref es UUID). */
    private function tokenFromTracking(string $ref, bool $isUuid): ?string
    {
        $value = $this->connections->connection()
            ->table('tracking_shipments')
            ->where(static function (Builder $query) use ($ref, $isUuid): void {
                $query->where('order_reference', $ref);
                if ($isUuid) {
                    $query->orWhere('shipment_id', $ref);
                }
            })
            ->orderBy('created_at')
            ->value('token');

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Camino frío: resuelve por `shipments` cuando el seguimiento no trae `order_reference` relleno o la
     * referencia es un UUID de pedido guardado en `shipments.external_id`.
     */
    private function tokenFromShipments(string $ref, bool $isUuid): ?string
    {
        $value = $this->connections->connection()
            ->table('tracking_shipments')
            ->join('shipments', 'shipments.id', '=', 'tracking_shipments.shipment_id')
            ->where(static function (Builder $query) use ($ref, $isUuid): void {
                $query->where('shipments.external_id', $ref)
                    ->orWhere('shipments.order_reference', $ref);
                if ($isUuid) {
                    $query->orWhere('shipments.id', $ref);
                }
            })
            ->orderBy('tracking_shipments.created_at')
            ->value('tracking_shipments.token');

        return is_string($value) && $value !== '' ? $value : null;
    }
}
