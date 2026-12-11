<?php

declare(strict_types=1);

namespace Logistics\Customs\Infrastructure\Erp;

use Logistics\Customs\Application\Contract\ImportCostingErp;
use Psr\Log\LoggerInterface;

/**
 * Implementación por defecto del puerto {@see ImportCostingErp}: deja constancia del costeo nacionalizado
 * en el log (sin acoplar customs a SAP). El conector SAP real reemplaza este binding cuando exponga su
 * adaptador; así customs queda listo (I-039/I-083) sin depender del package sap-connector (extraíble).
 */
final readonly class LoggingImportCostingErp implements ImportCostingErp
{
    public function __construct(
        private ?LoggerInterface $logger = null,
    ) {}

    public function postNationalizedCosting(array $costing): void
    {
        $this->logger?->info('Costeo nacionalizado listo para SAP (binding por defecto: solo log)', [
            'bonded_entry_id' => $costing['bonded_entry_id'] ?? null,
            'reference' => $costing['reference'] ?? null,
            'purchase_order_id' => $costing['purchase_order_id'] ?? null,
            'cost_totals' => $costing['cost_totals'] ?? [],
        ]);
    }
}
