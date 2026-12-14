<?php

declare(strict_types=1);

namespace Logistics\Labels\Application\Contract;

use Logistics\Labels\Infrastructure\ReadModel\DbOrderLabelIdsReader;

/**
 * Lado de LECTURA (CQRS) de las etiquetas emitidas de un pedido: devuelve sus `label_id`. Lo consume la
 * auditoría del ciclo de vida al reasignar un pedido a otro camión (ejecución), sin que esa Presentation lea
 * `labels_emitted` directo (meta «extraíble a microservicio»). Implementación SQL en
 * {@see DbOrderLabelIdsReader}.
 */
interface OrderLabelIdsReader
{
    /**
     * `label_id` de todas las etiquetas emitidas del pedido (por `order_id`). Lista vacía si no hay ninguna.
     *
     * @return list<string>
     */
    public function labelIdsOfOrder(string $orderReference): array;
}
