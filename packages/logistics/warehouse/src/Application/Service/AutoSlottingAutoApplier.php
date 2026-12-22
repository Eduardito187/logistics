<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Service;

use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Warehouse\Application\Command\ApproveSlottingMoves\ApproveSlottingMoves;
use Logistics\Warehouse\Application\Command\ApproveSlottingMoves\ApproveSlottingMovesHandler;
use Logistics\Warehouse\Application\Command\ApproveSlottingMoves\SlottingMoveApproval;
use Logistics\Warehouse\Application\Query\GetAutoSlottingPlan\AutoSlottingPlanView;
use Logistics\Warehouse\Application\Query\GetAutoSlottingPlan\GetAutoSlottingPlan;

/**
 * Auto-apply del auto-slotting BAJO UMBRAL DE CONFIANZA (B2): el único camino que aplica reslots SIN un humano,
 * y por eso es OPT-IN y por defecto APAGADO (`enabled=false`). Con el flag apagado (estado por defecto) nunca
 * mueve nada: devuelve un resultado "disabled" y el lazo sigue requiriendo aprobación humana (mueve stock real).
 *
 * Con el flag ENCENDIDO, para un nodo: pide el plan fresco, se queda SOLO con los movimientos cuya confianza
 * (fracción del trayecto a la salida que eliminan) alcanza el umbral Y cuya ganancia supera el mínimo en metros,
 * acota al tope configurado y los aprueba en lote con `source=auto`. Reusa el MISMO lote idempotente que la
 * aprobación humana ({@see ApproveSlottingMovesHandler}): reaplicar no mueve stock dos veces.
 *
 * Los umbrales llegan por constructor (los cablea el provider desde la config): la capa de aplicación no lee el
 * helper global `config()` (octane-safe y testeable).
 */
final readonly class AutoSlottingAutoApplier
{
    public function __construct(
        private QueryBus $queryBus,
        private ApproveSlottingMovesHandler $approveHandler,
        private bool $enabled,
        private float $minConfidence,
        private float $minGainM,
        private int $maxMoves,
    ) {}

    public function enabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Corre el auto-apply sobre un nodo. No-op seguro si el flag está apagado o no hay movimientos que superen
     * el umbral.
     */
    public function runForNode(string $nodeId): AutoSlottingRunResult
    {
        if (!$this->enabled) {
            return AutoSlottingRunResult::disabled();
        }

        $node = trim($nodeId);
        if ($node === '') {
            return AutoSlottingRunResult::noop();
        }

        $approvals = $this->eligibleApprovals($node);
        if ($approvals === []) {
            return AutoSlottingRunResult::noop();
        }

        $this->approveHandler->handle(new ApproveSlottingMoves($node, $approvals, ApproveSlottingMoves::SOURCE_AUTO));

        return new AutoSlottingRunResult(
            true,
            $this->approveHandler->lastApplied(),
            $this->approveHandler->lastSkipped(),
            $this->approveHandler->lastMetersSaved(),
        );
    }

    /**
     * Movimientos del plan del nodo que superan el umbral de confianza Y el mínimo de ganancia, acotados al tope.
     *
     * @return list<SlottingMoveApproval>
     */
    private function eligibleApprovals(string $nodeId): array
    {
        $limit = max(1, $this->maxMoves);
        $plan = $this->queryBus->ask(new GetAutoSlottingPlan($nodeId, $limit));
        if (!$plan instanceof AutoSlottingPlanView) {
            return [];
        }

        $approvals = [];
        foreach ($plan->moves as $move) {
            $confidence = $move->confidence();
            if ($confidence < $this->minConfidence || $move->gainScore < $this->minGainM) {
                continue;
            }

            $approvals[] = new SlottingMoveApproval(
                moveKey: AutoSlottingPlanView::moveKey($move),
                sku: $move->sku,
                originLocationId: $move->fromLocationId,
                destinationLocationId: $move->toLocationId,
                distanceBeforeM: $move->fromDistanceToExit,
                distanceAfterM: $move->toDistanceToExit,
                gainM: $move->gainScore,
                confidence: $confidence,
            );

            if (count($approvals) >= $limit) {
                break;
            }
        }

        return $approvals;
    }
}
