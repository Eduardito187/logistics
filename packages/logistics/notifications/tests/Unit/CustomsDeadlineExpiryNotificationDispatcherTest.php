<?php

declare(strict_types=1);

use Logistics\Notifications\Infrastructure\Dispatch\CustomsDeadlineExpiryNotificationDispatcher;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Shared\Domain\Event\BaseDomainEvent;
use Psr\Log\AbstractLogger;

const CUSTOMSNOTIFTEST_DATE = '2026-12-03';

/**
 * Logger en memoria que solo captura lo registrado (PHP puro, sin Laravel).
 */
function customsCapturingLogger(): AbstractLogger
{
    return new class extends AbstractLogger
    {
        /** @var list<array{level: mixed, message: string|Stringable, context: array<mixed>}> */
        public array $records = [];

        public function log($level, string | Stringable $message, array $context = []): void
        {
            $this->records[] = ['level' => $level, 'message' => $message, 'context' => $context];
        }
    };
}

/**
 * Evento de dominio anónimo con el CONTRATO de customs (nombre + payload del barrido de plazos aduaneros).
 */
function customsAlertMessage(): OutboxMessage
{
    $event = new readonly class('customs-deadline-expiry-2026-12-03') extends BaseDomainEvent
    {
        public function eventName(): string
        {
            return 'customs.deadlines_expiry_alerted';
        }

        public function payload(): array
        {
            return [
                'reference_date' => CUSTOMSNOTIFTEST_DATE,
                'threshold_days' => 15,
                'expired_count' => 1,
                'expiring_count' => 2,
                'total_count' => 3,
                'entries' => [
                    ['reference' => 'BOND-000123', 'bonded_node' => 'Depósito X', 'dui' => 'DUI-999', 'deadline' => '2026-12-10', 'expired' => false, 'threshold' => 'due_soon'],
                ],
            ];
        }
    };

    return OutboxMessage::fromDomainEvent($event, 'customs.deadline_expiry', new DateTimeImmutable(CUSTOMSNOTIFTEST_DATE));
}

it('ignora eventos que no son la alerta de vencimientos de aduana', function (): void {
    $other = new readonly class('agg-1') extends BaseDomainEvent
    {
        public function eventName(): string
        {
            return 'shipments.shipment_received';
        }

        public function payload(): array
        {
            return [];
        }
    };

    $logger = customsCapturingLogger();
    $dispatcher = new CustomsDeadlineExpiryNotificationDispatcher($logger, null, 'from@dismac.test', 'Dismac');

    $dispatcher->dispatch(OutboxMessage::fromDomainEvent($other, 'shipments.shipment', new DateTimeImmutable(CUSTOMSNOTIFTEST_DATE)));

    expect($logger->records)->toHaveCount(0);
});

it('registra la alerta en el log y no envía correo si no hay email de supervisor', function (): void {
    $logger = customsCapturingLogger();
    $dispatcher = new CustomsDeadlineExpiryNotificationDispatcher($logger, null, 'from@dismac.test', 'Dismac');

    // Sin email de supervisor: no toca el mailer (no se dispara la fachada Mail), solo loguea.
    $dispatcher->dispatch(customsAlertMessage());

    expect($logger->records)->toHaveCount(1)
        ->and($logger->records[0]['level'])->toBe('warning')
        ->and($logger->records[0]['message'])->toBe('Customs deadline expiry alert')
        ->and($logger->records[0]['context']['total'])->toBe(3)
        ->and($logger->records[0]['context']['expired'])->toBe(1)
        ->and($logger->records[0]['context']['expiring'])->toBe(2)
        ->and($logger->records[0]['context']['reference_date'])->toBe(CUSTOMSNOTIFTEST_DATE);
});
