<?php

declare(strict_types=1);

namespace Logistics\Treasury\Domain\Model;

use DateTimeImmutable;
use Logistics\Shared\Domain\Aggregate\AggregateRoot;
use Logistics\Treasury\Domain\Event\CashCollectionRecorded;
use Logistics\Treasury\Domain\Event\CashSessionOpened;
use Logistics\Treasury\Domain\Event\CashSessionReconciled;
use Logistics\Treasury\Domain\Exception\TreasuryException;
use Logistics\Treasury\Domain\ValueObject\CashSessionId;
use Logistics\Treasury\Domain\ValueObject\CashSessionStatus;
use Logistics\Treasury\Domain\ValueObject\Money;
use Logistics\Treasury\Domain\ValueObject\PaymentMethod;

/**
 * Sesión de caja (COD por actor y jornada): acumula el efectivo (y demás medios) que un actor —chofer u
 * operador de mostrador— cobró contra entrega durante un día, para que la oficina lo concilie.
 *
 * Frontera de consistencia: la cabecera (actor, fecha de la jornada, moneda, estado, total cobrado,
 * declarado/diferencia al conciliar) y la colección embebida de cobros (`entries`, persistida como JSONB
 * en la misma fila). La clave natural de negocio es (`actorId`, `sessionDate`): una sola caja por actor y
 * día. El UUID (`CashSessionId`) es la identidad técnica; nunca se muestra.
 *
 * Camino: open (recordCollection acumula, idempotente por `delivery_id`) → reconciled (la oficina declara
 * el efectivo contado y se fija la diferencia; terminal).
 */
final class CashSession extends AggregateRoot
{
    /**
     * @param list<array{delivery_id: string, shipment_id: ?string, method: string, amount_cents: int, currency: string, occurred_at: string}> $entries
     */
    private function __construct(
        private readonly CashSessionId $id,
        private readonly string $actorId,
        private readonly string $sessionDate,
        private Money $collectedTotal,
        private array $entries,
        private CashSessionStatus $status,
        private ?int $declaredCents,
        private ?int $varianceCents,
        private ?string $reconciledBy,
        private ?DateTimeImmutable $reconciledAt,
    ) {}

    /**
     * Abre una sesión de caja para un actor en una jornada (nace vacía, `open`).
     */
    public static function openFor(
        CashSessionId $id,
        string $actorId,
        string $sessionDate,
        string $currency,
    ): self {
        $actorId = trim($actorId);
        if ($actorId === '') {
            throw TreasuryException::because('La caja requiere el actor que cobró.');
        }
        $sessionDate = self::normalizeDate($sessionDate);

        $session = new self(
            $id,
            $actorId,
            $sessionDate,
            Money::zero($currency),
            [],
            CashSessionStatus::Open,
            null,
            null,
            null,
            null,
        );
        $session->recordEvent(new CashSessionOpened(
            $id->toString(),
            $actorId,
            $sessionDate,
            $session->collectedTotal->currency,
        ));

        return $session;
    }

    /**
     * Reconstituye una sesión desde persistencia, sin grabar eventos (ya ocurrieron).
     *
     * @param list<array{delivery_id: string, shipment_id: ?string, method: string, amount_cents: int, currency: string, occurred_at: string}> $entries
     */
    public static function reconstitute(
        CashSessionId $id,
        string $actorId,
        string $sessionDate,
        Money $collectedTotal,
        array $entries,
        CashSessionStatus $status,
        ?int $declaredCents,
        ?int $varianceCents,
        ?string $reconciledBy,
        ?DateTimeImmutable $reconciledAt,
    ): self {
        return new self(
            $id,
            $actorId,
            $sessionDate,
            $collectedTotal,
            $entries,
            $status,
            $declaredCents,
            $varianceCents,
            $reconciledBy,
            $reconciledAt,
        );
    }

