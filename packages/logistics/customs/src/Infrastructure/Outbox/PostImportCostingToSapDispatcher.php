<?php

declare(strict_types=1);

namespace Logistics\Customs\Infrastructure\Outbox;

use Logistics\Customs\Application\Contract\ImportCostingErp;
use Logistics\Inventory\Infrastructure\Dispatch\GoodsNationalizedStockDispatcher;
use Logistics\Outbox\Application\Contract\MessageDispatcher;
use Logistics\Outbox\Domain\OutboxMessage;

/**
 * Adaptador del outbox que lleva el COSTEO NACIONALIZADO de una importación al ERP/SAP (I-039/I-083):
 *
 *   customs.goods_nationalized  ──►  ImportCostingErp::postNationalizedCosting (costo nacionalizado por línea)
 *
 * El mismo hecho (`customs.goods_nationalized`) ya alimenta a inventory ({@see GoodsNationalizedStockDispatcher});
 * por eso el COORDINADOR lo rutea por ABANICO (ver snippet en el reporte) para que este dispatcher corra en
 * paralelo sin tocar el camino de stock. Reenvía el payload (con el desglose CIF/tributos/landed y los
 * totales) por el puerto {@see ImportCostingErp}, que la Infrastructure manda a SAP por la cola `sap`
 * fire-and-forget. Idempotente/tolerante a reentregas (el outbox reentrega at-least-once).
 */
final readonly class PostImportCostingToSapDispatcher implements MessageDispatcher
{
    private const EVENT = 'customs.goods_nationalized';

    public function __construct(
        private ImportCostingErp $erp,
    ) {}

    public function dispatch(OutboxMessage $message): void
    {
        if ($message->eventName() !== self::EVENT) {
            return;
        }

        $this->erp->postNationalizedCosting($message->payload());
    }
}
