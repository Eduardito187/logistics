<?php

declare(strict_types=1);

namespace Logistics\Rules\Application\Service;

use Logistics\Rules\Application\ReadModel\RuleEvaluationView;
use Logistics\Rules\Domain\Contract\BusinessRuleRepository;
use Logistics\Rules\Domain\Contract\RuleEvaluationLog;
use Logistics\Rules\Domain\Model\BusinessRule;
use Logistics\Rules\Domain\Model\RuleEvaluation;
use Logistics\Shared\Domain\Clock\Clock;

/**
 * EVALUADOR EN MODO SIMULACIÓN (DRY-RUN). Dado un evento (nombre + payload), busca las reglas cuyo
 * disparador coincide, evalúa su condición y REGISTRA en el log de auditoría (append-only) qué HARÍA
 * cada una — pero NO despacha NINGUNA acción.
 *
 * POR QUÉ NUNCA EJECUTA EN ESTA OLA (humano en el lazo):
 *  1. No existe en el código ningún camino que despache la acción: el evaluador solo appendea auditoría.
 *  2. El flag maestro `$executeEnabled` (RULES_ENGINE_EXECUTE) está en FALSE por defecto. Aunque se
 *     encienda, hoy solo alimenta el campo informativo `wouldExecute` del registro; no habilita despacho.
 *  3. `wouldExecute` además exige que la regla esté `active` Y que haya matcheado. Es una proyección de
 *     «qué pasaría», no un disparador.
 *
 * Idempotente por (regla, evento): la reentrega at-least-once del outbox no duplica filas de auditoría.
 * No emite eventos de dominio (no realimenta el outbox). Debe ser liviano y no lanzar (lo invoca un
 * OutboxObserver aislado en try/catch).
 */
final readonly class RuleEvaluator
{
    public function __construct(
        private BusinessRuleRepository $rules,
        private RuleEvaluationLog $log,
        private Clock $clock,
        private bool $executeEnabled,
    ) {}

    /**
     * Evalúa un evento contra las reglas que lo tienen como disparador y registra cada evaluación.
     * Devuelve las vistas de lo registrado (útil para la consola de simulación).
     *
     * @param  array<string, mixed>     $payload
     * @return list<RuleEvaluationView>
     */
    public function evaluate(string $eventName, array $payload, string $eventId): array
    {
        $now = $this->clock->now();
        $views = [];

        foreach ($this->rules->forTriggerEvent($eventName) as $rule) {
            if ($this->log->existsFor($rule->id(), $eventId)) {
                continue;
            }

            $matched = $rule->condition()->matches($payload);

            // «Qué HARÍA»: solo una proyección informativa. En esta ola no hay despacho real.
            $wouldExecute = $this->executeEnabled && $rule->isActive() && $matched;

            $evaluation = RuleEvaluation::record(
                $rule->id(),
                $rule->name(),
                $eventId,
                $eventName,
                $matched,
                $wouldExecute,
                $matched ? $rule->action()->type : null,
                $matched ? $rule->action()->params : [],
                $now,
            );

            $this->log->append($evaluation);
            $views[] = RuleEvaluationView::fromDomain($evaluation);
        }

        return $views;
    }

    /**
     * Expone el estado del interruptor maestro de ejecución (para diagnósticos/consola). Hoy siempre es
     * informativo: aunque esté en true, el motor NO ejecuta en esta ola.
     */
    public function executeEnabled(): bool
    {
        return $this->executeEnabled;
    }

    /**
     * Las reglas que tienen a este evento como disparador (para previsualización sin registrar).
     *
     * @return list<BusinessRule>
     */
    public function rulesFor(string $eventName): array
    {
        return $this->rules->forTriggerEvent($eventName);
    }
}
