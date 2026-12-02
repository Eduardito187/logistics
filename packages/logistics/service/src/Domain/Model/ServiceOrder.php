<?php

declare(strict_types=1);

namespace Logistics\Service\Domain\Model;

use Logistics\Service\Domain\Event\ServiceOrderCancelled;
use Logistics\Service\Domain\Event\ServiceOrderCreated;
use Logistics\Service\Domain\Event\ServiceOrderMarkedOnSite;
use Logistics\Service\Domain\Event\ServiceOrderRescheduled;
use Logistics\Service\Domain\Event\ServiceOrderResolved;
use Logistics\Service\Domain\Event\ServiceOrderTechnicianAssigned;
use Logistics\Service\Domain\Exception\ServiceException;
use Logistics\Service\Domain\ValueObject\ResolvedAsset;
use Logistics\Service\Domain\ValueObject\ServiceEvidence;
use Logistics\Service\Domain\ValueObject\ServiceOrderId;
use Logistics\Service\Domain\ValueObject\ServiceOrigin;
use Logistics\Service\Domain\ValueObject\ServiceSchedule;
use Logistics\Service\Domain\ValueObject\ServiceStatus;
use Logistics\Service\Domain\ValueObject\ServiceType;
use Logistics\Shared\Domain\Aggregate\AggregateRoot;

/**
 * Orden de servicio técnico (OLA 5.1, R9/D5). Agregado raíz del contexto service.
 *
 * Custodia el ciclo de vida y sus invariantes: Scheduled → OnSite → Resolved, con Rescheduled (vuelve al
 * flujo agendado) y Cancelled como salidas. "Pensar en grande": no es entregar una caja, sino instalación,
 * entrega, despacho o reparación (ServiceType), con agenda de técnico, evidencia (foto + checklist) y
 * reprogramación. Puede NACER de un pedido/envío (ServiceOrigin) o ser independiente (sin origen).
 *
 * Las referencias a otros contextos (cliente, técnico, origen) se guardan como texto/valor legible, no como
 * FK: service no se acopla a accounts, access ni orders/shipments (cada contexto es extraíble a servicio).
 *
 * Preparado para 5.2 (valorización de devoluciones/reparaciones): el tipo `repair` y la evidencia resuelta
 * son el punto de enganche; el evento `service.service_order_resolved` ya arrastra tipo + checklist.
 */
final class ServiceOrder extends AggregateRoot
{
    private function __construct(
        private readonly ServiceOrderId $id,
        private readonly string $code,
        private readonly ServiceType $type,
        private readonly string $customerName,
        private readonly ?string $customerId,
        private readonly string $address,
        private readonly ?ServiceOrigin $origin,
        private ?string $technicianId,
        private ServiceSchedule $schedule,
        private ServiceStatus $status,
        private ?ServiceEvidence $evidence,
    ) {}

    /**
     * Agenda una orden de servicio. Exige código legible, cliente, dirección y agenda (fecha + ventana). El
     * técnico es opcional al agendar (se asigna luego). Nace en estado `scheduled`.
     */
    public static function create(
        ServiceOrderId $id,
        string $code,
        ServiceType $type,
        string $customerName,
        ?string $customerId,
        string $address,
        ?ServiceOrigin $origin,
        ServiceSchedule $schedule,
        ?string $technicianId = null,
    ): self {
        $code = trim($code);
        if ($code === '') {
            throw ServiceException::because('La orden de servicio debe tener un código legible.');
        }
        $customerName = trim($customerName);
        if ($customerName === '') {
            throw ServiceException::because('La orden de servicio debe indicar el cliente.');
        }
        $address = trim($address);
        if ($address === '') {
            throw ServiceException::because('La orden de servicio debe indicar la dirección de la visita.');
        }
        $customerId = self::normalizeOptional($customerId);
        $technicianId = self::normalizeOptional($technicianId);

        $order = new self(
            $id,
            $code,
            $type,
            $customerName,
            $customerId,
            $address,
            $origin,
            $technicianId,
            $schedule,
            ServiceStatus::Scheduled,
            null,
        );
        $order->recordEvent(new ServiceOrderCreated(
            $id->toString(),
            $code,
            $type->value,
            $customerName,
            $customerId,
            $address,
            $origin?->kind->value,
            $origin?->reference,
            $technicianId,
            $schedule->date->format('Y-m-d'),
            $schedule->window,
        ));

        return $order;
    }

    /**
     * Reconstituye desde persistencia, sin grabar eventos (ya ocurrieron).
     */
    public static function reconstitute(
        ServiceOrderId $id,
        string $code,
        ServiceType $type,
        string $customerName,
        ?string $customerId,
        string $address,
        ?ServiceOrigin $origin,
        ?string $technicianId,
        ServiceSchedule $schedule,
        ServiceStatus $status,
        ?ServiceEvidence $evidence,
    ): self {
        return new self(
            $id,
            $code,
            $type,
            $customerName,
            $customerId,
            $address,
            $origin,
            $technicianId,
            $schedule,
            $status,
            $evidence,
        );
    }

