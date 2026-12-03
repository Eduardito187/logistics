<?php

declare(strict_types=1);

namespace Logistics\Customs\Application\Command\AlertExpiringDeadlines;

use DateTimeImmutable;
use Logistics\Customs\Domain\Contract\BondedEntryRepository;
use Logistics\Customs\Domain\Event\CustomsDeadlinesExpiryAlerted;
use Logistics\Customs\Domain\Model\BondedEntry;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;
use Logistics\Shared\Domain\Clock\Clock;

/**
 * Barrido programado de plazos del régimen transitorio por vencer / vencidos.
 *
 * Recorre las entradas que siguen en depósito (`in_bond`) a la fecha de referencia y, si alguna cae
 * dentro de la ventana de alerta (o ya venció), emite un único evento de resumen al outbox
 * (CustomsDeadlinesExpiryAlerted). El relay lo entrega a notificaciones, que avisa al supervisor; no hay
 * I/O externo síncrono acá (principio 4). Si no hay nada que reportar, no se ensucia el outbox.
 *
 * Clasificación por umbral a la fecha de referencia: `expired` (plazo pasado), `due_soon` (≤7 días),
 * `upcoming` (dentro de la ventana pero a más de 7 días).
 *
 * @implements CommandHandler<AlertExpiringDeadlines>
 */
final class AlertExpiringDeadlinesHandler implements CommandHandler
{
    /** Ventana de alerta por defecto, en días, cuando no se configura ni se fuerza. */
    public const DEFAULT_ALERT_DAYS = 15;

    /** Umbral (en días) por debajo del cual una entrada se marca "por vencer pronto". */
    private const DUE_SOON_DAYS = 7;

    public const THRESHOLD_EXPIRED = 'expired';

    public const THRESHOLD_DUE_SOON = 'due_soon';

    public const THRESHOLD_UPCOMING = 'upcoming';

    private int $lastExpired = 0;

    private int $lastExpiring = 0;

    private int $lastTotal = 0;

    private bool $lastEmitted = false;

    public function __construct(
        private readonly BondedEntryRepository $entries,
        private readonly RecordDomainEvents $recordEvents,
        private readonly Clock $clock,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof AlertExpiringDeadlines);

        $ref = $command->referenceDate !== null
            ? new DateTimeImmutable($command->referenceDate)
            : $this->clock->now();

        $days = $command->days ?? $this->configuredDays();
        if ($days < 0) {
            $days = 0;
        }

        $this->lastExpired = 0;
        $this->lastExpiring = 0;
        $this->lastEmitted = false;

        $entries = [];
        foreach ($this->entries->inBond() as $entry) {
            $daysTo = $entry->daysToDeadlineFrom($ref);
            // Fuera de la ventana (todavía falta más que el umbral): no entra en la alerta.
            if ($daysTo > $days) {
                continue;
            }

            $threshold = $this->thresholdOf($daysTo);
            if ($threshold === self::THRESHOLD_EXPIRED) {
                $this->lastExpired++;
            } else {
                $this->lastExpiring++;
            }

            $entries[] = [
                'reference' => $entry->reference(),
                'bonded_node' => $entry->bondedNodeId(),
                'dui' => $entry->duiReference(),
                'deadline' => $entry->deadline()->format('Y-m-d'),
                'expired' => $entry->isOverdueAt($ref),
                'threshold' => $threshold,
            ];
        }

        $this->lastTotal = count($entries);

        // Sin entradas en la ventana no hay nada que alertar: no se ensucia el outbox.
        if ($entries === []) {
            return;
        }

        $event = new CustomsDeadlinesExpiryAlerted(
            'customs-deadline-expiry-'.$ref->format('Y-m-d'),
            $ref->format('Y-m-d'),
            $days,
            $this->lastExpired,
            $this->lastExpiring,
            array_values($entries),
        );

        $this->recordEvents->record([$event], 'customs.deadline_expiry');
        $this->lastEmitted = true;
    }

    /**
     * Umbral de una entrada según los días (con signo) que faltan para su plazo.
     */
    private function thresholdOf(int $daysToDeadline): string
    {
        if ($daysToDeadline < 0) {
            return self::THRESHOLD_EXPIRED;
        }
        if ($daysToDeadline <= self::DUE_SOON_DAYS) {
            return self::THRESHOLD_DUE_SOON;
        }

        return self::THRESHOLD_UPCOMING;
    }

    /**
     * Ventana configurada (customs.deadline_alert_days) con respaldo por la constante del handler.
     */
    private function configuredDays(): int
    {
        $configured = function_exists('config') ? config('customs.deadline_alert_days') : null;

        return is_numeric($configured) ? (int) $configured : self::DEFAULT_ALERT_DAYS;
    }

    public function lastExpired(): int
    {
        return $this->lastExpired;
    }

    public function lastExpiring(): int
    {
        return $this->lastExpiring;
    }

    public function lastTotal(): int
    {
        return $this->lastTotal;
    }

    public function lastEmitted(): bool
    {
        return $this->lastEmitted;
    }
}
