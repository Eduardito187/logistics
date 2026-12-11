<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Logistics\Customs\Infrastructure\Persistence\Eloquent\Model\BondedEntryRecord;
use Logistics\Customs\Presentation\Filament\Pages\ImportsCockpit;

/**
 * Cobertura del cockpit de importaciones (Page de Filament). Montarlo deriva los KPIs y los buckets de
 * semáforo desde la proyección de lectura real (BondedEntryRecord) y, al renderizar, arma cada fila legible
 * (referencia, depósito, proveedor, plazo, costo estimado; nunca UUID). Contra PostgreSQL (logistics_test);
 * skip sin PostgreSQL para no romper la suite Unit.
 */
beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('renderiza el cockpit vacío', function (): void {
    Livewire::test(ImportsCockpit::class)->assertOk();
});

it('renderiza el cockpit con entradas en todos los buckets de plazo', function (): void {
    // Vencida.
    BondedEntryRecord::factory()->create([
        'deadline' => now()->subDays(2)->format('Y-m-d'),
        'currency' => 'USD',
        'freight_cents' => 200000,
    ]);
    // Por vencer (<= 7 días).
    BondedEntryRecord::factory()->create(['deadline' => now()->addDays(3)->format('Y-m-d')]);
    // Por vencer (<= 30 días).
    BondedEntryRecord::factory()->create(['deadline' => now()->addDays(20)->format('Y-m-d')]);
    // Más adelante.
    BondedEntryRecord::factory()->create(['deadline' => now()->addDays(90)->format('Y-m-d')]);
    // Nacionalizada: cuenta en el KPI, no en los buckets.
    BondedEntryRecord::factory()->nationalized()->create();

    Livewire::test(ImportsCockpit::class)->assertOk();
});
