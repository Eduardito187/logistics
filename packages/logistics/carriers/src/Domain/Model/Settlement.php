<?php

declare(strict_types=1);

namespace Logistics\Carriers\Domain\Model;

use Logistics\Carriers\Domain\Event\CodCollectedRecorded;
use Logistics\Carriers\Domain\Event\SettlementApproved;
use Logistics\Carriers\Domain\Event\SettlementDisputed;
use Logistics\Carriers\Domain\Event\SettlementDocumentAttached;
use Logistics\Carriers\Domain\Event\SettlementPaid;
use Logistics\Carriers\Domain\Event\SettlementSubmitted;
use Logistics\Carriers\Domain\Exception\CarriersException;
use Logistics\Carriers\Domain\ValueObject\BillingPeriod;
use Logistics\Carriers\Domain\ValueObject\CorridorRef;
use Logistics\Carriers\Domain\ValueObject\Money;
use Logistics\Carriers\Domain\ValueObject\SettlementId;
use Logistics\Carriers\Domain\ValueObject\SettlementStatus;
use Logistics\Carriers\Domain\ValueObject\VehicleClass;
use Logistics\Shared\Domain\Aggregate\AggregateRoot;

/**
 * Liquidación de lo que se le debe a un transportista por el servicio prestado en un corredor durante
 * un período (P2-CAR-04).
 *
 * Ciclo de vida: el transportista la envía (Submitted); la operación la aprueba (Approved) y luego la
 * marca pagada (Paid), o la objeta (Disputed) si hay una discrepancia. Desde Disputed se puede volver a
 * enviar/aprobar. El agregado protege las transiciones válidas y acumula sus documentos (factura,
 * comprobantes). Referencia al transportista por id como texto para no acoplarse al agregado Carrier.
 *
 * Guarda además la clase de vehículo con la que se tarifó el servicio (opcional: null en liquidaciones
 * históricas o cuando no se pudo determinar sin ambigüedad).
 */
final class Settlement extends AggregateRoot
{
    /**
     * COD (contra entrega) acumulado que el transportista ya cobró en sus entregas: informativo, para
     * netear contra lo adeudado. NUNCA muta el `amount` declarado. Arranca en cero.
     */
    private Money $codCollected;

    /**
     * Ids de las entregas cuyo COD ya se aplicó (clave de idempotencia): una reentrega del outbox no
     * vuelve a sumar. Se persiste como forma primitiva (lista de strings) junto a la liquidación.
     *
     * @var list<string>
     */
    private array $codDeliveryIds;

    /**
     * @param list<array{type: string, reference: string}> $documents
     * @param list<string>                                 $codDeliveryIds
     */
    private function __construct(
        private readonly SettlementId $id,
        private readonly string $carrierId,
        private readonly CorridorRef $corridor,
        private readonly BillingPeriod $period,
        private readonly Money $amount,
        private readonly string $reference,
        private SettlementStatus $status,
        private ?string $disputeReason,
        private ?string $paymentReference,
        private array $documents,
        private readonly ?VehicleClass $vehicleClass = null,
        ?Money $codCollected = null,
        array $codDeliveryIds = [],
    ) {
        // El COD acumulado arranca en cero en la misma moneda del monto declarado (o el reconstituido).
        $this->codCollected = $codCollected ?? Money::of(0, $amount->currency);
        $this->codDeliveryIds = array_values($codDeliveryIds);
    }

