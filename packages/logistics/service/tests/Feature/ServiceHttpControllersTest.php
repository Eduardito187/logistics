<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Logistics\Service\Infrastructure\Persistence\Eloquent\Model\ServiceOrderRecord;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Cobertura de los controllers HTTP de la puerta `app` del contexto Service (técnico: agenda, detalle,
 * marcar en sitio, resolver con evidencia) y del FormRequest que valida la resolución. Se omite el
 * middleware de puerta para ejercitar solo el contrato de los controllers (ApiController) y la cadena CQRS
 * detrás, contra logistics_test. El alcance por técnico se deriva del usuario autenticado (actingAs). Skip
 * sin PostgreSQL.
 */
beforeEach(function (): void {
    $this->withoutMiddleware();
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/**
 * Crea una orden de servicio directamente en la base para los endpoints que operan sobre una existente.
 */
function serviceHttpSeed(string $status = 'scheduled', ?string $technicianId = null): ServiceOrderRecord
{
    return ServiceOrderRecord::factory()->create([
        'status' => $status,
        'technician_id' => $technicianId,
    ]);
}

it('lista la agenda del técnico autenticado (envelope data + meta)', function (): void {
    $user = User::factory()->create();
    serviceHttpSeed('scheduled', (string) $user->getKey());
    serviceHttpSeed('scheduled', (string) $user->getKey());
    // Orden de otro técnico: no debe aparecer en la agenda del autenticado.
    serviceHttpSeed('scheduled', (string) User::factory()->create()->getKey());

    $this->actingAs($user)
        ->getJson('/api/v1/app/service/orders?per_page=10&page=1')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonStructure(['data', 'meta' => ['count', 'page', 'per_page', 'total', 'total_pages']]);
});

it('devuelve una orden por su id con la forma de la API', function (): void {
    $record = serviceHttpSeed('scheduled', '42');

    $this->getJson('/api/v1/app/service/orders/'.$record->getKey())
        ->assertOk()
        ->assertJsonPath('data.id', (string) $record->getKey())
        ->assertJsonPath('data.status', 'scheduled');
});

it('responde 404 al pedir una orden inexistente', function (): void {
    $this->getJson('/api/v1/app/service/orders/'.Uuid::generate()->value)
        ->assertStatus(404)
        ->assertJsonPath('error.code', 'not_found');
});

it('marca en sitio una orden agendada con técnico (202) y la deja en sitio', function (): void {
    $record = serviceHttpSeed('scheduled', '42');

    $this->postJson('/api/v1/app/service/orders/'.$record->getKey().'/on-site')
        ->assertStatus(202)
        ->assertJsonPath('data.accepted', true)
        ->assertJsonPath('data.service_order_id', (string) $record->getKey());

    expect(DB::table('service_orders')->where('id', $record->getKey())->value('status'))->toBe('on_site');
});

it('resuelve una orden en sitio con evidencia (202) y guarda el checklist', function (): void {
    $record = serviceHttpSeed('on_site', '42');

    $this->postJson('/api/v1/app/service/orders/'.$record->getKey().'/resolve', [
        'photo_urls' => ['https://cdn.test/pod.jpg'],
        'checklist' => [['label' => 'Device powers on', 'passed' => true]],
    ])->assertStatus(202)
        ->assertJsonPath('data.service_order_id', (string) $record->getKey());

    expect(DB::table('service_orders')->where('id', $record->getKey())->value('status'))->toBe('resolved')
        ->and(DB::table('service_order_evidence')->where('service_order_id', $record->getKey())->count())->toBe(1);
});

it('rechaza resolver sin fotos (422)', function (): void {
    $record = serviceHttpSeed('on_site', '42');

    $this->postJson('/api/v1/app/service/orders/'.$record->getKey().'/resolve', [
        'photo_urls' => [],
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['photo_urls']);
});

it('traduce una regla de negocio violada a 422 (marcar en sitio sin técnico)', function (): void {
    $record = serviceHttpSeed('scheduled');

    $this->postJson('/api/v1/app/service/orders/'.$record->getKey().'/on-site')
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'domain_rule_violation');
});
