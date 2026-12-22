<?php

declare(strict_types=1);

namespace Logistics\Rules\Presentation\Console;

use Illuminate\Console\Command;
use Logistics\Rules\Application\ReadModel\RuleEvaluationView;
use Logistics\Rules\Application\Service\RuleEvaluator;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Corre el evaluador en modo simulación (dry-run) contra un evento sintético, sin pasar por el outbox:
 * ideal para que el operador pruebe «qué haría» una regla antes de activarla. Registra la evaluación en
 * la auditoría (es un dry-run genuino, con su traza), pero NUNCA despacha la acción.
 */
final class SimulateRuleEvaluationCommand extends Command
{
    protected $signature = 'logistics:rules:simulate {event : Trigger event name, e.g. execution.delivery_failed} {--payload= : JSON object with the event payload}';

    protected $description = 'Dry-run the rules engine against a synthetic event (records audit, never dispatches)';

    public function handle(RuleEvaluator $evaluator): int
    {
        $event = $this->argument('event');
        if (!is_string($event) || trim($event) === '') {
            $this->components->error('A trigger event name is required.');

            return self::INVALID;
        }
        $event = trim($event);

        $payload = $this->parsePayload();
        if ($payload === null) {
            $this->components->error('The --payload option must be a JSON object.');

            return self::INVALID;
        }

        $eventId = Uuid::generate()->value;
        $this->components->info(sprintf(
            'Simulating "%s" (eventId %s) — execution is %s; this NEVER dispatches.',
            $event,
            $eventId,
            $evaluator->executeEnabled() ? 'flag-ENABLED but inert this wave' : 'DISABLED',
        ));

        $evaluations = $evaluator->evaluate($event, $payload, $eventId);
        if ($evaluations === []) {
            $this->components->warn('No rules are configured for this trigger event.');

            return self::SUCCESS;
        }

        $this->table(
            ['Rule', 'Matched', 'Would execute', 'Simulated action'],
            array_map(static fn (RuleEvaluationView $evaluation): array => [
                $evaluation->ruleName,
                $evaluation->matched ? 'yes' : 'no',
                $evaluation->wouldExecute ? 'yes' : 'no',
                $evaluation->simulatedAction ?? '-',
            ], $evaluations),
        );

        return self::SUCCESS;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function parsePayload(): ?array
    {
        $raw = $this->option('payload');
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return null;
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }
}
