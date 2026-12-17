<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Logistics\Treasury\Infrastructure\Persistence\Eloquent\Model\CashSessionRecord;
use Logistics\Treasury\Presentation\Filament\Resources\CashSessionResource\Pages\ListCashSessions;
use Logistics\Treasury\Presentation\Filament\Resources\CashSessionResource\Pages\ViewCashSession;

/**
 * Cobertura de la capa de presentación Filament del contexto Treasury (caja/COD): montar cada página
 * Livewire ejecuta las definiciones de table()/infolist() y los formatters (actor legible, montos,
 * diferencia, estado). Las vistas usan registros reales de la fábrica del contexto, incluida una sesión ya
 * conciliada para cubrir las ramas de "declarado/diferencia".
 *
 * Corre contra logistics_test (RefreshDatabase); se marca skip sin PostgreSQL.
 */
beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);
    $this->withoutVite();
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('renderiza el listado de sesiones de caja con cajas abiertas y conciliadas', function (): void {
    CashSessionRecord::factory()->create(['actor_id' => '501']);
    CashSessionRecord::factory()->reconciled()->create(['actor_id' => '502']);

    Livewire::test(ListCashSessions::class)->assertOk();
});

it('renderiza el detalle de una sesión de caja abierta', function (): void {
    $record = CashSessionRecord::factory()->create();

    Livewire::test(ViewCashSession::class, ['record' => $record->getKey()])->assertOk();
});

it('renderiza el detalle de una sesión de caja conciliada (declarado y diferencia)', function (): void {
    $record = CashSessionRecord::factory()->reconciled()->create();

    Livewire::test(ViewCashSession::class, ['record' => $record->getKey()])->assertOk();
});

it('resuelve el nombre legible del actor cuando el cobrador es un usuario real', function (): void {
    $cobrador = User::factory()->create(['name' => 'Juana Cobradora']);
    CashSessionRecord::factory()->create(['actor_id' => (string) $cobrador->getKey()]);

    Livewire::test(ListCashSessions::class)
        ->assertOk()
        ->assertSee('Juana Cobradora');
});

it('ofrece la acción de conciliar en una caja abierta y la oculta en una conciliada', function (): void {
    // El formulario de la acción no es driveable en test; el efecto de conciliar ya lo cubren el
    // controller HTTP y TreasuryFlowTest. Acá se ejercita la visibilidad server-side de la acción.
    $abierta = CashSessionRecord::factory()->create();
    $conciliada = CashSessionRecord::factory()->reconciled()->create();

    Livewire::test(ListCashSessions::class)
        ->assertOk()
        ->assertTableActionVisible('reconcile', $abierta->getKey())
        ->assertTableActionHidden('reconcile', $conciliada->getKey());
});
