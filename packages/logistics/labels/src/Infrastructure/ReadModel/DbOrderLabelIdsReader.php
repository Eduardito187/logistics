<?php

declare(strict_types=1);

namespace Logistics\Labels\Infrastructure\ReadModel;

use Illuminate\Database\Connection;
use Logistics\Labels\Application\Contract\OrderLabelIdsReader;

/**
 * Implementación SQL (solo lectura, por el query builder) de las etiquetas emitidas de un pedido. Lee
 * `labels_emitted` en el contexto dueño del esquema: mismo criterio que antes hacía la puerta de ejecución.
 */
final readonly class DbOrderLabelIdsReader implements OrderLabelIdsReader
{
    public function __construct(
        private Connection $connection,
    ) {}

    public function labelIdsOfOrder(string $orderReference): array
    {
        $ids = [];
        foreach ($this->connection->table('labels_emitted')->where('order_id', $orderReference)->pluck('label_id') as $labelId) {
            $ids[] = (string) $labelId;
        }

        return $ids;
    }
}