    /**
     * Asigna (o reasigna) el técnico. No se permite sobre una orden terminal (resuelta/cancelada).
     */
    public function assignTechnician(string $technicianId): void
    {
        if ($this->status->isTerminal()) {
            throw ServiceException::because("No se puede asignar técnico a una orden en estado {$this->status->value}.");
        }
        $technicianId = trim($technicianId);
        if ($technicianId === '') {
            throw ServiceException::because('El técnico asignado no puede estar vacío.');
        }

        $this->technicianId = $technicianId;
        $this->recordEvent(new ServiceOrderTechnicianAssigned($this->id->toString(), $technicianId));
    }

    /**
     * Marca que el técnico llegó al sitio. Solo desde Scheduled/Rescheduled y con técnico asignado.
     * Idempotente si ya está OnSite.
     */
    public function markOnSite(): void
    {
        if ($this->status === ServiceStatus::OnSite) {
            return;
        }
        if ($this->status !== ServiceStatus::Scheduled && $this->status !== ServiceStatus::Rescheduled) {
            throw ServiceException::because("No se puede marcar en sitio una orden en estado {$this->status->value}.");
        }
        if ($this->technicianId === null) {
            throw ServiceException::because('No se puede marcar en sitio sin un técnico asignado.');
        }

        $this->status = ServiceStatus::OnSite;
        $this->recordEvent(new ServiceOrderMarkedOnSite($this->id->toString(), $this->technicianId));
    }

    /**
     * Resuelve la visita con evidencia (foto obligatoria + checklist técnico). Solo desde OnSite. La foto es
     * la prueba del servicio (la exige ServiceEvidence). Terminal.
     *
     * Opcionalmente arrastra el ACTIVO reparado/devuelto a valorizar (5.2): va en el evento para que el
     * reactor de warehouse lo valorice y reingrese a bodega. No se persiste en service (es de warehouse).
     */
    public function resolve(ServiceEvidence $evidence, ?ResolvedAsset $asset = null): void
    {
        if ($this->status !== ServiceStatus::OnSite) {
            throw ServiceException::because("No se puede resolver una orden en estado {$this->status->value} (debe estar en sitio).");
        }

        $this->status = ServiceStatus::Resolved;
        $this->evidence = $evidence;
        $this->recordEvent(new ServiceOrderResolved(
            $this->id->toString(),
            $this->type->value,
            $this->technicianId,
            $evidence->photoUrls,
            $evidence->checklistToArray(),
            $asset?->toArray(),
        ));
    }

    /**
     * Reprograma la orden a una nueva fecha/ventana (reusa el ciclo 0.3). Desde Scheduled/OnSite/Rescheduled
     * (no terminal). Deja la orden en estado Rescheduled.
     */
    public function reschedule(ServiceSchedule $schedule, string $reason): void
    {
        if ($this->status->isTerminal()) {
            throw ServiceException::because("No se puede reprogramar una orden en estado {$this->status->value}.");
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw ServiceException::because('La reprogramación debe indicar un motivo.');
        }

        $this->schedule = $schedule;
        $this->status = ServiceStatus::Rescheduled;
        $this->recordEvent(new ServiceOrderRescheduled(
            $this->id->toString(),
            $schedule->date->format('Y-m-d'),
            $schedule->window,
            $reason,
        ));
    }

    /**
     * Cancela la orden. Desde cualquier estado no terminal. Idempotente si ya está cancelada.
     */
    public function cancel(string $reason): void
    {
        if ($this->status === ServiceStatus::Cancelled) {
            return;
        }
        if ($this->status === ServiceStatus::Resolved) {
            throw ServiceException::because('No se puede cancelar una orden ya resuelta.');
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw ServiceException::because('La cancelación debe indicar un motivo.');
        }

        $this->status = ServiceStatus::Cancelled;
        $this->recordEvent(new ServiceOrderCancelled($this->id->toString(), $reason));
    }

    public function id(): ServiceOrderId
    {
        return $this->id;
    }

    public function code(): string
    {
        return $this->code;
    }

    public function type(): ServiceType
    {
        return $this->type;
    }

    public function customerName(): string
    {
        return $this->customerName;
    }

    public function customerId(): ?string
    {
        return $this->customerId;
    }

    public function address(): string
    {
        return $this->address;
    }

    public function origin(): ?ServiceOrigin
    {
        return $this->origin;
    }

    public function technicianId(): ?string
    {
        return $this->technicianId;
    }

    public function schedule(): ServiceSchedule
    {
        return $this->schedule;
    }

    public function status(): ServiceStatus
    {
        return $this->status;
    }

    public function evidence(): ?ServiceEvidence
    {
        return $this->evidence;
    }

    /**
     * Recorta un valor opcional: trim y colapsa '' a null.
     */
    private static function normalizeOptional(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
