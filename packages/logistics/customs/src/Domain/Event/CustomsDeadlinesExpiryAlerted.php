<?php

declare(strict_types=1);

namespace Logistics\Customs\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Se detectó, en un barrido programado, un conjunto de entradas en depósito transitorio cuyo plazo del
 * régimen está por vencer o ya venció.
 *
 * Es un evento de resumen (digest) del barrido: reúne en un solo hecho todas las entradas `in_bond`
 * cuyo `deadline` cae dentro de la ventana de alerta a la fecha de referencia, clasificadas por umbral
 * (vencida, ≤7 días, dentro de la ventana), para que el supervisor reciba un aviso consolidado (vía
 * outbox → notificaciones) en lugar de un aviso por entrada.
 *
 * El `aggregateId` es sintético y estable por día de referencia (`customs-deadline-expiry-<fecha>`): el
 * barrido no tiene un agregado único, pero así los eventos de un mismo día quedan correlacionados.
 *
 * IDEMPOTENCIA: el `eventId` se deriva de forma determinista del `aggregateId` (que incluye el día), de
 * modo que dos corridas del mismo día producen el MISMO eventId y el outbox —idempotente por eventId—
 * no vuelve a encolar la alerta. No se re-alerta lo mismo el mismo día.
 */
final readonly class CustomsDeadlinesExpiryAlerted extends BaseDomainEvent
{
    /**
     * @param list<array{reference: string, bonded_node: string, dui: ?string, deadline: string, expired: bool, threshold: string}> $entries
     */
    public function __construct(
        string $aggregateId,
        public string $referenceDate,
        public int $thresholdDays,
        public int $expiredCount,
        public int $expiringCount,
        public array $entries,
    ) {
        parent::__construct($aggregateId, self::deterministicId($aggregateId));
    }

    public function eventName(): string
    {
        return 'customs.deadlines_expiry_alerted';
    }

    public function payload(): array
    {
        return [
            'reference_date' => $this->referenceDate,
            'threshold_days' => $this->thresholdDays,
            'expired_count' => $this->expiredCount,
            'expiring_count' => $this->expiringCount,
            'total_count' => $this->expiredCount + $this->expiringCount,
            'entries' => $this->entries,
        ];
    }

    /**
     * Deriva un UUID estable a partir de la semilla del barrido. El mismo día de referencia siempre
     * produce el mismo id, lo que da la idempotencia a través del outbox. Se usa SHA-256 (no SHA-1/MD5)
     * por higiene: aunque el id no es un contexto criptográfico (es solo una semilla determinista), se
     * evita un algoritmo débil y se toman los primeros 32 hex para armar el UUID.
     */
    private static function deterministicId(string $seed): Uuid
    {
        $hash = hash('sha256', 'customs.deadlines_expiry_alerted|'.$seed);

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
