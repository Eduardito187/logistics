<?php

declare(strict_types=1);

use Logistics\Tracking\Domain\ValueObject\VisibleStatus;

it('maps execution.shipment_partially_delivered to PartiallyDelivered', function (): void {
    expect(VisibleStatus::fromExecutionEvent('execution.shipment_partially_delivered'))
        ->toBe(VisibleStatus::PartiallyDelivered);
});

it('allows transition from OnTheWay to PartiallyDelivered', function (): void {
    expect(VisibleStatus::OnTheWay->canTransitionTo(VisibleStatus::PartiallyDelivered))->toBeTrue();
});

it('allows transition from PartiallyDelivered to Delivered', function (): void {
    expect(VisibleStatus::PartiallyDelivered->canTransitionTo(VisibleStatus::Delivered))->toBeTrue();
});

it('allows transition from PartiallyDelivered to Failed', function (): void {
    expect(VisibleStatus::PartiallyDelivered->canTransitionTo(VisibleStatus::Failed))->toBeTrue();
});

it('allows transition from PartiallyDelivered to Rescheduled', function (): void {
    expect(VisibleStatus::PartiallyDelivered->canTransitionTo(VisibleStatus::Rescheduled))->toBeTrue();
});

it('allows transition from PartiallyDelivered to Cancelled', function (): void {
    expect(VisibleStatus::PartiallyDelivered->canTransitionTo(VisibleStatus::Cancelled))->toBeTrue();
});

it('does not allow transition from PartiallyDelivered to Pending', function (): void {
    expect(VisibleStatus::PartiallyDelivered->canTransitionTo(VisibleStatus::Pending))->toBeFalse();
});

it('does not allow transition from Failed to PartiallyDelivered', function (): void {
    expect(VisibleStatus::Failed->canTransitionTo(VisibleStatus::PartiallyDelivered))->toBeTrue();
});

it('PartiallyDelivered is not terminal', function (): void {
    expect(VisibleStatus::PartiallyDelivered->isTerminal())->toBeFalse();
});

it('PartiallyDelivered label is Entrega parcial', function (): void {
    expect(VisibleStatus::PartiallyDelivered->label())->toBe('Entrega parcial');
});
