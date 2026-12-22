<?php

declare(strict_types=1);

namespace Logistics\Rules\Infrastructure\Providers;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\ServiceProvider;
use Logistics\Rules\Application\Command\ActivateBusinessRule\ActivateBusinessRule;
use Logistics\Rules\Application\Command\ActivateBusinessRule\ActivateBusinessRuleHandler;
use Logistics\Rules\Application\Command\DeactivateBusinessRule\DeactivateBusinessRule;
use Logistics\Rules\Application\Command\DeactivateBusinessRule\DeactivateBusinessRuleHandler;
use Logistics\Rules\Application\Command\DefineBusinessRule\DefineBusinessRule;
use Logistics\Rules\Application\Command\DefineBusinessRule\DefineBusinessRuleHandler;
use Logistics\Rules\Application\Command\DeleteBusinessRule\DeleteBusinessRule;
use Logistics\Rules\Application\Command\DeleteBusinessRule\DeleteBusinessRuleHandler;
use Logistics\Rules\Application\Command\UpdateBusinessRule\UpdateBusinessRule;
use Logistics\Rules\Application\Command\UpdateBusinessRule\UpdateBusinessRuleHandler;
use Logistics\Rules\Application\Query\GetBusinessRule\GetBusinessRule;
use Logistics\Rules\Application\Query\GetBusinessRule\GetBusinessRuleHandler;
use Logistics\Rules\Application\Query\ListBusinessRules\ListBusinessRules;
use Logistics\Rules\Application\Query\ListBusinessRules\ListBusinessRulesHandler;
use Logistics\Rules\Application\Query\ListRuleEvaluations\ListRuleEvaluations;
use Logistics\Rules\Application\Query\ListRuleEvaluations\ListRuleEvaluationsHandler;
use Logistics\Rules\Application\Service\RuleEvaluator;
use Logistics\Rules\Domain\Contract\BusinessRuleRepository;
use Logistics\Rules\Domain\Contract\RuleEvaluationLog;
use Logistics\Rules\Infrastructure\Outbox\RuleEngineEvaluationObserver;
use Logistics\Rules\Infrastructure\Persistence\Eloquent\Repository\EloquentBusinessRuleRepository;
use Logistics\Rules\Infrastructure\Persistence\Eloquent\Repository\EloquentRuleEvaluationLog;
use Logistics\Rules\Presentation\Console\ListBusinessRulesCommand;
use Logistics\Rules\Presentation\Console\SimulateRuleEvaluationCommand;
use Logistics\Shared\Application\HandlerRegistry;
use Logistics\Shared\Domain\Clock\Clock;

/**
 * Registro del bounded context Rules (motor de reglas de negocio configurable, B7). Se registra a mano
 * en bootstrap/providers.php (el package está en dont-discover) para que el orden lo controle el proyecto.
 *
 * SEGURIDAD: el motor evalúa y audita en modo simulación; NUNCA ejecuta en esta ola. El enganche al bus
 * de eventos es un OutboxObserver (aislado del despacho), auto-registrado acá sin editar la config del
 * outbox.
 */
final class RulesServiceProvider extends ServiceProvider
{
    /**
     * Pares mensaje → handler que este contexto aporta al bus CQRS compartido.
     *
     * @var array<class-string, class-string>
     */
    private const HANDLERS = [
        // Escritura (CRUD de reglas por el bus).
        DefineBusinessRule::class => DefineBusinessRuleHandler::class,
        UpdateBusinessRule::class => UpdateBusinessRuleHandler::class,
        ActivateBusinessRule::class => ActivateBusinessRuleHandler::class,
        DeactivateBusinessRule::class => DeactivateBusinessRuleHandler::class,
        DeleteBusinessRule::class => DeleteBusinessRuleHandler::class,

        // Lectura.
        ListBusinessRules::class => ListBusinessRulesHandler::class,
        GetBusinessRule::class => GetBusinessRuleHandler::class,
        ListRuleEvaluations::class => ListRuleEvaluationsHandler::class,
    ];

    /**
     * Puerto de repositorio → implementación Eloquent.
     *
     * @var array<class-string, class-string>
     */
    private const REPOSITORIES = [
        BusinessRuleRepository::class => EloquentBusinessRuleRepository::class,
        RuleEvaluationLog::class => EloquentRuleEvaluationLog::class,
    ];

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../../config/logistics-rules.php', 'logistics-rules');

        foreach (self::REPOSITORIES as $contract => $implementation) {
            $this->app->bind($contract, $implementation);
        }

        // El evaluador recibe el interruptor maestro de ejecución desde la config (default false). El
        // Domain/Application no leen helpers globales: la composición del flag vive acá, en el provider.
        $this->app->bind(RuleEvaluator::class, function (Container $app): RuleEvaluator {
            /** @var Config $config */
            $config = $app->make(Config::class);

            return new RuleEvaluator(
                $app->make(BusinessRuleRepository::class),
                $app->make(RuleEvaluationLog::class),
                $app->make(Clock::class),
                (bool) $config->get('logistics-rules.execute', false),
            );
        });

        // El observer se resuelve del contenedor con el evaluador inyectado.
        $this->app->bind(RuleEngineEvaluationObserver::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../../../database/migrations');

        $registry = $this->app->make(HandlerRegistry::class);
        foreach (self::HANDLERS as $message => $handler) {
            $registry->register($message, $handler);
        }

        // Engancha el evaluador dry-run al relay del outbox como OBSERVADOR (nunca afecta el despacho).
        $this->pushOutboxObserver(RuleEngineEvaluationObserver::class);

        if ($this->app->runningInConsole()) {
            $this->commands([
                ListBusinessRulesCommand::class,
                SimulateRuleEvaluationCommand::class,
            ]);
        }
    }

    /**
     * Agrega el observer a `logistics-outbox.observers` sin pisar los que ya estén (idempotente) y sin
     * editar el archivo de config del outbox. Mismo patrón que warehouse/sap-connector.
     *
     * @param class-string $observer
     */
    private function pushOutboxObserver(string $observer): void
    {
        /** @var Config $config */
        $config = $this->app->make(Config::class);

        $observers = array_values((array) $config->get('logistics-outbox.observers', []));
        if (!in_array($observer, $observers, true)) {
            $observers[] = $observer;
            $config->set('logistics-outbox.observers', $observers);
        }
    }
}
