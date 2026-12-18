<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Terminó una corrida de auto-reposición por umbral (B3). Evento resumen: lo consume el reactor de
 * notifications (otro contexto) para avisar al supervisor que hay borradores de reposición esperando
 * aprobación. El `aggregateId` es un id de corrida efímero (UUID v7), no una entidad persistida.
 *
 * El payload es un CONTRATO con el agente de notifications: exactamente
 * {run_date, node_id, suggested_count, below_threshold_skus}.
 */
final readonly class ReorderRunCompleted extends BaseDomainEvent
{
    public function __construct(
        string $runId,
        public string $runDate,
        public ?string $nodeId,
        public int $suggestedCount,
        public int $belowThresholdSkus,
    ) {
        parent::__construct($runId);
    }

    public function eventName(): string
    {
        return 'replenishment.reorder_run_completed';
    }

    public function payload(): array
    {
        return [
            'run_date' => $this->runDate,
            'node_id' => $this->nodeId,
            'suggested_count' => $this->suggestedCount,
            'below_threshold_skus' => $this->belowThresholdSkus,
        ];
    }
}
