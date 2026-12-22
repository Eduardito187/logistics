<?php

declare(strict_types=1);

namespace Logistics\Rules\Domain\Contract;

use Logistics\Rules\Domain\Model\RuleEvaluation;
use Logistics\Rules\Domain\ValueObject\BusinessRuleId;

/**
 * Puerto del registro de auditoría APPEND-ONLY de evaluaciones. La implementación (Eloquent) persiste
 * cada evaluación como una fila; es idempotente por (regla, evento) para tolerar la reentrega del outbox.
 */
interface RuleEvaluationLog
{
    public function append(RuleEvaluation $evaluation): void;

    /**
     * ¿Ya hay una evaluación registrada para esta (regla, evento)? Clave de idempotencia.
     */
    public function existsFor(BusinessRuleId $ruleId, string $eventId): bool;

    /**
     * Evaluaciones más recientes (por fecha de evaluación descendente), opcionalmente filtradas por el
     * nombre del evento. Para el tablero/consola de auditoría.
     *
     * @return list<RuleEvaluation>
     */
    public function recent(int $limit, ?string $eventName = null): array;
}
