<?php

declare(strict_types=1);

use Commerce\Catalog\Application\Command\DraftProduct\DraftProduct;
use Commerce\Catalog\Infrastructure\Persistence\Eloquent\Model\ProductRecord;
use Illuminate\Support\Facades\DB;
use Logistics\Shared\Application\Command\CommandBus;

const SOURCINGEP_URL = '/api/v1/integrations/catalog/products/HEL-SRC/barcodes';
const SOURCINGEP_GTIN = '96385074';

/**
 * Endpoints de sourcing del catálogo (OLA I, F4.1/F4.2/F3) contra PostgreSQL real (logistics_test): los
 * tres PUT de integraciones por SKU (barcodes, supplier, priority).
 *
 * Se omite el middleware de puerta (service.auth/idempotency) para ejercitar el contrato del controller,
 * su FormRequest y la cadena CQRS detrás.
 */
beforeEach(function (): void {
    $this->withoutMiddleware();
    $this->commands = app(CommandBus::class);
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('PUT barcodes guarda el juego por SKU, devuelve la lista y es idempotente', function (): void {
    $this->commands->dispatch(new DraftProduct('Televisor 55', 'tv-src'));

    $this->putJson('/api/v1/integrations/catalog/products/TV-SRC/barcodes', [
        'barcodes' => [
            ['gtin' => SOURCINGEP_GTIN, 'pack_level' => 'each'],
            ['gtin' => '4006381333931', 'pack_level' => 'case', 'sku' => 'TV-SRC-BOX'],
        ],
    ])->assertOk()
        ->assertJsonPath('data.canonical_sku', 'TV-SRC')
        ->assertJsonPath('data.barcodes.0.gtin', SOURCINGEP_GTIN)
        ->assertJsonPath('data.barcodes.1.sku', 'TV-SRC-BOX');

    $record = ProductRecord::query()->where('canonical_sku', 'TV-SRC')->firstOrFail();
    expect($record->barcodes)->toHaveCount(2);

    // Reenviar el mismo juego no graba un segundo evento.
    $this->putJson('/api/v1/integrations/catalog/products/TV-SRC/barcodes', [
        'barcodes' => [
            ['gtin' => SOURCINGEP_GTIN, 'pack_level' => 'each'],
            ['gtin' => '4006381333931', 'pack_level' => 'case', 'sku' => 'TV-SRC-BOX'],
        ],
    ])->assertOk();

    $events = DB::table('outbox_messages')
        ->where('event_name', 'catalog.product_barcodes_changed')
        ->where('aggregate_id', $record->id)
        ->count();
    expect($events)->toBe(1);
});

it('PUT barcodes rechaza con 422 un GTIN no numérico o un dígito verificador inválido', function (): void {
    $this->commands->dispatch(new DraftProduct('Heladera', 'hel-src'));

    $this->putJson(SOURCINGEP_URL, [
        'barcodes' => [['gtin' => 'abc', 'pack_level' => 'each']],
    ])->assertStatus(422);

    // Forma válida pero dígito verificador incorrecto: lo rechaza el dominio (Gtin::of) → 422.
    $this->putJson(SOURCINGEP_URL, [
        'barcodes' => [['gtin' => '4006381333930', 'pack_level' => 'each']],
    ])->assertStatus(422);

    // pack_level fuera del enum (each|inner|case): lo rechaza la validación → 422.
    $this->putJson(SOURCINGEP_URL, [
        'barcodes' => [['gtin' => SOURCINGEP_GTIN, 'pack_level' => 'pallet']],
    ])->assertStatus(422);
});

it('PUT barcodes con lista vacía borra los códigos', function (): void {
    $this->commands->dispatch(new DraftProduct('Microondas', 'mic-src'));

    $this->putJson('/api/v1/integrations/catalog/products/MIC-SRC/barcodes', [
        'barcodes' => [['gtin' => SOURCINGEP_GTIN, 'pack_level' => 'each']],
    ])->assertOk();

    $this->putJson('/api/v1/integrations/catalog/products/MIC-SRC/barcodes', [
        'barcodes' => [],
    ])->assertOk()
        ->assertJsonPath('data.barcodes', []);
});

it('PUT supplier asigna la referencia de proveedor por SKU', function (): void {
    $this->commands->dispatch(new DraftProduct('Cocina', 'coc-src'));

    $this->putJson('/api/v1/integrations/catalog/products/COC-SRC/supplier', [
        'code' => 'ACME-01',
        'name' => 'Acme S.A.',
    ])->assertOk()
        ->assertJsonPath('data.supplier.code', 'ACME-01')
        ->assertJsonPath('data.supplier.name', 'Acme S.A.');

    $record = ProductRecord::query()->where('canonical_sku', 'COC-SRC')->firstOrFail();
    expect($record->supplier_code)->toBe('ACME-01');
});

it('PUT priority fija la prioridad y rechaza un valor inválido', function (): void {
    $this->commands->dispatch(new DraftProduct('Aspiradora', 'asp-src'));

    $this->putJson('/api/v1/integrations/catalog/products/ASP-SRC/priority', ['priority' => 'hot'])
        ->assertOk()
        ->assertJsonPath('data.priority', 'hot');

    $this->putJson('/api/v1/integrations/catalog/products/ASP-SRC/priority', ['priority' => 'urgent'])
        ->assertStatus(422);
});

it('los PUT de sourcing devuelven 404 si el SKU no existe', function (): void {
    $this->putJson('/api/v1/integrations/catalog/products/NO-EXISTE/barcodes', [
        'barcodes' => [['gtin' => SOURCINGEP_GTIN, 'pack_level' => 'each']],
    ])->assertNotFound()
        ->assertJsonPath('error.code', 'not_found');

    $this->putJson('/api/v1/integrations/catalog/products/NO-EXISTE/supplier', ['code' => 'X'])
        ->assertNotFound();

    $this->putJson('/api/v1/integrations/catalog/products/NO-EXISTE/priority', ['priority' => 'hot'])
        ->assertNotFound();
});
