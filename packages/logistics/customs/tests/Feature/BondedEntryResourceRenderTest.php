<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Logistics\Customs\Infrastructure\Persistence\Eloquent\Model\BondedEntryRecord;
use Logistics\Customs\Presentation\Filament\Resources\BondedEntryResource\Pages\ListBondedEntries;
use Logistics\Customs\Presentation\Filament\Resources\BondedEntryResource\Pages\ViewBondedEntry;

/**
 * Cobertura del Resource de Filament de entradas en depósito transitorio (aduanas). Montar las páginas
 * Livewire ejecuta table()/filters()/recordActions() e infolist() del recurso (donde vive el grueso de
 * Presentation: semáforo de plazo, costo estimado, nombres legibles). Contra PostgreSQL (logistics_test);
 * se marca skip sin PostgreSQL para no romper la suite Unit.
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

it('renderiza el listado vacío de entradas en depósito', function (): void {
    Livewire::test(ListBondedEntries::class)->assertOk();
});

it('renderiza el listado con entradas vencidas, por vencer y nacionalizadas', function (): void {
    BondedEntryRecord::factory()->create([
        'deadline' => now()->subDays(3)->format('Y-m-d'),
        'freight_cents' => 120000,
        'clearance_cents' => 50000,
    ]);
    BondedEntryRecord::factory()->create(['deadline' => now()->addDays(4)->format('Y-m-d')]);
    BondedEntryRecord::factory()->create(['deadline' => now()->addDays(25)->format('Y-m-d')]);
    BondedEntryRecord::factory()->nationalized()->create();

    Livewire::test(ListBondedEntries::class)->assertOk();
});

it('renderiza la ficha de una entrada con líneas y costo estimado', function (): void {
    $record = BondedEntryRecord::factory()->create([
        'freight_cents' => 90000,
        'insurance_cents' => 15000,
        'clearance_cents' => 30000,
        'storage_cents' => 10000,
    ]);

    Livewire::test(ViewBondedEntry::class, ['record' => $record->getKey()])->assertOk();
});
