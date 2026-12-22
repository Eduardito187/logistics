<?php

declare(strict_types=1);

namespace Commerce\Orders\Domain\Model;

use Commerce\Orders\Domain\Event\OrderCancelled;
use Commerce\Orders\Domain\Event\OrderContractSigned;
use Commerce\Orders\Domain\Event\OrderFulfillmentStarted;
use Commerce\Orders\Domain\Event\OrderInitialPaid;
use Commerce\Orders\Domain\Event\OrderPaid;
use Commerce\Orders\Domain\Event\OrderPlaced;
use Commerce\Orders\Domain\Exception\OrdersException;
use Commerce\Orders\Domain\ValueObject\FinancingPlan;
use Commerce\Orders\Domain\ValueObject\OrderId;
use Commerce\Orders\Domain\ValueObject\OrderLine;
use Commerce\Orders\Domain\ValueObject\OrderStatus;
use Commerce\Orders\Domain\ValueObject\ShippingAddress;
use Logistics\Shared\Domain\Aggregate\AggregateRoot;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Orden de compra comercial (OMS) — el punto de convergencia comercio ↔ logística (ADR 018).
 *
 * Nace en el checkout con una instantánea de líneas (precios congelados) y los datos de entrega.
 * Cuando el pago se confirma (evento `payments.captured` → comando MarkOrderPaid) pasa a Paid y emite
 * `orders.order_paid`; un consumidor en Infrastructure crea el envío reutilizando `shipments`
 * (idempotente por el id de la orden) y la orden pasa a Fulfilling. El dominio no conoce `shipments`.
 */
final class Order extends AggregateRoot
{
    /**
     * @param list<OrderLine> $lines
     */
    private function __construct(
        private readonly OrderId $id,
        private readonly ?Uuid $customerId,
        private OrderStatus $status,
        private readonly string $currency,
        // Descuento de promociones CONGELADO al checkout, en centavos (0 = sin descuento). La orden no
        // re-evalúa promociones: este monto es la instantánea del descuento al momento de crearse.
        private readonly int $discountCents,
        private readonly ShippingAddress $shipTo,
        private readonly array $lines,
        private bool $shipmentRequested,
        private readonly FinancingPlan $financing,
        private bool $contractSigned,
        private bool $initialPaid,
        // Referencia EXTERNA legible del pedido (el correlativo que manda el servicio/POS: numérico o
        // alfanumérico). Es lo que ve el chofer/cliente y lo que viaja a shipments.order_reference; nunca el
        // UUID. Opcional: si el servicio no la manda, el fulfillment cae al id de la orden (ver dispatcher).
        private readonly ?string $reference = null,
    ) {}

    /**
     * Crea una orden en checkout (estado pendiente de pago). Requiere al menos una línea. El
     * financiamiento (contado por defecto) determina qué habilita el paso a procesando.
     *
     * @param list<OrderLine> $lines
     */
    public static function place(
        OrderId $id,
        ?Uuid $customerId,
        ShippingAddress $shipTo,
        array $lines,
        string $currency = 'BOB',
        ?string $cartId = null,
        FinancingPlan $financing = FinancingPlan::Cash,
        ?string $reference = null,
        int $discountCents = 0,
    ): self {
        if ($lines === []) {
            throw OrdersException::because('No se puede crear una orden sin líneas.');
        }

        $order = new self($id, $customerId, OrderStatus::Pending, $currency, self::cleanDiscount($discountCents, $lines), $shipTo, $lines, false, $financing, false, false, self::cleanReference($reference));
        $order->recordEvent(new OrderPlaced(
            $id->toString(),
            $customerId?->value,
            $currency,
            $order->totalCents(),
            count($lines),
            $cartId,
        ));

        return $order;
    }

    /**
     * Reconstituye una orden desde persistencia, sin grabar eventos.
     *
     * @param list<OrderLine> $lines
     */
    public static function reconstitute(
        OrderId $id,
        ?Uuid $customerId,
        OrderStatus $status,
        string $currency,
        ShippingAddress $shipTo,
        array $lines,
        bool $shipmentRequested,
        FinancingPlan $financing = FinancingPlan::Cash,
        bool $contractSigned = false,
        bool $initialPaid = false,
        ?string $reference = null,
        int $discountCents = 0,
    ): self {
        return new self($id, $customerId, $status, $currency, self::cleanDiscount($discountCents, $lines), $shipTo, $lines, $shipmentRequested, $financing, $contractSigned, $initialPaid, self::cleanReference($reference));
    }

