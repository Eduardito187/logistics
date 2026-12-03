<?php

declare(strict_types=1);

namespace Logistics\Procurement\Infrastructure\Providers;

use Illuminate\Support\ServiceProvider;
use Logistics\Procurement\Application\Command\ActivateSupplier\ActivateSupplier;
use Logistics\Procurement\Application\Command\ActivateSupplier\ActivateSupplierHandler;
use Logistics\Procurement\Application\Command\ApprovePurchaseOrder\ApprovePurchaseOrder;
use Logistics\Procurement\Application\Command\ApprovePurchaseOrder\ApprovePurchaseOrderHandler;
use Logistics\Procurement\Application\Command\CancelPurchaseOrder\CancelPurchaseOrder;
use Logistics\Procurement\Application\Command\CancelPurchaseOrder\CancelPurchaseOrderHandler;
use Logistics\Procurement\Application\Command\ClosePurchaseOrder\ClosePurchaseOrder;
use Logistics\Procurement\Application\Command\ClosePurchaseOrder\ClosePurchaseOrderHandler;
use Logistics\Procurement\Application\Command\CreatePurchaseOrder\CreatePurchaseOrder;
use Logistics\Procurement\Application\Command\CreatePurchaseOrder\CreatePurchaseOrderHandler;
use Logistics\Procurement\Application\Command\ReceivePurchaseOrder\ReceivePurchaseOrder;
use Logistics\Procurement\Application\Command\ReceivePurchaseOrder\ReceivePurchaseOrderHandler;
use Logistics\Procurement\Application\Command\RegisterSupplier\RegisterSupplier;
use Logistics\Procurement\Application\Command\RegisterSupplier\RegisterSupplierHandler;
use Logistics\Procurement\Application\Command\SetPurchaseOrderLines\SetPurchaseOrderLines;
use Logistics\Procurement\Application\Command\SetPurchaseOrderLines\SetPurchaseOrderLinesHandler;
use Logistics\Procurement\Application\Command\SuspendSupplier\SuspendSupplier;
use Logistics\Procurement\Application\Command\SuspendSupplier\SuspendSupplierHandler;
use Logistics\Procurement\Application\Command\UpdateSupplier\UpdateSupplier;
use Logistics\Procurement\Application\Command\UpdateSupplier\UpdateSupplierHandler;
use Logistics\Procurement\Application\Query\GetPurchaseOrder\GetPurchaseOrder;
use Logistics\Procurement\Application\Query\GetPurchaseOrder\GetPurchaseOrderHandler;
use Logistics\Procurement\Application\Query\GetSupplier\GetSupplier;
use Logistics\Procurement\Application\Query\GetSupplier\GetSupplierHandler;
use Logistics\Procurement\Application\Query\ListPurchaseOrders\ListPurchaseOrders;
use Logistics\Procurement\Application\Query\ListPurchaseOrders\ListPurchaseOrdersHandler;
use Logistics\Procurement\Application\Query\ListSuppliers\ListSuppliers;
use Logistics\Procurement\Application\Query\ListSuppliers\ListSuppliersHandler;
use Logistics\Procurement\Domain\Contract\PurchaseOrderRepository;
use Logistics\Procurement\Domain\Contract\SupplierRepository;
use Logistics\Procurement\Infrastructure\Persistence\Eloquent\Repository\EloquentPurchaseOrderRepository;
use Logistics\Procurement\Infrastructure\Persistence\Eloquent\Repository\EloquentSupplierRepository;
use Logistics\Shared\Application\HandlerRegistry;

/**
 * Registro del bounded context Procurement (proveedores + órdenes de compra + recepción de stock propio).
 *
 * Se registra explícitamente en bootstrap/providers.php (el package está en dont-discover) para que el
 * orden de registro lo controle siempre el proyecto.
 */
final class ProcurementServiceProvider extends ServiceProvider
{
    /**
     * Pares mensaje → handler que este contexto aporta al bus CQRS compartido.
     *
     * @var array<class-string, class-string>
     */
    private const HANDLERS = [
        RegisterSupplier::class => RegisterSupplierHandler::class,
        UpdateSupplier::class => UpdateSupplierHandler::class,
        SuspendSupplier::class => SuspendSupplierHandler::class,
        ActivateSupplier::class => ActivateSupplierHandler::class,
        CreatePurchaseOrder::class => CreatePurchaseOrderHandler::class,
        SetPurchaseOrderLines::class => SetPurchaseOrderLinesHandler::class,
        ApprovePurchaseOrder::class => ApprovePurchaseOrderHandler::class,
        ReceivePurchaseOrder::class => ReceivePurchaseOrderHandler::class,
        ClosePurchaseOrder::class => ClosePurchaseOrderHandler::class,
        CancelPurchaseOrder::class => CancelPurchaseOrderHandler::class,
        GetSupplier::class => GetSupplierHandler::class,
        ListSuppliers::class => ListSuppliersHandler::class,
        GetPurchaseOrder::class => GetPurchaseOrderHandler::class,
        ListPurchaseOrders::class => ListPurchaseOrdersHandler::class,
    ];

    public function register(): void
    {
        $this->app->bind(SupplierRepository::class, EloquentSupplierRepository::class);
        $this->app->bind(PurchaseOrderRepository::class, EloquentPurchaseOrderRepository::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../../../database/migrations');

        $registry = $this->app->make(HandlerRegistry::class);
        foreach (self::HANDLERS as $message => $handler) {
            $registry->register($message, $handler);
        }
    }
}
