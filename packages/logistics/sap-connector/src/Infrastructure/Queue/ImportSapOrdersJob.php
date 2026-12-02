<?php

declare(strict_types=1);

namespace Logistics\SapConnector\Infrastructure\Queue;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Logistics\SapConnector\Application\Command\ImportSapOrders\ImportSapOrders;
use Logistics\SapConnector\Application\Command\ImportSapOrders\ImportSapOrdersHandler;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Job de la cola `sap`: lee los pedidos pendientes de SAP, los traduce al modelo propio y los ingresa como
 * envíos reales por el bus (ImportSapOrders cierra el circuito), fuera del request que lo pidió. El log deja
 * la cantidad de pedidos ingresados. Idempotente: reimportar los mismos no duplica envíos (clave
 * (source='SAP', externalId del pedido SAP)).
 *
 * NUNCA lanza: un SAP caído o un pedido intraducible queda en el log y no afecta a nadie.
 */
final class ImportSapOrdersJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 100;

    /** Ventana de unicidad (segundos): pedidos repetidos se colapsan en una sola lectura. */
    public int $uniqueFor = 300;

    public function handle(ImportSapOrdersHandler $handler, LoggerInterface $logger): void
    {
        try {
            $handler->handle(new ImportSapOrders);

            $logger->info('SAP orders import finished', ['orders' => count($handler->importedOrders())]);
            // Cada pedido ya se ingresó como envío real por el bus dentro de handle() (idempotente).
        } catch (Throwable $error) {
            $logger->warning('SAP orders import failed', ['error' => $error->getMessage()]);
        }
    }
}
