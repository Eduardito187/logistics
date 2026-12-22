<?php

declare(strict_types=1);

namespace App\Support\Events;

use Logistics\Shared\Domain\Event\BaseDomainEvent;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Un latido de salud de operaciones (outbox, almacén, …) pasó a un estado NO sano en una corrida del
 * scheduler. Es el puente entre los comandos de salud —que hoy solo logean y devuelven un código de
 * salida— y el aviso proactivo: cada corrida no-sana emite este evento al outbox para que notificaciones
 * avise al supervisor. El payload es el contrato EXACTO del reactor: {check, status, detail, detected_at}.
 *
 * ANTI-RUIDO: distinguir sano→no-sano requiere estado persistido entre corridas; por ahora se emite en
 * CADA corrida no-sana y la de-duplicación la hace el reactor por (check, día). Para lograrlo, el `eventId`
 * se deriva de forma determinista del `check` y el DÍA, de modo que varias corridas no-sanas del mismo
 * check el mismo día comparten eventId y el outbox —idempotente por eventId— encola una sola alerta.
 */
final readonly class OpsHealthAlert extends BaseDomainEvent
{
    public function __construct(
        public string $check,
        public string $status,
        public string $detail,
        public string $detectedAt,
    ) {
        parent::__construct($check, self::deterministicId($check.'|'.self::dayOf($detectedAt)));
    }

    public function eventName(): string
    {
        return 'ops.health_alert';
    }

    /**
     * @return array{check: string, status: string, detail: string, detected_at: string}
     */
    public function payload(): array
    {
        return [
            'check' => $this->check,
            'status' => $this->status,
            'detail' => $this->detail,
            'detected_at' => $this->detectedAt,
        ];
    }

    /** Día (YYYY-MM-DD) de la marca de tiempo, para de-duplicar la alerta por jornada. */
    private static function dayOf(string $detectedAt): string
    {
        return substr($detectedAt, 0, 10);
    }

    /**
     * Deriva un UUID estable (name-based, estilo v5) a partir del check y el día. El mismo check el mismo
     * día siempre produce el mismo id, lo que da la idempotencia a través del outbox.
     */
    private static function deterministicId(string $seed): Uuid
    {
        // sha256 (no un algoritmo débil) y se toman los primeros 32 hex para armar el UUID.
        $hash = hash('sha256', 'ops.health_alert|'.$seed);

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