    /**
     * El transportista envía una liquidación nueva. Arranca en Submitted.
     *
     * @param list<array{type: string, reference: string}> $documents
     */
    public static function submit(
        SettlementId $id,
        string $carrierId,
        CorridorRef $corridor,
        BillingPeriod $period,
        Money $amount,
        string $reference,
        array $documents = [],
        ?VehicleClass $vehicleClass = null,
    ): self {
        $carrierId = trim($carrierId);
        if ($carrierId === '') {
            throw CarriersException::because('La liquidación requiere un transportista.');
        }
        $reference = trim($reference);
        if ($reference === '') {
            throw CarriersException::because('La liquidación requiere una referencia (p. ej. número de factura).');
        }
        if ($amount->cents <= 0) {
            throw CarriersException::because('El monto de la liquidación debe ser mayor que cero.');
        }

        $settlement = new self(
            $id,
            $carrierId,
            $corridor,
            $period,
            $amount,
            $reference,
            SettlementStatus::Submitted,
            null,
            null,
            array_values($documents),
            $vehicleClass,
        );
        $settlement->recordEvent(new SettlementSubmitted(
            $id->toString(),
            $carrierId,
            $corridor->from,
            $corridor->to,
            $corridor->type,
            $period->toString(),
            $amount->cents,
            $amount->currency,
            $reference,
        ));

        return $settlement;
    }

    /**
     * Abre una liquidación PENDIENTE del sistema para acumular COD cuando el transportista todavía no
     * envió la suya del período. Nace en Submitted, con monto declarado cero y una referencia de sistema;
     * NO graba `SettlementSubmitted` (no es una presentación del transportista, es un contenedor de COD).
     * Cuando el transportista envíe su liquidación real, la operación concilia el COD acumulado.
     */
    public static function openForCodCollection(
        SettlementId $id,
        string $carrierId,
        CorridorRef $corridor,
        BillingPeriod $period,
        string $currency,
    ): self {
        return new self(
            $id,
            trim($carrierId),
            $corridor,
            $period,
            Money::of(0, $currency),
            'COD-AUTO',
            SettlementStatus::Submitted,
            null,
            null,
            [],
            null,
        );
    }

    /**
     * Reconstituye una liquidación desde persistencia, sin grabar eventos (ya ocurrieron).
     *
     * @param list<array{type: string, reference: string}> $documents
     * @param list<string>                                 $codDeliveryIds
     */
    public static function reconstitute(
        SettlementId $id,
        string $carrierId,
        CorridorRef $corridor,
        BillingPeriod $period,
        Money $amount,
        string $reference,
        SettlementStatus $status,
        ?string $disputeReason,
        ?string $paymentReference,
        array $documents,
        ?VehicleClass $vehicleClass = null,
        ?Money $codCollected = null,
        array $codDeliveryIds = [],
    ): self {
        return new self(
            $id,
            $carrierId,
            $corridor,
            $period,
            $amount,
            $reference,
            $status,
            $disputeReason,
            $paymentReference,
            array_values($documents),
            $vehicleClass,
            $codCollected,
            array_values($codDeliveryIds),
        );
    }

    /**
     * Aprueba la liquidación. Solo desde Submitted o Disputed.
     */
    public function approve(): void
    {
        if (!in_array($this->status, [SettlementStatus::Submitted, SettlementStatus::Disputed], true)) {
            throw CarriersException::because(
                "No se puede aprobar una liquidación en estado {$this->status->value}.",
            );
        }
        $this->status = SettlementStatus::Approved;
        $this->disputeReason = null;
        $this->recordEvent(new SettlementApproved($this->id->toString()));
    }

    /**
     * Marca la liquidación como pagada. Solo desde Approved.
     */
    public function markPaid(string $paymentReference): void
    {
        if ($this->status !== SettlementStatus::Approved) {
            throw CarriersException::because(
                "Solo se puede pagar una liquidación aprobada; está en {$this->status->value}.",
            );
        }
        $paymentReference = trim($paymentReference);
        if ($paymentReference === '') {
            throw CarriersException::because('El pago requiere una referencia (p. ej. número de transferencia).');
        }
        $this->status = SettlementStatus::Paid;
        $this->paymentReference = $paymentReference;
        $this->recordEvent(new SettlementPaid($this->id->toString(), $paymentReference));
    }

