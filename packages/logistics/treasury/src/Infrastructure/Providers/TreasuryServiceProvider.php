<?php

declare(strict_types=1);

namespace Logistics\Treasury\Infrastructure\Providers;

use Illuminate\Support\ServiceProvider;
use Logistics\Shared\Application\HandlerRegistry;
use Logistics\Treasury\Application\Command\ReconcileCashSession\ReconcileCashSession;
use Logistics\Treasury\Application\Command\ReconcileCashSession\ReconcileCashSessionHandler;
use Logistics\Treasury\Application\Query\GetCashSession\GetCashSession;
use Logistics\Treasury\Application\Query\GetCashSession\GetCashSessionHandler;
use Logistics\Treasury\Application\Query\ListCashSessions\ListCashSessions;
use Logistics\Treasury\Application\Query\ListCashSessions\ListCashSessionsHandler;
use Logistics\Treasury\Domain\Contract\CashSessionRepository;
use Logistics\Treasury\Infrastructure\Persistence\Eloquent\Repository\EloquentCashSessionRepository;

/**
 * Registro del bounded context Treasury (caja/tesorería: conciliación del COD cobrado por jornada).
 *
 * Se registra explícitamente en bootstrap/providers.php (el package está en dont-discover) para que el
 * orden de registro lo controle siempre el proyecto. El adaptador de entrada CashCollectionDispatcher se
 * cablea en el fanout del outbox (logistics-outbox.php) junto al reactor de carriers; el contenedor lo
 * resuelve solo (su única dependencia, el repositorio, se liga aquí).
 */
final class TreasuryServiceProvider extends ServiceProvider
{
    /**
     * Pares mensaje → handler que este contexto aporta al bus CQRS compartido.
     *
     * @var array<class-string, class-string>
     */
    private const HANDLERS = [
        ReconcileCashSession::class => ReconcileCashSessionHandler::class,
        GetCashSession::class => GetCashSessionHandler::class,
        ListCashSessions::class => ListCashSessionsHandler::class,
    ];

    public function register(): void
    {
        $this->app->bind(CashSessionRepository::class, EloquentCashSessionRepository::class);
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
