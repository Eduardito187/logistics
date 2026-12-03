<?php

declare(strict_types=1);

namespace Logistics\Customs\Infrastructure\Providers;

use Illuminate\Support\ServiceProvider;
use Logistics\Customs\Application\Command\AlertExpiringDeadlines\AlertExpiringDeadlines;
use Logistics\Customs\Application\Command\AlertExpiringDeadlines\AlertExpiringDeadlinesHandler;
use Logistics\Customs\Application\Command\AttachCustomsDocument\AttachCustomsDocument;
use Logistics\Customs\Application\Command\AttachCustomsDocument\AttachCustomsDocumentHandler;
use Logistics\Customs\Application\Command\CancelBondedEntry\CancelBondedEntry;
use Logistics\Customs\Application\Command\CancelBondedEntry\CancelBondedEntryHandler;
use Logistics\Customs\Application\Command\NationalizeBondedEntry\NationalizeBondedEntry;
use Logistics\Customs\Application\Command\NationalizeBondedEntry\NationalizeBondedEntryHandler;
use Logistics\Customs\Application\Command\RegisterBondedEntry\RegisterBondedEntry;
use Logistics\Customs\Application\Command\RegisterBondedEntry\RegisterBondedEntryHandler;
use Logistics\Customs\Application\Query\GetBondedEntry\GetBondedEntry;
use Logistics\Customs\Application\Query\GetBondedEntry\GetBondedEntryHandler;
use Logistics\Customs\Application\Query\ListBondedEntries\ListBondedEntries;
use Logistics\Customs\Application\Query\ListBondedEntries\ListBondedEntriesHandler;
use Logistics\Customs\Domain\Contract\BondedEntryRepository;
use Logistics\Customs\Infrastructure\Persistence\Eloquent\Repository\EloquentBondedEntryRepository;
use Logistics\Customs\Presentation\Console\AlertExpiringDeadlinesCommand;
use Logistics\Shared\Application\HandlerRegistry;

/**
 * Registro del bounded context Customs (depósito transitorio aduanero: régimen de importación).
 *
 * Se registra explícitamente en bootstrap/providers.php (el package está en dont-discover) para que el
 * orden de registro lo controle siempre el proyecto.
 */
final class CustomsServiceProvider extends ServiceProvider
{
    /**
     * Pares mensaje → handler que este contexto aporta al bus CQRS compartido.
     *
     * @var array<class-string, class-string>
     */
    private const HANDLERS = [
        RegisterBondedEntry::class => RegisterBondedEntryHandler::class,
        AttachCustomsDocument::class => AttachCustomsDocumentHandler::class,
        NationalizeBondedEntry::class => NationalizeBondedEntryHandler::class,
        CancelBondedEntry::class => CancelBondedEntryHandler::class,
        AlertExpiringDeadlines::class => AlertExpiringDeadlinesHandler::class,
        GetBondedEntry::class => GetBondedEntryHandler::class,
        ListBondedEntries::class => ListBondedEntriesHandler::class,
    ];

    public function register(): void
    {
        $this->app->bind(BondedEntryRepository::class, EloquentBondedEntryRepository::class);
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
                AlertExpiringDeadlinesCommand::class,
            ]);
        }
    }
}