    /**
     * Registra un cobro (COD) de una entrega. IDEMPOTENTE por `delivery_id`: si ya está en la sesión,
     * devuelve false y no muta nada; si no, suma al total, agrega la línea y graba el evento.
     *
     * Mismo patrón de idempotencia por clave estable que el COD de carriers: el outbox reentrega
     * at-least-once, así que el mismo cobro puede llegar más de una vez.
     */
    public function recordCollection(
        string $deliveryId,
        ?string $shipmentId,
        PaymentMethod $method,
        Money $amount,
        DateTimeImmutable $occurredAt,
    ): bool {
        if ($this->status !== CashSessionStatus::Open) {
            throw TreasuryException::because('No se puede registrar un cobro en una caja que no está abierta.');
        }
        $deliveryId = trim($deliveryId);
        if ($deliveryId === '') {
            throw TreasuryException::because('El cobro requiere la entrega de origen.');
        }
        if ($this->hasCollection($deliveryId)) {
            return false;
        }

        $this->collectedTotal = $this->collectedTotal->add($amount);
        $shipmentId = $shipmentId !== null && trim($shipmentId) !== '' ? trim($shipmentId) : null;
        $this->entries[] = [
            'delivery_id' => $deliveryId,
            'shipment_id' => $shipmentId,
            'method' => $method->value,
            'amount_cents' => $amount->cents,
            'currency' => $amount->currency,
            'occurred_at' => $occurredAt->format(DateTimeImmutable::ATOM),
        ];
        $this->recordEvent(new CashCollectionRecorded(
            $this->id->toString(),
            $this->actorId,
            $this->sessionDate,
            $deliveryId,
            $shipmentId,
            $method->value,
            $amount->cents,
            $amount->currency,
            $occurredAt,
        ));

        return true;
    }

    /**
     * Concilia la caja: la oficina declara el efectivo contado y se fija la diferencia (declarado −
     * cobrado). Solo si está abierta. Terminal.
     */
    public function reconcile(int $declaredCents, string $by, ?DateTimeImmutable $at = null): void
    {
        if ($this->status !== CashSessionStatus::Open) {
            throw TreasuryException::because('La caja ya fue conciliada.');
        }
        if ($declaredCents < 0) {
            throw TreasuryException::because('El efectivo declarado no puede ser negativo.');
        }
        $by = trim($by);
        if ($by === '') {
            throw TreasuryException::because('La conciliación debe indicar quién la hizo.');
        }

        $this->declaredCents = $declaredCents;
        $this->varianceCents = $declaredCents - $this->collectedTotal->cents;
        $this->status = CashSessionStatus::Reconciled;
        $this->reconciledBy = $by;
        $this->reconciledAt = $at ?? new DateTimeImmutable;

        $this->recordEvent(new CashSessionReconciled(
            $this->id->toString(),
            $this->actorId,
            $this->sessionDate,
            $declaredCents,
            $this->collectedTotal->cents,
            $this->varianceCents,
            $this->collectedTotal->currency,
            $by,
        ));
    }

    /**
     * ¿Ya hay un cobro de esa entrega en la sesión? (guarda de idempotencia).
     */
    public function hasCollection(string $deliveryId): bool
    {
        foreach ($this->entries as $entry) {
            if ($entry['delivery_id'] === $deliveryId) {
                return true;
            }
        }

        return false;
    }

    private static function normalizeDate(string $sessionDate): string
    {
        $sessionDate = trim($sessionDate);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $sessionDate) !== 1) {
            throw TreasuryException::because('La fecha de la jornada debe tener formato Y-m-d.');
        }

        return $sessionDate;
    }

    public function id(): CashSessionId
    {
        return $this->id;
    }

    public function actorId(): string
    {
        return $this->actorId;
    }

    public function sessionDate(): string
    {
        return $this->sessionDate;
    }

    public function collectedTotal(): Money
    {
        return $this->collectedTotal;
    }

    /**
     * @return list<array{delivery_id: string, shipment_id: ?string, method: string, amount_cents: int, currency: string, occurred_at: string}>
     */
    public function entries(): array
    {
        return $this->entries;
    }

    public function status(): CashSessionStatus
    {
        return $this->status;
    }

    public function declaredCents(): ?int
    {
        return $this->declaredCents;
    }

    public function varianceCents(): ?int
    {
        return $this->varianceCents;
    }

    public function reconciledBy(): ?string
    {
        return $this->reconciledBy;
    }

    public function reconciledAt(): ?DateTimeImmutable
    {
        return $this->reconciledAt;
    }
}
