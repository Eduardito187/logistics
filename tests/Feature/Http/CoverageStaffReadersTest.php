<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use App\Support\Staff\StaffAudienceResolver;
use App\Support\Staff\StaffCity;
use App\Support\Staff\StaffDirectory;
use Illuminate\Support\Str;
use Logistics\Network\Infrastructure\Persistence\Eloquent\NodeRecord;

// Cobertura de los lectores de personal del host: ciudad por nodo, resolución de audiencia interna y la
// ficha de directorio. Tocan la base (users, user_roles, network_nodes), por eso van como Feature. Se cubre
// el camino sin datos (defaults tolerantes) y con un mínimo sembrado para recorrer las ramas con resultados.

beforeEach(function (): void {
    if (config('database.default') !== 'pgsql') {
        test()->markTestSkipped('Requiere PostgreSQL (base logistics_test).');
    }
});

// ── StaffCity::ofNode ──────────────────────────────────────────────────────────
it('la ciudad por nodo es null sin nodo, vacío o inexistente', function (): void {
    expect(StaffCity::ofNode(null))->toBeNull()
        ->and(StaffCity::ofNode(''))->toBeNull()
        ->and(StaffCity::ofNode(Str::uuid7()->toString()))->toBeNull();
});

it('la ciudad por nodo es el departamento del nodo cuando existe', function (): void {
    $node = NodeRecord::factory()->create(['department' => 'santa_cruz']);

    expect(StaffCity::ofNode($node->id))->toBe('santa_cruz');
});

// ── StaffAudienceResolver ────────────────────────────────────────────────────────
it('la audiencia sin criterio devuelve null', function (): void {
    expect(app(StaffAudienceResolver::class)->resolve([]))->toBeNull()
        ->and(app(StaffAudienceResolver::class)->resolve(['role' => '', 'node_id' => '', 'user_ids' => []]))->toBeNull();
});

it('la audiencia por rol resuelve a los usuarios con ese rol', function (): void {
    $chofer = User::factory()->create();
    $chofer->assignRole(Role::Chofer);
    User::factory()->create()->assignRole(Role::Preparador);

    $ids = app(StaffAudienceResolver::class)->resolve(['role' => Role::Chofer->value]);

    expect($ids)->toContain($chofer->id)
        ->and($ids)->toHaveCount(1);
});

it('la audiencia por nodo y por ids puntuales suma destinatarios', function (): void {
    $node = NodeRecord::factory()->create();
    $enNodo = User::factory()->create(['node_id' => $node->id]);
    $suelto = User::factory()->create(['node_id' => null]);

    $byNode = app(StaffAudienceResolver::class)->resolve(['node_id' => $node->id]);
    expect($byNode)->toContain($enNodo->id);

    $byIds = app(StaffAudienceResolver::class)->resolve(['user_ids' => [$suelto->id]]);
    expect($byIds)->toContain($suelto->id);
});

it('la audiencia por rol y nodo exige cumplir ambos', function (): void {
    $node = NodeRecord::factory()->create();
    $ok = User::factory()->create(['node_id' => $node->id]);
    $ok->assignRole(Role::Tienda);
    // Mismo rol pero otro nodo: no debe entrar.
    User::factory()->create(['node_id' => null])->assignRole(Role::Tienda);

    $ids = app(StaffAudienceResolver::class)->resolve([
        'role' => Role::Tienda->value,
        'node_id' => $node->id,
    ]);

    expect($ids)->toBe([$ok->id]);
});

// ── StaffDirectory ───────────────────────────────────────────────────────────────
it('el directorio lista, filtra y arma la ficha del personal', function (): void {
    $directory = app(StaffDirectory::class);

    // Sin personal que matchee: página vacía con total 0.
    $empty = $directory->list('zzz-no-existe', null, null, false, 20, 0);
    expect($empty['items'])->toBe([])
        ->and($empty['total'])->toBe(0);

    $user = User::factory()->create(['name' => 'Juana Testigo']);
    $user->assignRole(Role::Supervisor);

    $listed = $directory->list('Juana', null, null, false, 20, 0);
    expect($listed['total'])->toBeGreaterThanOrEqual(1);

    $profile = $directory->profile($user->id);
    expect($profile)->toBeArray();

    // Una persona que no existe no tiene ficha.
    expect($directory->profile(0))->toBeNull();

    // Bloques opcionales de la ficha: tolerantes y paginados.
    expect($directory->documents($user->id, 10, 0))->toBeArray()
        ->and($directory->activity($user->id, null, null, null, 10, 0))->toBeArray()
        ->and($directory->photos($user->id, 10, 0))->toBeArray();
});
