<?php

declare(strict_types=1);

namespace Logistics\Service\Application\Query\ListServiceOrders;

use Logistics\Shared\Application\Query\Query;

/**
 * Lista órdenes de servicio filtrando por técnico, fecha agendada (Y-m-d) y/o estado (cualquiera nullable =
 * sin filtro). Con `limit` baja LIMIT/OFFSET a SQL y devuelve una página.
 */
final readonly class ListServiceOrders implements Query
{
    public function __construct(
        public ?string $technicianId = null,
        public ?string $scheduledDate = null,
        public ?string $status = null,
        public ?int $limit = null,
        public ?int $offset = null,
    ) {}
}
