<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Filament\Pages\Warehouse3DTwin;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

/**
 * Cobertura del visor 3D del almacén (OLA VI, F11.4), una Page app-level del grupo Network. Verifica los
 * caminos TOLERANTES de los métodos públicos (shape correcto sin tocar la base) y, cuando hay PostgreSQL
 * (logistics_test), que la página MONTA con getViewData sobre un nodo sin layout sin explotar.
 */
it('devuelve un layout vacío con el shape correcto para un nodo vacío', function (): void {
    $page = new Warehouse3DTwin;

    $layout = $page->layout('');

    expect($layout)->toHaveKeys(['node_id', 'envelope', 'bins'])
        ->and($layout['envelope'])->toBeNull()
        ->and($layout['bins'])->toBe([]);
});

it('no busca ubicaciones sin SKU o sin nodo', function (): void {
    $page = new Warehouse3DTwin;

    expect($page->locateSku('node-1', ''))->toBe([])
        ->and($page->locateSku('', 'SKU-1'))->toBe([]);
});

it('no arma la capa de color ni busca sin nodo/consulta (GW-002/012)', function (): void {
    $page = new Warehouse3DTwin;

    // Salud por bin: mapa vacío sin nodo; array tolerante con un nodo cualquiera.
    expect($page->binMetrics(''))->toBe([])
        ->and($page->binMetrics('   '))->toBe([])
        ->and($page->binMetrics('00000000-0000-0000-0000-000000000000'))->toBeArray();

    // Buscador con posición: lista vacía sin consulta o sin nodo.
    expect($page->searchLocations('node-1', ''))->toBe([])
        ->and($page->searchLocations('', 'SKU-1'))->toBe([]);
});

it('devuelve anotaciones vacías sin nodo (GW-011)', function (): void {
    $page = new Warehouse3DTwin;

    expect($page->binAnnotations(''))->toBe([])
        ->and($page->binAnnotations('   '))->toBe([]);
});

it('no guarda, resuelve ni borra anotaciones sin acceso ni nodo (GW-011)', function (): void {
    $page = new Warehouse3DTwin;

    // Sin sesión de oficina ni nodo seleccionado: cada acción degrada a la lista (vacía) sin tocar la base.
    expect($page->saveBinAnnotation(['location_id' => 'loc-1', 'body' => 'check discrepancy']))->toBe([])
        ->and($page->resolveBinAnnotation('any-id'))->toBe([])
        ->and($page->deleteBinAnnotation(''))->toBe([]);
});

it('renderiza la página con un nodo sin layout (tolerante)', function (): void {
    Filament::setCurrentPanel('admin');
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);

    Livewire::test(Warehouse3DTwin::class)->assertOk();
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);
