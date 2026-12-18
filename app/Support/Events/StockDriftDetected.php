<?php

declare(strict_types=1);

namespace App\Support\Events;

use Logistics\Shared\Domain\Event\BaseDomainEvent;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Se detectó, en un barrido programado de reconciliación físico↔lógico, una divergencia de stock en un nodo:
 * el conteo FÍSICO del WMS (por ubicación) no cuadra con el on-hand LÓGICO del inventario (por dueño), más
 * allá del umbral tolerado. Es un evento de RESUMEN por nodo (no por SKU): un solo hecho con cuántos SKUs
 * divergen y cuántos se revisaron, para que notificaciones avise al supervisor en lugar de un aviso por SKU.
 *
 * NO dispara ajuste de stock: solo detecta y avisa (la corrección es una decisión humana). El payload es el
 * contrato EXACTO que consume el reactor: {node_id, discrepancies, checked_skus, detected_at}.
 *
 * IDEMPOTENCIA: el `eventId` se deriva de forma determinista del nodo y el DÍA de detección, de modo que
 * dos corridas del mismo día para el mismo nodo producen el MISMO eventId y el outbox —idempotente por
 * eventId (insertOrIgnore)— no vuelve a encolar la alerta. No se re-alerta el mismo drift el mismo día.
 */
final readonly class StockDriftDetected extends BaseDomainEvent
{
    public function __construct(
        public string $nodeId,
        public int $discrepancies,
        public int $checkedSkus,
        public string $detectedAt,
    ) {
        parent::__construct($nodeId, self::deterministicId($nodeId.'|'.self::dayOf($detectedAt)));
    }

    public function eventName(): string
    {
        return 'inventory.stock_drift_detected';
    }

    /**
     * @return array{node_id: string, discrepancies: int, checked_skus: int, detected_at: string}
     */
    public function payload(): array
    {
        return [
            'node_id' => $this->nodeId,
            'discrepancies' => $this->discrepancies,
            'checked_skus' => $this->checkedSkus,
            'detected_at' => $this->detectedAt,
        ];
    }

    /** Día (YYYY-MM-DD) de la marca de tiempo, para correlacionar la idempotencia por jornada. */
    private static function dayOf(string $detectedAt): string
    {
        return substr($detectedAt, 0, 10);
    }

    /**
     * Deriva un UUID estable (name-based, estilo v5) a partir de la semilla del barrido. El mismo nodo y
     * día siempre producen el mismo id, lo que da la idempotencia a través del outbox.
     */
    private static function deterministicId(string $seed): Uuid
    {
        // sha256 (no un algoritmo débil) y se toman los primeros 32 hex para armar el UUID.
        $hash = hash('sha256', 'inventory.stock_drift_detected|'.$seed);

        $timeHiAndVersion = (((int) hexdec(substr($hash, 12, 4))) & 0x0FFF) | 0x5000;
        $clockSeq = (((int) hexdec(substr($hash, 16, 4))) & 0x3FFF) | 0x8000;

        return Uuid::fromString(sprintf(
            '%s-%s-%04x-%04x-%s',
            substr($hash, 0, 8),
            substr($hash, 8, 4),
            $timeHiAndVersion,
            $clockSeq,
            substr($hash, 20, 12),
        ));
    }
}