    /**
     * Confirma el pago (CONTADO). Idempotente: si ya está pagada o en fulfillment, no re-graba. No se puede
     * pagar una orden cancelada. En órdenes a CRÉDITO es no-op: no se cobran en full y su paso a procesando
     * lo gobiernan la firma del contrato y el pago del inicial (ver signContract/recordInitialPayment).
     */
    public function markPaid(string $gatewayRef): void
    {
        if ($this->status === OrderStatus::Cancelled) {
            throw OrdersException::because('No se puede pagar una orden cancelada.');
        }
        if ($this->financing->isCredit()) {
            return;
        }

        $this->promote($gatewayRef);
    }

    /**
     * Reporta la FIRMA DEL CONTRATO de crédito (hecho del POS/sistema de crédito). Solo aplica a órdenes a
     * crédito. Idempotente. Tras firmar, promueve a procesando si ya se cumplen las condiciones del plan.
     */
    public function signContract(?string $reference = null): void
    {
        $this->guardCreditAction();
        if ($this->contractSigned) {
            return;
        }

        $this->contractSigned = true;
        $this->recordEvent(new OrderContractSigned($this->id->toString(), $reference));

        $this->promoteIfReady($reference);
    }

    /**
     * Reporta el PAGO DE LA CUOTA INICIAL (hecho del POS/sistema de crédito). Solo aplica a crédito con
     * inicial. Idempotente. Tras registrarlo, promueve a procesando si ya se cumplen las condiciones.
     */
    public function recordInitialPayment(?string $reference = null): void
    {
        $this->guardCreditAction();
        if (!$this->financing->requiresInitial()) {
            throw OrdersException::because('Esta orden de crédito no lleva cuota inicial.');
        }
        if ($this->initialPaid) {
            return;
        }

        $this->initialPaid = true;
        $this->recordEvent(new OrderInitialPaid($this->id->toString(), $reference));

        $this->promoteIfReady($reference);
    }

    /** Las acciones de crédito solo aplican a órdenes a crédito y no cerradas. */
    private function guardCreditAction(): void
    {
        if ($this->status === OrderStatus::Cancelled) {
            throw OrdersException::because('No se puede operar el crédito de una orden cancelada.');
        }
        if (!$this->financing->isCredit()) {
            throw OrdersException::because('Esta orden no es a crédito.');
        }
    }

    /**
     * Promueve a procesando si la orden está pendiente y se cumplen las condiciones del financiamiento:
     * crédito sin inicial → contrato firmado; crédito con inicial → contrato firmado Y inicial pagado.
     */
    private function promoteIfReady(?string $reference): void
    {
        if ($this->status !== OrderStatus::Pending) {
            return;
        }

        $ready = $this->financing->requiresInitial()
            ? $this->contractSigned && $this->initialPaid
            : $this->contractSigned;

        if ($ready) {
            $this->promote($reference ?? 'credit');
        }
    }

    /** Pasa la orden a Paid y emite OrderPaid (el hecho que dispara el fulfillment). Idempotente. */
    private function promote(string $ref): void
    {
        if ($this->status === OrderStatus::Paid || $this->status === OrderStatus::Fulfilling) {
            return;
        }

        $this->status = OrderStatus::Paid;
        $this->recordEvent(new OrderPaid(
            $this->id->toString(),
            $ref,
            $this->totalCents(),
            $this->currency,
        ));
    }

    /**
     * Marca que el fulfillment arrancó (se solicitó el envío). Idempotente por `shipmentRequested`.
     * Solo válido sobre una orden pagada.
     */
    public function markFulfilling(): void
    {
        if ($this->shipmentRequested) {
            return;
        }
        if ($this->status !== OrderStatus::Paid) {
            throw OrdersException::because('Solo una orden pagada puede entrar en fulfillment.');
        }

        $this->status = OrderStatus::Fulfilling;
        $this->shipmentRequested = true;
        $this->recordEvent(new OrderFulfillmentStarted($this->id->toString()));
    }

