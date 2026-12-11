<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Contract;

use Logistics\Warehouse\Domain\Model\StockTransfer;
use Logistics\Warehouse\Domain\ValueObject\StockTransferId;

/**
 * Puerto de persistencia de las transferencias de stock (lado de ESCRITURA, W-004/W-089). La implementación
 * vive en Infrastructure.
 */
interface StockTransferRepository
{
    public function nextIdentity(): StockTransferId;

    /**
     * Persiste la cabecera de la transferencia.
     */
    public function save(StockTransfer $transfer): void;

    /**
     * ¿Ya existe una transferencia con esa referencia? (clave de idempotencia del traspaso). Dentro de una
     * transacción debe tomar el lock pesimista de la fila para serializar reintentos concurrentes.
     */
    public function existsByRef(string $transferRef): bool;
}
