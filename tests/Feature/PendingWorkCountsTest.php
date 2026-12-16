<?php

declare(strict_types=1);

use App\Filament\Support\PendingWorkCounts;
use Illuminate\Support\Facades\Cache;
use Logistics\Inbound\Infrastructure\Persistence\Eloquent\Model\AsnRecord;

// Señal viva de la Ola 7: conteos de trabajo pendiente baratos, cacheados (forma primitiva) y TOLERANTES
// (ante cualquier error devuelven 0, nunca rompen la home). Cada número sale de un read-side que ya existe.

beforeEach(function (): void {
    // Cada test parte sin conteos cacheados, para medir la fuente real y no un valor viejo.
    Cache::flush();
});

it('devuelve enteros no negativos sin datos (tolerante, nunca rompe)', function (): void {
    expect(PendingWorkCounts::dispatchReady())->toBeInt()->toBeGreaterThanOrEqual(0)
        ->and(PendingWorkCounts::incomingToReceive())->toBeInt()->toBeGreaterThanOrEqual(0)
        ->and(PendingWorkCounts::needsAttention())->toBeInt()->toBeGreaterThanOrEqual(0);
});

it('cuenta los envíos entrantes pendientes de recibir desde el read-side de inbound', function (): void {
    // Tres ASN en estados pendientes (announced/scheduled) y uno ya recibido (no cuenta).
    AsnRecord::factory()->count(2)->create(['status' => 'announced']);
    AsnRecord::factory()->create(['status' => 'scheduled']);
    AsnRecord::factory()->create(['status' => 'received']);

    expect(PendingWorkCounts::incomingToReceive())->toBe(3);
});

it('cachea el conteo: no refleja cambios hasta que expira el TTL', function (): void {
    AsnRecord::factory()->create(['status' => 'announced']);

    // Primera lectura: cachea 1.
    expect(PendingWorkCounts::incomingToReceive())->toBe(1);

    // Se suma otro ASN pendiente, pero la lectura sigue sirviendo el valor cacheado.
    AsnRecord::factory()->create(['status' => 'announced']);
    expect(PendingWorkCounts::incomingToReceive())->toBe(1);

    // Tras invalidar la caché, la lectura vuelve a la fuente y ve los dos.
    Cache::flush();
    expect(PendingWorkCounts::incomingToReceive())->toBe(2);
});
