<?php

declare(strict_types=1);

namespace Logistics\Execution\Infrastructure\ReadModel;

use Illuminate\Database\ConnectionInterface;
use Logistics\Execution\Application\Contract\DeliveryReferenceReader;
use Throwable;

/**
 * Lee la referencia legible del envío (pedido/cliente/dirección) desde `shipments` por el query builder,
 * en solo lectura y en lote (whereIn), sin acoplar Ejecución al dominio de shipments. El "pedido" es el
 * `external_id` del envío (código legible del pedido de origen), no su UUID. Tolerante a datos/tabla
 * ausentes: devuelve nulls.
 */
final readonly class DbDeliveryReferenceReader implements DeliveryReferenceReader
{
    public function __construct(
        private ConnectionInterface $connection,
    ) {}

    public function forShipmentIds(array $shipmentIds): array
    {
        $ids = array_values(array_unique(array_filter(
            $shipmentIds,
            static fn (string $id): bool => trim($id) !== '',
        )));
        if ($ids === []) {
            return [];
        }

        try {
            $rows = $this->connection->table('shipments')
                ->whereIn('id', $ids)
                ->get(['id', 'order_reference', 'external_id', 'customer_name', 'address_text', 'cod_amount_cents', 'cod_currency']);
        } catch (Throwable) {
            return [];
        }

        $result = [];
        foreach ($rows as $row) {
            $result[(string) $row->id] = [
                // La ORDEN (order_reference) y no el id externo: en multishipping el hermano de retiro lleva
                // "{orden}#n:{nodo}" como id externo, que no es lo que el chofer/preparador reconoce. Filas
                // viejas sin order_reference caen al id externo.
                'order_reference' => self::str($row->order_reference ?? null) ?? self::str($row->external_id ?? null),
                'customer_name' => self::str($row->customer_name ?? null),
                'address' => self::str($row->address_text ?? null),
                // Cobro contra entrega (COD) adeudado por el envío: monto en centavos y moneda, para que el POD
                // de la app autocomplete el cobro. Null = sin COD.
                'cod_amount_cents' => is_numeric($row->cod_amount_cents ?? null) ? (int) $row->cod_amount_cents : null,
                'cod_currency' => self::str($row->cod_currency ?? null) !== null ? strtoupper((string) self::str($row->cod_currency ?? null)) : null,
            ];
        }

        return $result;
    }

    /** Normaliza a string no vacío o null. */
    private static function str(mixed $value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
