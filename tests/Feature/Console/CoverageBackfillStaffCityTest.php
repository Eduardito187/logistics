<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use App\Support\Staff\StaffCity;
use Illuminate\Support\Facades\DB;
use Logistics\Network\Infrastructure\Persistence\Eloquent\NodeRecord;

// Cobertura del backfill de ciudad del personal (logistics:staff:backfill-city): completa users.city desde el
// nodo o el vehículo de quien no la tiene. Se cubre la simulación (sin --force no escribe) y la aplicación
// real (--force) sobre una persona con nodo, verificando que su ciudad quede en el departamento del nodo.
//
// El nodo se adjunta por query builder (no por Eloquent) a propósito: el modelo User tiene un hook `saving()`
// que autocompleta la ciudad desde el nodo al guardar, así que crear la persona con `node_id` ya la llenaría
// antes de correr el comando. Insertando el node_id sin eventos, la ciudad queda genuinamente vacía y el
// comando es quien decide escribirla (solo con --force) o no (simulación).

beforeEach(function (): void {
    if (config('database.default') !== 'pgsql') {
        test()->markTestSkipped('Requiere PostgreSQL (base logistics_test).');
    }
});

it('en simulación cuenta pero no escribe la ciudad', function (): void {
    $node = NodeRecord::factory()->create(['department' => 'tarija']);
    $user = User::factory()->create(['city' => null]);
    // Adjuntamos el nodo sin disparar el hook del modelo: la ciudad sigue vacía.
    DB::table('users')->where('id', $user->id)->update(['node_id' => $node->id]);

    expect($this->artisan('logistics:staff:backfill-city')->run())->toBe(0);

    expect($user->fresh()->city)->toBeNull();
});

it('con --force completa la ciudad desde el nodo de la persona', function (): void {
    $node = NodeRecord::factory()->create(['department' => 'oruro']);
    $user = User::factory()->create(['city' => null]);
    $user->assignRole(Role::Tienda);
    DB::table('users')->where('id', $user->id)->update(['node_id' => $node->id]);

    expect($this->artisan('logistics:staff:backfill-city', ['--force' => true])->run())->toBe(0);

    expect($user->fresh()->city)->toBe(StaffCity::code('oruro'));
});
