<?php

declare(strict_types=1);

use Logistics\Execution\Infrastructure\Persistence\Eloquent\FailureReasonRecord;

/**
 * Cobertura del catálogo CONFIGURABLE de motivos de entrega fallida por sus endpoints HTTP de la puerta app
 * (controllers + FormRequests + cadena CQRS). Se omite el middleware de puerta (auth/device/rol) para
 * ejercitar solo el contrato; el gating por rol se prueba aparte. No caza bugs: recorre el happy-path y los
 * rechazos de validación contra logistics_test.
 */
beforeEach(function (): void {
    $this->withoutMiddleware();
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('crea un motivo del catalogo y lo devuelve como recurso', function (): void {
    $this->postJson('/api/v1/app/admin/failure-reasons', [
        'label' => 'Lluvia intensa',
        'active' => true,
        'requires_photo' => true,
        'requires_note' => true,
        'note_label' => 'Detalle',
        'sort_order' => 7,
    ])->assertCreated()
        ->assertJsonPath('data.label', 'Lluvia intensa')
        ->assertJsonPath('data.requires_photo', true);

    expect(FailureReasonRecord::query()->where('label', 'Lluvia intensa')->exists())->toBeTrue();
});

it('rechaza el alta de un motivo sin etiqueta', function (): void {
    $this->postJson('/api/v1/app/admin/failure-reasons', [
        'active' => true,
    ])->assertStatus(422);
});

it('responde 409 ante un code de motivo repetido', function (): void {
    $this->postJson('/api/v1/app/admin/failure-reasons', [
        'label' => 'Primero',
        'code' => 'DUP_CODE',
    ])->assertCreated();

    $this->postJson('/api/v1/app/admin/failure-reasons', [
        'label' => 'Segundo',
        'code' => 'DUP_CODE',
    ])->assertStatus(409);
});

it('lista el catalogo completo para administracion', function (): void {
    $this->postJson('/api/v1/app/admin/failure-reasons', [
        'label' => 'Activo uno',
        'code' => 'ACT_ONE',
    ])->assertCreated();

    $this->getJson('/api/v1/app/admin/failure-reasons')
        ->assertOk()
        ->assertJsonStructure(['data' => [['code', 'label', 'active']]]);
});

it('lista solo los motivos activos para el chofer', function (): void {
    $this->postJson('/api/v1/app/admin/failure-reasons', [
        'label' => 'Visible',
        'code' => 'VISIBLE',
        'active' => true,
    ])->assertCreated();

    $this->getJson('/api/v1/app/config/failure-reasons')
        ->assertOk()
        ->assertJsonStructure(['data' => [['code', 'label']]]);
});

it('edita un motivo del catalogo por su code', function (): void {
    $this->postJson('/api/v1/app/admin/failure-reasons', [
        'label' => 'Editable',
        'code' => 'EDITABLE',
    ])->assertCreated();

    $this->putJson('/api/v1/app/admin/failure-reasons/EDITABLE', [
        'label' => 'Editado',
        'requires_note' => true,
        'sort_order' => 3,
    ])->assertOk()
        ->assertJsonPath('data.label', 'Editado')
        ->assertJsonPath('data.requires_note', true);
});

it('desactiva (soft) un motivo del catalogo por su code', function (): void {
    $this->postJson('/api/v1/app/admin/failure-reasons', [
        'label' => 'Por desactivar',
        'code' => 'DEACTIVATE_ME',
        'active' => true,
    ])->assertCreated();

    $this->deleteJson('/api/v1/app/admin/failure-reasons/DEACTIVATE_ME')
        ->assertOk()
        ->assertJsonPath('data.active', false);

    // Ya no aparece en el catálogo ACTIVO que ve el chofer.
    $codes = collect($this->getJson('/api/v1/app/config/failure-reasons')->json('data'))
        ->pluck('code')
        ->all();
    expect($codes)->not->toContain('DEACTIVATE_ME');
});
