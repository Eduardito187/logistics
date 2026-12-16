<?php

declare(strict_types=1);

use App\Events\DashboardUpdated;
use App\Events\InboxUpdated;
use App\Events\PickingUpdated;
use App\Events\StoreUpdated;
use App\Jobs\BroadcastDashboardUpdated;
use App\Jobs\BroadcastInboxUpdated;
use App\Jobs\BroadcastPickingUpdated;
use App\Jobs\BroadcastStoreUpdated;
use App\Jobs\SendStaffBroadcastPush;
use App\Models\User;
use App\Support\Staff\StaffInbox;
use Illuminate\Support\Facades\Event;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Jobs de difusión en cola: con el tiempo real apagado no hacen nada; encendido, emiten su evento de
 * broadcast por los canales del tema. El push de staff es tolerante si la difusión no existe.
 */
it('los jobs de broadcast no emiten nada con el tiempo real apagado', function (): void {
    config()->set('broadcasting.default', 'null');
    Event::fake([DashboardUpdated::class, PickingUpdated::class, StoreUpdated::class]);

    (new BroadcastDashboardUpdated('2026-12-16', null))->handle();
    (new BroadcastPickingUpdated(null, null, null, null, null))->handle();
    (new BroadcastStoreUpdated(Uuid::generate()->value, null))->handle();

    Event::assertNotDispatched(DashboardUpdated::class);
    Event::assertNotDispatched(PickingUpdated::class);
    Event::assertNotDispatched(StoreUpdated::class);
});

it('los jobs de broadcast emiten su evento con el tiempo real encendido', function (): void {
    config()->set('broadcasting.default', 'log');
    Event::fake([DashboardUpdated::class, PickingUpdated::class, StoreUpdated::class, InboxUpdated::class]);

    (new BroadcastDashboardUpdated('2026-12-16', 'santa_cruz'))->handle();
    (new BroadcastPickingUpdated('santa_cruz', Uuid::generate()->value, 'ORD-1', Uuid::generate()->value, Uuid::generate()->value))->handle();
    (new BroadcastStoreUpdated(Uuid::generate()->value, Uuid::generate()->value))->handle();

    $user = User::factory()->create();
    (new BroadcastInboxUpdated([(int) $user->id], true))->handle(app(StaffInbox::class));

    Event::assertDispatched(DashboardUpdated::class);
    Event::assertDispatched(PickingUpdated::class);
    Event::assertDispatched(StoreUpdated::class);
});

it('el push de staff es tolerante si la difusión no existe', function (): void {
    (new SendStaffBroadcastPush(Uuid::generate()->value))->handle();

    expect(true)->toBeTrue(); // no lanza
});
