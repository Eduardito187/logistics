<?php

declare(strict_types=1);

namespace Logistics\Service\Application\ReadModel;

use Logistics\Service\Domain\Model\ServiceOrder;

/**
 * Proyección de lectura de una orden de servicio para listados y API. Primitivos: no expone objetos de
 * dominio. El `code` es el valor legible de cara al usuario (nunca el UUID).
 */
final readonly class ServiceOrderView
{
    /**
     * @param list<string>                                                $photoUrls
     * @param list<array{label: string, passed: bool, note: string|null}> $checklist
     */
    private function __construct(
        public string $id,
        public string $code,
        public string $type,
        public string $customerName,
        public ?string $customerId,
        public string $address,
        public ?string $originKind,
        public ?string $originReference,
        public ?string $technicianId,
        public string $scheduledDate,
        public string $window,
        public string $status,
        public array $photoUrls,
        public array $checklist,
    ) {}

    public static function fromDomain(ServiceOrder $order): self
    {
        $evidence = $order->evidence();
        $origin = $order->origin();

        return new self(
            $order->id()->toString(),
            $order->code(),
            $order->type()->value,
            $order->customerName(),
            $order->customerId(),
            $order->address(),
            $origin?->kind->value,
            $origin?->reference,
            $order->technicianId(),
            $order->schedule()->date->format('Y-m-d'),
            $order->schedule()->window,
            $order->status()->value,
            $evidence !== null ? $evidence->photoUrls : [],
            $evidence !== null ? $evidence->checklistToArray() : [],
        );
    }

    /**
     * @return array{id: string, code: string, type: string, customer_name: string, customer_id: string|null, address: string, origin_kind: string|null, origin_reference: string|null, technician_id: string|null, scheduled_date: string, window: string, status: string, photo_urls: list<string>, checklist: list<array{label: string, passed: bool, note: string|null}>}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'type' => $this->type,
            'customer_name' => $this->customerName,
            'customer_id' => $this->customerId,
            'address' => $this->address,
            'origin_kind' => $this->originKind,
            'origin_reference' => $this->originReference,
            'technician_id' => $this->technicianId,
            'scheduled_date' => $this->scheduledDate,
            'window' => $this->window,
            'status' => $this->status,
            'photo_urls' => $this->photoUrls,
            'checklist' => $this->checklist,
        ];
    }
}
