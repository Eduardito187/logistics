<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Logistics\Fleet\Application\Command\DefineChecklistTemplate\DefineChecklistTemplate;
use Logistics\Fleet\Database\Factories\VehicleFactory;
use Logistics\Fleet\Infrastructure\Persistence\Eloquent\Model\ChecklistTemplateModel;
use Logistics\Fleet\Infrastructure\Persistence\Eloquent\Model\VehicleFitnessLogModel;
use Logistics\Fleet\Presentation\Filament\Resources\ChecklistTemplateResource\Pages\CreateChecklistTemplate;
use Logistics\Fleet\Presentation\Filament\Resources\ChecklistTemplateResource\Pages\EditChecklistTemplate;
use Logistics\Fleet\Presentation\Filament\Resources\ChecklistTemplateResource\Pages\ListChecklistTemplates;
use Logistics\Fleet\Presentation\Filament\Resources\VehicleFitnessLogResource\Pages\ListVehicleFitnessLog;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Cobertura de render de las dos Resources de Filament de fleet que estaban en 0%: plantillas del checklist
 * pre-salida (List/Create/Edit) y la bitácora de aptitud de vehículos (List, solo lectura). Montar cada
 * página Livewire ejecuta las definiciones de table()/form()/schema() del recurso. No busca cazar bugs.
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
 * Define una plantilla del checklist y devuelve su fila Eloquent (para las páginas de detalle).
 */
function sembrarPlantillaChecklist(): ChecklistTemplateModel
{
    app(CommandBus::class)->dispatch(new DefineChecklistTemplate(
        name: 'Plantilla cobertura '.uniqid(),
        items: [
            ['key' => 'engine', 'label' => 'Motor', 'category' => 'mechanical', 'criticality' => 'critical'],
            ['key' => 'brakes', 'label' => 'Frenos', 'category' => 'safety', 'criticality' => 'critical', 'requires_photo' => true],
            ['key' => 'tires', 'label' => 'Llantas', 'category' => 'tires', 'criticality' => 'major'],
        ],
    ));

    return ChecklistTemplateModel::query()->latest('created_at')->firstOrFail();
}

// --- ChecklistTemplate -----------------------------------------------------------------------------

it('renderiza el listado de plantillas del checklist con un registro sembrado', function (): void {
    sembrarPlantillaChecklist();

    Livewire::test(ListChecklistTemplates::class)->assertOk();
});

it('renderiza el create de plantilla del checklist', function (): void {
    Livewire::test(CreateChecklistTemplate::class)->assertOk();
});

it('renderiza el edit de una plantilla del checklist sembrada', function (): void {
    $template = sembrarPlantillaChecklist();

    Livewire::test(EditChecklistTemplate::class, ['record' => $template->getKey()])->assertOk();
});

// --- VehicleFitnessLog -----------------------------------------------------------------------------

it('renderiza la bitácora de aptitud de vehículos con una entrada sembrada', function (): void {
    $vehicle = VehicleFactory::new()->create();

    VehicleFitnessLogModel::query()->create([
        'id' => Uuid::generate()->value,
        'vehicle_id' => (string) $vehicle->getKey(),
        'action' => 'marked_unfit',
        'occurred_at' => '2026-11-12 08:00:00',
        'reason' => 'Falla crítica de frenos',
        'failed_items' => ['brakes'],
        'inspection_id' => Uuid::generate()->value,
        'actor_id' => Uuid::generate()->value,
        'actor_label' => 'Supervisor Test',
    ]);

    Livewire::test(ListVehicleFitnessLog::class)->assertOk();
});
