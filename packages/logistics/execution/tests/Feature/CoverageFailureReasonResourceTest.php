<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Logistics\Execution\Domain\ValueObject\FailureResolution;
use Logistics\Execution\Infrastructure\Persistence\Eloquent\FailureReasonRecord;
use Logistics\Execution\Presentation\Filament\Resources\FailureReasonResource\Pages\CreateFailureReason;
use Logistics\Execution\Presentation\Filament\Resources\FailureReasonResource\Pages\EditFailureReason;
use Logistics\Execution\Presentation\Filament\Resources\FailureReasonResource\Pages\ListFailureReasons;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Cobertura de render del admin Filament del catálogo de motivos de entrega fallida: montar cada página
 * Livewire ejecuta table()/form()/schema() del Resource (columnas, selects de resolución, toggles). No caza
 * bugs: ejercita el código real de presentación con datos sembrados.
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

/**
 * Crea un motivo del catálogo con sus resoluciones permitidas, para ejercitar la columna de resoluciones.
 */
function coverageFailureReason(string $code, bool $active = true): FailureReasonRecord
{
    return FailureReasonRecord::query()->create([
        'id' => Uuid::generate()->value,
        'code' => $code,
        'label' => ucfirst(strtolower(str_replace('_', ' ', $code))),
        'active' => $active,
        'requires_photo' => true,
        'requires_note' => true,
        'note_label' => 'Detalle',
        'sort_order' => 1,
        'allowed_resolutions' => [FailureResolution::RetryToday->value, FailureResolution::Rescheduled->value],
        'default_resolution' => FailureResolution::RetryToday->value,
    ]);
}

it('renderiza el listado de motivos de entrega fallida con filas de varios estados', function (): void {
    coverageFailureReason('CUSTOMER_ABSENT');
    coverageFailureReason('WRONG_ADDRESS', active: false);

    Livewire::test(ListFailureReasons::class)->assertOk();
});

it('renderiza el formulario de alta de un motivo', function (): void {
    Livewire::test(CreateFailureReason::class)->assertOk();
});

it('renderiza el formulario de edicion de un motivo', function (): void {
    $reason = coverageFailureReason('REJECTED');

    Livewire::test(EditFailureReason::class, ['record' => $reason->getKey()])->assertOk();
});
