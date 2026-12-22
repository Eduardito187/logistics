<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Concerns\TuckedUnderHub;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Logistics\Planning\Application\Command\GenerateDailyPlan\GenerateDailyPlan;
use Logistics\Planning\Application\Command\PublishPlan\PublishPlan;
use Logistics\Planning\Application\Query\GetDailyPlanRun\GetDailyPlanRun;
use Logistics\Planning\Application\ReadModel\AutoPlanRunView;
use Logistics\Planning\Domain\ValueObject\PlanStatus;
use Logistics\Planning\Domain\ValueObject\PlanStrategy;
use Logistics\Planning\Infrastructure\Persistence\Eloquent\PlanRecord;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Presentation\Filament\Concerns\ResolvesUserRoles;
use Logistics\Shared\Presentation\Filament\Concerns\ScopesToUserCity;
use Throwable;

/**
 * Asistente guiado («Modo simple», Fase 3) para la tarea PLANIFICAR LA RUTA DEL DÍA, pensado para quien
 * jamás tocó una computadora: UNA decisión por pantalla, botones grandes y lenguaje llano, sin jerga ni
 * UUIDs. Reemplaza el flujo experto de PlanResource (elegir camión, pedidos, modo, reordenar) por tres
 * pasos simples: elegir el día, armar la ruta con un botón, y revisar y publicar.
 *
 * Es solo presentación: cada acción despacha un Command/Query del contexto Planning por los buses
 * (Presentation → Application, nunca Infrastructure ni Domain directo). La LECTURA del resumen del día es
 * tolerante (Schema::hasTable + try/catch) y muestra datos humanos (camiones, paradas), nunca el UUID del
 * plan. Fuera del menú: se llega por tarjeta del Modo simple o por su URL directa.
 */
final class PlanGuide extends Page
{
    use ResolvesUserRoles;
    use ScopesToUserCity;
    use TuckedUnderHub;

    // Paso actual del asistente (1 elegir día, 2 armar la ruta, 3 revisar y publicar, 4 listo).
    public int $step = 1;

    // Día que se planifica, en formato 'Y-m-d'. Se inicializa a hoy en mount().
    public string $day = '';

    protected string $view = 'filament.pages.plan-guide';

    /**
     * URL directa del asistente. Fuera del menú: se entra por la tarjeta del Modo simple o por este path.
     */
    protected static string $routePath = '/plan-guide';

    /**
     * Oficina de planificación: administrador, supervisor y planificador. Mismo gating que PlanResource /
     * LastMileBoard, replicado con el trait de roles para no acoplar la capa de aplicación.
     */
    public static function canAccess(): bool
    {
        return self::authUserHasAnyRoleValue('admin', 'supervisor', 'planificador');
    }

    // Asistente dedicado: no aparece en la navegación (se llega por tarjeta o URL directa).
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public function getTitle(): string
    {
        return __('Plan the day — step by step');
    }

    // El propio asistente hace de encabezado: se suprime el header por defecto de la página.
    public function getHeading(): string
    {
        return '';
    }

    public function mount(): void
    {
        // Día por defecto: hoy. El usuario solo confirma o cambia la fecha en el paso 1.
        $this->day = now()->format('Y-m-d');
    }

    // ---------------------------------------------------------------------------------------------
    // Navegación entre pasos (una decisión por pantalla).
    // ---------------------------------------------------------------------------------------------

    public function nextStep(): void
    {
        if ($this->step < 4) {
            $this->step++;
        }
    }

    public function previousStep(): void
    {
        if ($this->step > 1) {
            $this->step--;
        }
    }

    public function restart(): void
    {
        $this->step = 1;
        $this->day = now()->format('Y-m-d');
    }

    // ---------------------------------------------------------------------------------------------
    // Acciones (CQRS): cada botón grande despacha un Command por el CommandBus.
    // ---------------------------------------------------------------------------------------------

    /**
     * Paso 2: arma la ruta del día con un solo botón (comando GenerateDailyPlan). El modo se fija a
     * «optimización» (cercanía + capacidad): el usuario no elige estrategia, es la opción sensata por
     * defecto. El cálculo pesado corre en segundo plano; tras dispararlo se avanza a revisar y publicar.
     */
    public function generatePlan(): void
    {
        try {
            /** @var CommandBus $bus */
            $bus = app(CommandBus::class);
            $bus->dispatch(new GenerateDailyPlan(
                planDate: $this->day,
                strategy: PlanStrategy::Optimization->value,
            ));
        } catch (Throwable $e) {
            Notification::make()
                ->title(__('Could not build the route'))
                ->body($e->getMessage())
                ->danger()
                ->send();

            return;
        }

        Notification::make()
            ->title(__('Building the route'))
            ->body(__('We are preparing the day. This takes a moment.'))
            ->success()
            ->send();

        $this->step = 3;
    }