    /**
     * Cancela la orden. Se permite en cualquier estado no terminal: Pending, Paid o Fulfilling (ADR 020).
     * Idempotente: si ya está cancelada, no re-graba. `was_paid` (estado previo Paid/Fulfilling) viaja en
     * el evento para que los reactores cruzados decidan reembolso y logística inversa.
     *
     * @param string|null $reason motivo opcional (p. ej. `unpaid_timeout` en la expiración por cron)
     * @param string      $source origen: `pos`, `manual` (admin), `cron` (expiración), `customer`
     */
    public function cancel(?string $reason = null, string $source = 'manual'): void
    {
        if ($this->status === OrderStatus::Cancelled) {
            return;
        }
        if (!in_array($this->status, [OrderStatus::Pending, OrderStatus::Paid, OrderStatus::Fulfilling], true)) {
            throw OrdersException::because('No se puede cancelar una orden en un estado terminal.');
        }

        $wasPaid = $this->status === OrderStatus::Paid || $this->status === OrderStatus::Fulfilling;

        $this->status = OrderStatus::Cancelled;
        $this->recordEvent(new OrderCancelled($this->id->toString(), $wasPaid, $reason, $source));
    }

    /**
     * Subtotal de productos (suma de líneas, sin descuento), en centavos.
     */
    public function subtotalCents(): int
    {
        $subtotal = 0;
        foreach ($this->lines as $line) {
            $subtotal += $line->subtotalCents();
        }

        return $subtotal;
    }

    /**
     * Total NETO a cobrar (subtotal − descuento congelado, nunca negativo), en centavos. Es el monto que
     * viaja en OrderPlaced/OrderPaid y el que se cobra al cliente.
     */
    public function totalCents(): int
    {
        return max(0, $this->subtotalCents() - $this->discountCents);
    }

    /**
     * Descuento de promociones congelado al checkout, en centavos (0 = sin descuento).
     */
    public function discountCents(): int
    {
        return $this->discountCents;
    }

    public function id(): OrderId
    {
        return $this->id;
    }

    /**
     * Referencia externa legible del pedido (correlativo del servicio), o null si no se informó. Es lo que
     * debe mostrarse y propagarse al envío; el UUID nunca se expone al usuario.
     */
    public function reference(): ?string
    {
        return $this->reference;
    }

    public function customerId(): ?Uuid
    {
        return $this->customerId;
    }

    public function status(): OrderStatus
    {
        return $this->status;
    }

    public function currency(): string
    {
        return $this->currency;
    }

    public function shipTo(): ShippingAddress
    {
        return $this->shipTo;
    }

    /**
     * @return list<OrderLine>
     */
    public function lines(): array
    {
        return $this->lines;
    }

    public function shipmentRequested(): bool
    {
        return $this->shipmentRequested;
    }

    public function financing(): FinancingPlan
    {
        return $this->financing;
    }

    public function contractSigned(): bool
    {
        return $this->contractSigned;
    }

    public function initialPaid(): bool
    {
        return $this->initialPaid;
    }

    /**
     * Normaliza la referencia externa: recorta y convierte el vacío en null. No impone formato (el servicio
     * manda el correlativo tal cual: numérico o alfanumérico), solo descarta espacios y cadenas vacías.
     */
    private static function cleanReference(?string $reference): ?string
    {
        if ($reference === null) {
            return null;
        }

        $trimmed = trim($reference);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * Normaliza el descuento congelado: no negativo y topado al subtotal de las líneas (una promoción no
     * puede dejar el total por debajo de cero). Blinda la invariante al crear y al reconstituir.
     *
     * @param list<OrderLine> $lines
     */
    private static function cleanDiscount(int $discountCents, array $lines): int
    {
        $subtotal = 0;
        foreach ($lines as $line) {
            $subtotal += $line->subtotalCents();
        }

        return max(0, min($discountCents, $subtotal));
    }
}
