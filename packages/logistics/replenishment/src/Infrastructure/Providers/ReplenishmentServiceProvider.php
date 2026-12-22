<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Infrastructure\Providers;

use Illuminate\Support\ServiceProvider;
use Logistics\Replenishment\Application\Command\ApproveSupplyOrder\ApproveSupplyOrder;
use Logistics\Replenishment\Application\Command\ApproveSupplyOrder\ApproveSupplyOrderHandler;
use Logistics\Replenishment\Application\Command\CancelCollectionOrder\CancelCollectionOrder;
use Logistics\Replenishment\Application\Command\CancelCollectionOrder\CancelCollectionOrderHandler;
use Logistics\Replenishment\Application\Command\CancelSupplyOrder\CancelSupplyOrder;
use Logistics\Replenishment\Application\Command\CancelSupplyOrder\CancelSupplyOrderHandler;
use Logistics\Replenishment\Application\Command\CreateCollectionOrder\CreateCollectionOrder;
use Logistics\Replenishment\Application\Command\CreateCollectionOrder\CreateCollectionOrderHandler;
use Logistics\Replenishment\Application\Command\CreateSupplyOrder\CreateSupplyOrder;
use Logistics\Replenishment\Application\Command\CreateSupplyOrder\CreateSupplyOrderHandler;
use Logistics\Replenishment\Application\Command\DispatchCollectionOrder\DispatchCollectionOrder;
use Logistics\Replenishment\Application\Command\DispatchCollectionOrder\DispatchCollectionOrderHandler;
use Logistics\Replenishment\Application\Command\MarkCollectionOrderCompleted\MarkCollectionOrderCompleted;
use Logistics\Replenishment\Application\Command\MarkCollectionOrderCompleted\MarkCollectionOrderCompletedHandler;
use Logistics\Replenishment\Application\Command\MarkSupplyOrderInTransit\MarkSupplyOrderInTransit;
use Logistics\Replenishment\Application\Command\MarkSupplyOrderInTransit\MarkSupplyOrderInTransitHandler;
use Logistics\Replenishment\Application\Command\MarkSupplyOrderReceived\MarkSupplyOrderReceived;
use Logistics\Replenishment\Application\Command\MarkSupplyOrderReceived\MarkSupplyOrderReceivedHandler;
use Logistics\Replenishment\Application\Command\SetPickups\SetPickups;
use Logistics\Replenishment\Application\Command\SetPickups\SetPickupsHandler;
use Logistics\Replenishment\Application\Command\SetSupplyLines\SetSupplyLines;
use Logistics\Replenishment\Application\Command\SetSupplyLines\SetSupplyLinesHandler;
use Logistics\Replenishment\Application\Query\GetCollectionOrder\GetCollectionOrder;
use Logistics\Replenishment\Application\Query\GetCollectionOrder\GetCollectionOrderHandler;
use Logistics\Replenishment\Application\Query\GetSupplyOrder\GetSupplyOrder;
use Logistics\Replenishment\Application\Query\GetSupplyOrder\GetSupplyOrderHandler;
use Logistics\Replenishment\Application\Query\ListCollectionOrders\ListCollectionOrders;
use Logistics\Replenishment\Application\Query\ListCollectionOrders\ListCollectionOrdersHandler;
use Logistics\Replenishment\Application\Query\ListDemandForecasts\ListDemandForecasts;
use Logistics\Replenishment\Application\Query\ListDemandForecasts\ListDemandForecastsHandler;
use Logistics\Replenishment\Application\Query\ListSupplyOrders\ListSupplyOrders;
use Logistics\Replenishment\Application\Query\ListSupplyOrders\ListSupplyOrdersHandler;
use Logistics\Replenishment\Domain\Contract\CollectionOrderRepository;
use Logistics\Replenishment\Domain\Contract\DemandForecastStore;
use Logistics\Replenishment\Domain\Contract\ReorderRuleRepository;
use Logistics\Replenishment\Domain\Contract\SupplyOrderRepository;
use Logistics\Replenishment\Infrastructure\Persistence\Eloquent\ReadStore\EloquentDemandForecastStore;
use Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Repository\EloquentCollectionOrderRepository;
use Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Repository\EloquentReorderRuleRepository;
use Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Repository\EloquentSupplyOrderRepository;
use Logistics\Replenishment\Presentation\Console\AutoReorderCommand;
use Logistics\Replenishment\Presentation\Console\RecomputeDemandForecastsCommand;
use Logistics\Shared\Application\HandlerRegistry;

/**
 * Registro del bounded context Replenishment (reposición/abastecimiento + recojo multi-origen).
 *
 * Se registra explícitamente en bootstrap/providers.php (el package está en dont-discover) para que el
 * orden de registro lo controle siempre el proyecto.
 */
final class ReplenishmentServiceProvider extends ServiceProvider
{
    /**
     * Pares mensaje → handler que este contexto aporta al bus CQRS compartido.
     *
     * @var array<class-string, class-string>
     */
    private const HANDLERS = [
        // Abastecimiento/reposición (SupplyOrder)
        CreateSupplyOrder::class => CreateSupplyOrderHandler::class,
        SetSupplyLines::class => SetSupplyLinesHandler::class,
        ApproveSupplyOrder::class => ApproveSupplyOrderHandler::class,
        MarkSupplyOrderInTransit::class => MarkSupplyOrderInTransitHandler::class,
        MarkSupplyOrderReceived::class => MarkSupplyOrderReceivedHandler::class,
        CancelSupplyOrder::class => CancelSupplyOrderHandler::class,
        GetSupplyOrder::class => GetSupplyOrderHandler::class,
        ListSupplyOrders::class => ListSupplyOrdersHandler::class,

        // Recojo multi-origen (CollectionOrder)
        CreateCollectionOrder::class => CreateCollectionOrderHandler::class,
        SetPickups::class => SetPickupsHandler::class,
        DispatchCollectionOrder::class => DispatchCollectionOrderHandler::class,
        MarkCollectionOrderCompleted::class => MarkCollectionOrderCompletedHandler::class,
        CancelCollectionOrder::class => CancelCollectionOrderHandler::class,
        GetCollectionOrder::class => GetCollectionOrderHandler::class,
        ListCollectionOrders::class => ListCollectionOrdersHandler::class,

        // Track C (C2-evo): lectura del read model de pronóstico de demanda persistido (para el admin).
        ListDemandForecasts::class => ListDemandForecastsHandler::class,
    ];

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../../config/replenishment.php', 'replenishment');

        $this->app->bind(SupplyOrderRepository::class, EloquentSupplyOrderRepository::class);
        $this->app->bind(CollectionOrderRepository::class, EloquentCollectionOrderRepository::class);
        $this->app->bind(ReorderRuleRepository::class, EloquentReorderRuleRepository::class);
        $this->app->bind(DemandForecastStore::class, EloquentDemandForecastStore::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../../../database/migrations');

        $registry = $this->app->make(HandlerRegistry::class);
        foreach (self::HANDLERS as $message => $handler) {
            $registry->register($message, $handler);
        }

        if ($this->app->runningInConsole()) {
            $this->commands([
                AutoReorderCommand::class,
                RecomputeDemandForecastsCommand::class,
            ]);
        }
    }
}