    /**
     * Objeta la liquidación por una discrepancia. No se puede objetar una ya pagada.
     */
    public function dispute(string $reason): void
    {
        if ($this->status === SettlementStatus::Paid) {
            throw CarriersException::because('No se puede objetar una liquidación ya pagada.');
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw CarriersException::because('La objeción requiere un motivo.');
        }
        $this->status = SettlementStatus::Disputed;
        $this->disputeReason = $reason;
        $this->recordEvent(new SettlementDisputed($this->id->toString(), $reason));
    }

    /**
     * Adjunta un documento a la liquidación. No se admiten cambios en una ya pagada.
     *
     * @param array{type: string, reference: string} $document
     */
    public function attachDocument(array $document): void
    {
        if ($this->status === SettlementStatus::Paid) {
            throw CarriersException::because('No se pueden adjuntar documentos a una liquidación ya pagada.');
        }
        $type = trim($document['type']);
        $reference = trim($document['reference']);
        if ($type === '' || $reference === '') {
            throw CarriersException::because('El documento requiere tipo y referencia.');
        }
        $this->documents[] = ['type' => $type, 'reference' => $reference];
        $this->recordEvent(new SettlementDocumentAttached($this->id->toString(), $type, $reference));
    }

    /**
     * Acumula un COD (contra entrega) cobrado por el transportista en una entrega. Es ADITIVO e
     * INFORMATIVO: suma al total cobrado (`codCollected`) sin tocar el monto adeudado declarado (`amount`)
     * ni el estado de la liquidación; sirve para netear.
     *
     * IDEMPOTENTE por `deliveryId` (misma guarda que {@see CarrierTrip::recordShipmentDelivery}): el comando
     * deduplica pasando el id de la entrega y cortando con el booleano. Devuelve `true` si el COD es nuevo y
     * se contabilizó (graba `CodCollectedRecorded`), y `false` si esa entrega ya se había aplicado, para que
     * una reentrega del outbox no sume dos veces. El monto debe venir en la misma moneda de la liquidación
     * (Money::add lo exige).
     */
    public function recordCodCollected(Money $amount, string $deliveryId): bool
    {
        $deliveryId = strtolower(trim($deliveryId));
        if ($deliveryId === '' || in_array($deliveryId, $this->codDeliveryIds, true)) {
            return false;
        }

        $this->codDeliveryIds[] = $deliveryId;
        $this->codCollected = $this->codCollected->add($amount);
        $this->recordEvent(new CodCollectedRecorded(
            $this->id->toString(),
            $amount->cents,
            $amount->currency,
            $deliveryId,
        ));

        return true;
    }

    public function id(): SettlementId
    {
        return $this->id;
    }

    public function carrierId(): string
    {
        return $this->carrierId;
    }

    public function corridor(): CorridorRef
    {
        return $this->corridor;
    }

    public function period(): BillingPeriod
    {
        return $this->period;
    }

    public function amount(): Money
    {
        return $this->amount;
    }

    public function reference(): string
    {
        return $this->reference;
    }

    public function status(): SettlementStatus
    {
        return $this->status;
    }

    public function disputeReason(): ?string
    {
        return $this->disputeReason;
    }

    public function paymentReference(): ?string
    {
        return $this->paymentReference;
    }

    /**
     * @return list<array{type: string, reference: string}>
     */
    public function documents(): array
    {
        return $this->documents;
    }

    /**
     * Clase de vehículo con la que se tarifó el servicio; null si es histórica o no se pudo determinar.
     */
    public function vehicleClass(): ?VehicleClass
    {
        return $this->vehicleClass;
    }

    /**
     * COD acumulado que el transportista ya cobró (informativo, para netear). Cero si no hubo cobros.
     */
    public function codCollected(): Money
    {
        return $this->codCollected;
    }

    /**
     * Ids de las entregas cuyo COD ya se contabilizó (clave de idempotencia).
     *
     * @return list<string>
     */
    public function codDeliveryIds(): array
    {
        return $this->codDeliveryIds;
    }
}
