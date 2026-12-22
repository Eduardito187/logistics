<?php

declare(strict_types=1);

namespace Logistics\Rules\Presentation\Console;

use Illuminate\Console\Command;
use Logistics\Rules\Application\Query\ListBusinessRules\ListBusinessRules;
use Logistics\Rules\Application\Query\ListRuleEvaluations\ListRuleEvaluations;
use Logistics\Rules\Application\ReadModel\BusinessRuleView;
use Logistics\Rules\Application\ReadModel\RuleEvaluationView;
use Logistics\Rules\Application\Service\RuleEvaluator;
use Logistics\Shared\Application\Query\QueryBus;

/**
 * Lista las reglas definidas y las evaluaciones recientes del registro de auditoría (dry-run). Solo
 * lectura: no cambia nada. Útil para que el operador vea el estado del motor sin entrar al admin.
 */
final class ListBusinessRulesCommand extends Command
{
    protected $signature = 'logistics:rules:list {--event= : Filter by trigger event name} {--limit=20 : Recent evaluations to show}';

    protected $description = 'List configured business rules and recent dry-run evaluations';

    public function handle(QueryBus $queryBus, RuleEvaluator $evaluator): int
    {
        $event = $this->option('event');
        $event = is_string($event) && trim($event) !== '' ? trim($event) : null;

        $this->components->info(sprintf(
            'Rules engine execution: %s (dry-run only in this wave)',
            $evaluator->executeEnabled() ? 'ENABLED flag' : 'DISABLED',
        ));

        /** @var list<BusinessRuleView> $rules */
        $rules = $queryBus->ask(new ListBusinessRules($event));
        $this->table(
            ['Name', 'Trigger', 'Condition', 'Action', 'Priority', 'Active'],
            array_map(static fn (BusinessRuleView $rule): array => [
                $rule->name,
                $rule->triggerEvent,
                self::describeCondition($rule),
                $rule->action['type'],
                (string) $rule->priority,
                $rule->active ? 'yes' : 'no',
            ], $rules),
        );

        $limit = is_numeric($this->option('limit')) ? (int) $this->option('limit') : 20;
        /** @var list<RuleEvaluationView> $evaluations */
        $evaluations = $queryBus->ask(new ListRuleEvaluations(max(1, $limit), $event));
        $this->components->info('Recent evaluations (dry-run audit trail)');
        $this->table(
            ['When', 'Rule', 'Event', 'Matched', 'Would execute', 'Simulated action'],
            array_map(static fn (RuleEvaluationView $evaluation): array => [
                $evaluation->evaluatedAt,
                $evaluation->ruleName,
                $evaluation->eventName,
                $evaluation->matched ? 'yes' : 'no',
                $evaluation->wouldExecute ? 'yes' : 'no',
                $evaluation->simulatedAction ?? '-',
            ], $evaluations),
        );

        return self::SUCCESS;
    }

    private static function describeCondition(BusinessRuleView $rule): string
    {
        $condition = $rule->condition;
        if ($condition['operator'] === 'always') {
            return 'always';
        }

        return trim(sprintf(
            '%s %s %s',
            $condition['field'] ?? '',
            $condition['operator'],
            $condition['value'] ?? '',
        ));
    }
}