    /**
     * Paso 3: publica la ruta del día. El auto-planificador arma un plan por camión; aquí se publica cada
     * plan del día que todavía no esté publicado (comando PublishPlan por plan). Tolerante: si un plan no
     * se puede publicar, se omite y se sigue con el resto. Al terminar se pasa a la pantalla de «listo».
     */
    public function publishPlan(): void
    {
        $planIds = $this->publishablePlanIds();

        if ($planIds === []) {
            Notification::make()
                ->title(__('Nothing to publish yet'))
                ->body(__('There is no route ready for this day. Build the route first, or try again in a moment.'))
                ->warning()
                ->send();

            return;
        }

        /** @var CommandBus $bus */
        $bus = app(CommandBus::class);
        $published = 0;
        foreach ($planIds as $planId) {
            try {
                $bus->dispatch(new PublishPlan(planId: $planId));
                $published++;
            } catch (Throwable) {
                // Un plan que no se puede publicar no detiene al resto; se cuenta solo lo publicado.
                continue;
            }
        }

        if ($published === 0) {
            Notification::make()
                ->title(__('Could not publish the route'))
                ->body(__('Please try again in a moment.'))
                ->danger()
                ->send();

            return;
        }

        Notification::make()
            ->title(__('Route published'))
            ->body(__('The drivers can now see their deliveries for the day.'))
            ->success()
            ->send();

        $this->step = 4;
    }

    // ---------------------------------------------------------------------------------------------
    // Lectura (solo presentación): resumen humano del día, tolerante a tablas ausentes.
    // ---------------------------------------------------------------------------------------------

    /**
     * Día del plan en texto llano para la pantalla (p. ej. «Monday, December 15»). Cae al 'Y-m-d' crudo si
     * no se puede interpretar.
     */
    public function dayLabel(): string
    {
        try {
            return Carbon::parse($this->day)->translatedFormat('l, F j');
        } catch (Throwable) {
            return $this->day;
        }
    }

    /**
     * Ciudad a la que está acotado el usuario (planificador por departamento), en texto legible, o null si
     * no tiene restricción (administrador / supervisor). Alimenta el aviso del paso 1.
     */
    public function cityLabel(): ?string
    {
        $scope = self::userCityScope();
        if ($scope === null || $scope === '') {
            return null;
        }

        // Código de departamento ('la_paz') a texto legible ('La Paz').
        return ucwords(str_replace('_', ' ', $scope));
    }

    /**
     * Resumen humano de la ruta del día para el paso 3: cantidad de camiones y de paradas, si hay algo
     * publicable, y el estado de la corrida del auto-planificador (encolada / lista). Nunca UUIDs.
     *
     * @return array{trucks: int, stops: int, publishable: int, status: string}
     */
    public function summary(): array
    {
        $empty = ['trucks' => 0, 'stops' => 0, 'publishable' => 0, 'status' => 'pending'];

        if (!Schema::hasTable('planning_plans')) {
            return $empty;
        }

        try {
            $query = PlanRecord::query()->withCount('stops')->where('plan_date', $this->day);
            // Alcance por ciudad: un planificador acotado solo cuenta los viajes de su ciudad.
            self::scopeTripsToUserCity($query, 'planning_plans.id', 'planning_plans.vehicle_id', 'planning_plan_stops', 'plan_id');
            $records = $query->get();
        } catch (Throwable) {
            return $empty;
        }

        $trucks = $records->count();
        $stops = 0;
        $publishable = 0;
        foreach ($records as $record) {
            $stops += (int) $record->getAttribute('stops_count');
            if ((string) $record->getAttribute('status') !== PlanStatus::Published->value) {
                $publishable++;
            }
        }

        return [
            'trucks' => $trucks,
            'stops' => $stops,
            'publishable' => $publishable,
            'status' => $this->runStatus(),
        ];
    }

    /**
     * Estado de la última corrida del auto-planificador para el día ('completed', 'queued', 'pending', …),
     * leído por la Query del contexto. Tolerante: ante cualquier problema devuelve 'pending'.
     */
    private function runStatus(): string
    {
        try {
            /** @var QueryBus $bus */
            $bus = app(QueryBus::class);
            /** @var AutoPlanRunView|null $run */
            $run = $bus->ask(new GetDailyPlanRun($this->day, PlanStrategy::Optimization->value));

            return $run instanceof AutoPlanRunView ? $run->status : 'pending';
        } catch (Throwable) {
            return 'pending';
        }
    }

    /**
     * Ids de los planes del día que todavía no están publicados (los que publicará el paso 3). Solo
     * lectura tolerante; devuelve una lista vacía si no hay tabla o algo falla.
     *
     * @return list<string>
     */
    private function publishablePlanIds(): array
    {
        if (!Schema::hasTable('planning_plans')) {
            return [];
        }

        try {
            $query = PlanRecord::query()
                ->where('plan_date', $this->day)
                ->where('status', '!=', PlanStatus::Published->value);
            self::scopeTripsToUserCity($query, 'planning_plans.id', 'planning_plans.vehicle_id', 'planning_plan_stops', 'plan_id');

            return array_values($query->get()
                ->map(static fn (PlanRecord $record): string => (string) $record->getKey())
                ->all());
        } catch (Throwable) {
            return [];
        }
    }
}
