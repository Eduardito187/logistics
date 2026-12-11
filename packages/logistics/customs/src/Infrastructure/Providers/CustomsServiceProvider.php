<?php

declare(strict_types=1);

namespace Logistics\Customs\Infrastructure\Providers;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\ServiceProvider;
use Logistics\Customs\Application\Command\AbandonBondedEntry\AbandonBondedEntry;
use Logistics\Customs\Application\Command\AbandonBondedEntry\AbandonBondedEntryHandler;
use Logistics\Customs\Application\Command\AlertExpiringDeadlines\AlertExpiringDeadlines;
use Logistics\Customs\Application\Command\AlertExpiringDeadlines\AlertExpiringDeadlinesHandler;
use Logistics\Customs\Application\Command\AttachCustomsDocument\AttachCustomsDocument;
use Logistics\Customs\Application\Command\AttachCustomsDocument\AttachCustomsDocumentHandler;
use Logistics\Customs\Application\Command\CancelBondedEntry\CancelBondedEntry;
use Logistics\Customs\Application\Command\CancelBondedEntry\CancelBondedEntryHandler;
use Logistics\Customs\Application\Command\NationalizeBondedEntry\NationalizeBondedEntry;
use Logistics\Customs\Application\Command\NationalizeBondedEntry\NationalizeBondedEntryHandler;
use Logistics\Customs\Application\Command\PartiallyNationalizeBondedEntry\PartiallyNationalizeBondedEntry;
use Logistics\Customs\Application\Command\PartiallyNationalizeBondedEntry\PartiallyNationalizeBondedEntryHandler;
use Logistics\Customs\Application\Command\PresentImportDeclaration\PresentImportDeclaration;
use Logistics\Customs\Application\Command\PresentImportDeclaration\PresentImportDeclarationHandler;
use Logistics\Customs\Application\Command\RegisterBondedEntry\RegisterBondedEntry;
use Logistics\Customs\Application\Command\RegisterBondedEntry\RegisterBondedEntryHandler;
use Logistics\Customs\Application\Contract\ImportCostingErp;
use Logistics\Customs\Application\Query\GetBondedEntry\GetBondedEntry;
use Logistics\Customs\Application\Query\GetBondedEntry\GetBondedEntryHandler;
use Logistics\Customs\Application\Query\GetBondedEntryByReference\GetBondedEntryByReference;
use Logistics\Customs\Application\Query\GetBondedEntryByReference\GetBondedEntryByReferenceHandler;
use Logistics\Customs\Application\Query\ListBondedEntries\ListBondedEntries;
use Logistics\Customs\Application\Query\ListBondedEntries\ListBondedEntriesHandler;
use Logistics\Customs\Application\Query\ListBondedEntriesPage\ListBondedEntriesPage;
use Logistics\Customs\Application\Query\ListBondedEntriesPage\ListBondedEntriesPageHandler;
use Logistics\Customs\Application\Service\ImportCostingResolver;
use Logistics\Customs\Domain\Contract\BondedEntryRepository;
use Logistics\Customs\Domain\Service\ImportLandedCostCalculator;
use Logistics\Customs\Infrastructure\Erp\LoggingImportCostingErp;
use Logistics\Customs\Infrastructure\Outbox\OpenBondedEntryOnImportReceived;
use Logistics\Customs\Infrastructure\Persistence\Eloquent\Repository\EloquentBondedEntryRepository;
use Logistics\Customs\Presentation\Console\AlertExpiringDeadlinesCommand;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\HandlerRegistry;
use Logistics\Shared\Domain\Clock\Clock;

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
        PresentImportDeclaration::class => PresentImportDeclarationHandler::class,
        NationalizeBondedEntry::class => NationalizeBondedEntryHandler::class,
        PartiallyNationalizeBondedEntry::class => PartiallyNationalizeBondedEntryHandler::class,
        CancelBondedEntry::class => CancelBondedEntryHandler::class,
        AbandonBondedEntry::class => AbandonBondedEntryHandler::class,
        AlertExpiringDeadlines::class => AlertExpiringDeadlinesHandler::class,
        GetBondedEntry::class => GetBondedEntryHandler::class,
        GetBondedEntryByReference::class => GetBondedEntryByReferenceHandler::class,
        ListBondedEntries::class => ListBondedEntriesHandler::class,
        ListBondedEntriesPage::class => ListBondedEntriesPageHandler::class,
    ];

    public function register(): void
    {
        // Config del contexto (tasas de tributos, base de prorrateo, plazo del régimen). Defaults sensatos
        // Bolivia; las TASAS exactas las confirma el dueño (config/env, no hardcode por producto).
        $this->mergeConfigFrom(__DIR__.'/../../../config/logistics-customs.php', 'logistics-customs');

        $this->app->bind(BondedEntryRepository::class, EloquentBondedEntryRepository::class);

        // Resolutor del costeo nacionalizado: arma tasas + base de prorrateo desde la config y corre el
        // servicio de dominio PURO. El dominio no lee config (se mantiene extraíble a microservicio).
        $this->app->bind(ImportCostingResolver::class, static function ($app): ImportCostingResolver {
            /** @var Config $config */
            $config = $app->make(Config::class);
            /** @var array<string, mixed> $customs */
            $customs = $config->get('logistics-customs', []);

            return new ImportCostingResolver($app->make(ImportLandedCostCalculator::class), $customs);
        });

        // Puerto de costeo → ERP/SAP (I-039/I-083): binding por defecto que solo loguea. El conector SAP real
        // lo reemplaza cuando exponga su adaptador (customs no depende del package sap-connector).
        $this->app->bind(ImportCostingErp::class, LoggingImportCostingErp::class);

        // Reactor procurement → customs (I-081): abre la entrada bonded al recibir una OC de importación.
        // Necesita el plazo del régimen por defecto de la config, así que se liga explícitamente.
        $this->app->bind(OpenBondedEntryOnImportReceived::class, static function ($app): OpenBondedEntryOnImportReceived {
            /** @var Config $config */
            $config = $app->make(Config::class);

            return new OpenBondedEntryOnImportReceived(
                $app->make(CommandBus::class),
                $app->make(Clock::class),
                (int) $config->get('logistics-customs.bonded.default_regime_days', 60),
            );
        });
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
