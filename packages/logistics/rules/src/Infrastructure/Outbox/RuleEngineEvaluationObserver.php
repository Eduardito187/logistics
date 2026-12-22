<?php

declare(strict_types=1);

namespace Logistics\Rules\Infrastructure\Outbox;

use Logistics\Outbox\Application\Contract\OutboxObserver;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Rules\Application\Service\RuleEvaluator;

/**
 * Enganche del motor de reglas al bus de eventos: observa CADA mensaje que pasa por el relay del outbox
 * y lo entrega al evaluador en modo simulación (dry-run).
 *
 * POR QUÉ UN OBSERVER Y NO UN REACTOR (seguridad):
 *  - Un OutboxObserver corre DESPUÉS de persistir el desenlace del despacho, aislado en try/catch por el
 *    relay: NUNCA cambia el despacho, los reintentos ni el dead-letter de un mensaje. El motor de reglas,
 *    que da poder al admin, no puede así romper el flujo real de la plataforma.
 *  - El evaluador solo LEE reglas y APPENDEA auditoría; no despacha acciones ni emite eventos de dominio.
 *
 * Idempotente por `eventId` (el evaluador deduplica por (regla, evento)): el observer se invoca en cada
 * procesamiento, también en los reintentos. Ignora los propios eventos del motor (`rules.`) para no
 * auto-observarse ni generar ruido.
 */
final readonly class RuleEngineEvaluationObserver implements OutboxObserver
{
    public function __construct(
        private RuleEvaluator $evaluator,
    ) {}

    public function observe(OutboxMessage $message): void
    {
        if (str_starts_with($message->eventName(), 'rules.')) {
            return;
        }

        $this->evaluator->evaluate(
            $message->eventName(),
            $message->payload(),
            $message->eventId()->value,
        );
    }
}
