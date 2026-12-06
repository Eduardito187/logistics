<?php

declare(strict_types=1);

namespace Logistics\Treasury\Infrastructure\Dispatch;

use DateTimeImmutable;
use Logistics\Outbox\Application\Contract\MessageDispatcher;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Treasury\Domain\Contract\CashSessionRepository;
use Logistics\Treasury\Domain\Model\CashSession;
use Logistics\Treasury\Domain\ValueObject\Money;
use Logistics\Treasury\Domain\ValueObject\PaymentMethod;

/**
 * Adaptador de outbox que engancha el COD de execution con la tesorería:
 *
 *   execution.payment_collected  ──►  CashSession.recordCollection (acumula el cobro en la caja del día)
 *
 * Cuando una entrega se cobra, su monto entra a la sesión de caja ABIERTA del actor que cobró
 * (`collected_by_user_id`) en la jornada de `occurred_at`. Si no hay caja abierta, se abre una. El
 * registro es IDEMPOTENTE por `delivery_id` (el outbox reentrega at-least-once). Se mantiene EXTRAÍBLE:
 * NO depende del package `execution`; consume el evento por su NOMBRE y su payload plano.
 *
 * Tolerante: ante un evento ajeno o un payload incompleto, no hace nada (return), para no envenenar el
 * relay. Los cobros válidos se acumulan; un reintento del mismo cobro es un no-op gracias a la guarda.
 */
final readonly class CashCollectionDispatcher implements MessageDispatcher
{
    private const EVENT = 'execution.payment_collected';

    public function __construct(
        private CashSessionRepository $sessions,
    ) {}

    public function dispatch(OutboxMessage $message): void
    {
        if ($message->eventName() !== self::EVENT) {
            return;
        }

        $payload = $message->payload();

        $actorId = $this->string($payload, 'collected_by_user_id');
        $deliveryId = $this->string($payload, 'delivery_id');
        $amountCents = $this->int($payload, 'amount_cents');
        $currency = $this->string($payload, 'currency');
        $methodValue = $this->string($payload, 'method');
        $occurredAtRaw = $this->string($payload, 'occurred_at');

        if ($actorId === null || $deliveryId === null || $amountCents === null || $currency === null || $methodValue === null) {
            return;
        }

        $method = PaymentMethod::tryFromLoose($methodValue);
        if ($method === null) {
            return;
        }

        $occurredAt = $this->parseDate($occurredAtRaw);
        $sessionDate = $occurredAt->format('Y-m-d');

        $session = $this->sessions->findOpenByActorAndDate($actorId, $sessionDate)
            ?? CashSession::openFor($this->sessions->nextIdentity(), $actorId, $sessionDate, $currency);

        $recorded = $session->recordCollection(
            $deliveryId,
            $this->string($payload, 'shipment_id'),
            $method,
            Money::of($amountCents, $currency),
            $occurredAt,
        );

        if ($recorded) {
            $this->sessions->save($session);
        }
    }

    private function parseDate(?string $raw): DateTimeImmutable
    {
        if ($raw !== null && $raw !== '') {
            try {
                return new DateTimeImmutable($raw);
            } catch (\Exception) {
                // Fecha ilegible: cae a "ahora" para no perder el cobro.
            }
        }

        return new DateTimeImmutable;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function string(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function int(array $data, string $key): ?int
    {
        $value = $data[$key] ?? null;

        return is_numeric($value) ? (int) $value : null;
    }
}
