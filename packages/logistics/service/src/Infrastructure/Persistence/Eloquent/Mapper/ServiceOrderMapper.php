<?php

declare(strict_types=1);

namespace Logistics\Service\Infrastructure\Persistence\Eloquent\Mapper;

use DateTimeImmutable;
use Logistics\Service\Domain\Model\ServiceOrder;
use Logistics\Service\Domain\ValueObject\ChecklistItem;
use Logistics\Service\Domain\ValueObject\ServiceEvidence;
use Logistics\Service\Domain\ValueObject\ServiceOrderId;
use Logistics\Service\Domain\ValueObject\ServiceOrigin;
use Logistics\Service\Domain\ValueObject\ServiceOriginKind;
use Logistics\Service\Domain\ValueObject\ServiceSchedule;
use Logistics\Service\Domain\ValueObject\ServiceStatus;
use Logistics\Service\Domain\ValueObject\ServiceType;
use Logistics\Service\Infrastructure\Persistence\Eloquent\Model\ServiceOrderEvidenceRecord;
use Logistics\Service\Infrastructure\Persistence\Eloquent\Model\ServiceOrderRecord;

/**
 * Traduce entre el agregado ServiceOrder (dominio) y su fila Eloquent + las filas de su checklist.
 */
final class ServiceOrderMapper
{
    public function toDomain(ServiceOrderRecord $record): ServiceOrder
    {
        $origin = null;
        if ($record->origin_kind !== null && $record->origin_reference !== null) {
            $origin = ServiceOrigin::of(ServiceOriginKind::fromLoose($record->origin_kind), $record->origin_reference);
        }

        $evidence = null;
        $photos = $record->evidence_photos ?? [];
        if ($photos !== []) {
            $checklist = array_values($record->checklist
                ->map(static fn (ServiceOrderEvidenceRecord $item): ChecklistItem => ChecklistItem::of(
                    $item->label,
                    $item->passed,
                    $item->note,
                ))
                ->all());
            $evidence = ServiceEvidence::of(array_values($photos), $checklist);
        }

        return ServiceOrder::reconstitute(
            ServiceOrderId::fromString($record->id),
            $record->code,
            ServiceType::fromLoose($record->type),
            $record->customer_name,
            $record->customer_id,
            $record->address,
            $origin,
            $record->technician_id,
            ServiceSchedule::of(new DateTimeImmutable($record->scheduled_date), $record->window),
            ServiceStatus::fromLoose($record->status),
            $evidence,
        );
    }

    /**
     * Fila de la tabla `service_orders`.
     *
     * @return array{id: string, code: string, type: string, customer_name: string, customer_id: ?string, address: string, origin_kind: ?string, origin_reference: ?string, technician_id: ?string, scheduled_date: string, window: string, status: string, evidence_photos: ?list<string>}
     */
    public function toRow(ServiceOrder $order): array
    {
        $origin = $order->origin();
        $evidence = $order->evidence();

        return [
            'id' => $order->id()->toString(),
            'code' => $order->code(),
            'type' => $order->type()->value,
            'customer_name' => $order->customerName(),
            'customer_id' => $order->customerId(),
            'address' => $order->address(),
            'origin_kind' => $origin?->kind->value,
            'origin_reference' => $origin?->reference,
            'technician_id' => $order->technicianId(),
            'scheduled_date' => $order->schedule()->date->format('Y-m-d'),
            'window' => $order->schedule()->window,
            'status' => $order->status()->value,
            'evidence_photos' => $evidence?->photoUrls,
        ];
    }

    /**
     * Filas de la tabla `service_order_evidence` (checklist técnico) para una orden (sin id: lo pone el
     * repositorio).
     *
     * @return list<array{label: string, passed: bool, note: string|null}>
     */
    public function toChecklistRows(ServiceOrder $order): array
    {
        $evidence = $order->evidence();
        if ($evidence === null) {
            return [];
        }

        return $evidence->checklistToArray();
    }
}
