<?php

declare(strict_types=1);

namespace Logistics\Service\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * La visita técnica se resolvió con evidencia (on_site → resolved). Lleva las fotos y el checklist técnico
 * capturados para que aguas abajo (tracking/notifications, y en 5.2 la valorización) los proyecten.
 */
final readonly class ServiceOrderResolved extends BaseDomainEvent
{
    /**
     * @param list<string>                                                                                                         $photoUrls
     * @param list<array{label: string, passed: bool, note: string|null}>                                                          $checklist
     * @param array{sku: string, quantity: int, base_value_cents: int, node_id: string, condition: ?string, currency: string}|null $restock   activo reparado/devuelto a valorizar (5.2); null si la orden no reingresa nada
     */
    public function __construct(
        string $aggregateId,
        public string $type,
        public ?string $technicianId,
        public array $photoUrls,
        public array $checklist,
        public ?array $restock = null,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'service.service_order_resolved';
    }

    public function payload(): array
    {
        return [
            'type' => $this->type,
            'technician_id' => $this->technicianId,
            'photo_urls' => $this->photoUrls,
            'checklist' => $this->checklist,
            'restock' => $this->restock,
        ];
    }
}
