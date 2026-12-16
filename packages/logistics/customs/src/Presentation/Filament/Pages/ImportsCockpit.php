<?php

declare(strict_types=1);

namespace Logistics\Customs\Presentation\Filament\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Logistics\Customs\Domain\ValueObject\BondedEntryStatus;
use Logistics\Customs\Infrastructure\Persistence\Eloquent\Model\BondedEntryRecord;
use Logistics\Customs\Presentation\Filament\Support\CustomsReadNames;
use Logistics\Customs\Presentation\Filament\Support\ImportCostEstimate;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;

/**
 * Cockpit "Imports" (torre de control de importaciones, grupo Operations, patrón operaciones-primero como
 * InboundBoard/LastMileBoard). NO es un CRUD: es la sala de aduanas.
 *
 * Inteligencia DERIVADA de la proyección de lectura real (`BondedEntryRecord`, el mismo proyector que usa
 * el Resource): KPIs (en depósito, vencidas, por vencer, nacionalizadas, landed cost estimado) y los buckets
 * de semáforo de las entradas EN DEPÓSITO por urgencia del plazo (vencidas → por vencer 7d → 30d → después),
 * cada una con su referencia humana, depósito, proveedor, plazo, días al plazo, nº de líneas y costo
 * estimado. Cada texto visible en inglés (regla 5); comentarios en español (regla 6); CERO UUID a la vista.
 *
 * NOTA (ola de dominio en paralelo): el costeo mostrado es una ESTIMACIÓN de los campos actuales (FOB +
 * gastos de cabecera). Cuando el dominio enriquezca tributos/landed cost oficial por línea, se reemplaza
 * `ImportCostEstimate` por el read model de costeo sin tocar la estructura de este tablero.
 */
final class ImportsCockpit extends Page
{
    use OfficeOnly;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-globe-americas';

    protected static ?int $navigationSort = 44;

    protected string $view = 'filament.pages.imports-cockpit';

    // Tucado: se alcanza desde el hub de sección InboundSupplyHub, no desde el menú global.
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getNavigationGroup(): string
    {
        return __('Move goods');
    }

    public static function getNavigationLabel(): string
    {
        return __('Imports cockpit');
    }

    public function getTitle(): string
    {
        return __('Imports cockpit');
    }

    public function getSubheading(): string
    {
        return __('Bonded entries held in customs, by deadline urgency. Landed cost shown is an estimate.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $today = Carbon::today();

        /** @var list<BondedEntryRecord> $inBond */
        $inBond = BondedEntryRecord::query()
            ->where('status', BondedEntryStatus::InBond->value)
            ->orderBy('deadline')
            ->get()
            ->all();

        return [
            'kpis' => $this->kpis($inBond, $today),
            'buckets' => $this->buckets($inBond, $today),
            'generatedAt' => now(),
        ];
    }

    /**
     * Indicadores de cabecera. El landed cost estimado se agrega POR MONEDA (una importación puede estar en
     * BOB y otra en USD; no se suman monedas distintas).
     *
     * @param  list<BondedEntryRecord>                                                                                           $inBond
     * @return array{in_bond: int, overdue: int, due_soon: int, nationalized: int, estimated_by_currency: array<string, string>}
     */
    private function kpis(array $inBond, Carbon $today): array
    {
        $overdue = 0;
        $dueSoon = 0;
        /** @var array<string, int> $estimatedByCurrency */
        $estimatedByCurrency = [];

        foreach ($inBond as $entry) {
            $days = $this->daysToDeadline($entry, $today);
            if ($days < 0) {
                $overdue++;
            } elseif ($days <= 7) {
                $dueSoon++;
            }

            $currency = (string) $entry->getAttribute('currency');
            $currency = $currency !== '' ? $currency : 'BOB';
            $estimatedByCurrency[$currency] = ($estimatedByCurrency[$currency] ?? 0) + $this->landedCents($entry);
        }

        $estimatedFormatted = [];
        foreach ($estimatedByCurrency as $currency => $cents) {
            $estimatedFormatted[$currency] = ImportCostEstimate::money($cents, $currency);
        }

        return [
            'in_bond' => count($inBond),
            'overdue' => $overdue,
            'due_soon' => $dueSoon,
            'nationalized' => BondedEntryRecord::query()->where('status', BondedEntryStatus::Nationalized->value)->count(),
            'estimated_by_currency' => $estimatedFormatted,
        ];
    }

    /**
     * Buckets de semáforo de las entradas EN DEPÓSITO, en orden de urgencia (lo que requiere acción primero).
     *
     * @param  list<BondedEntryRecord>                                                                              $inBond
     * @return list<array{key: string, label: string, color: string, count: int, rows: list<array<string, mixed>>}>
     */
    private function buckets(array $inBond, Carbon $today): array
    {
        /** @var array<string, list<array<string, mixed>>> $grouped */
        $grouped = ['overdue' => [], 'due_7' => [], 'due_30' => [], 'later' => []];

        foreach ($inBond as $entry) {
            $days = $this->daysToDeadline($entry, $today);
            $key = match (true) {
                $days < 0 => 'overdue',
                $days <= 7 => 'due_7',
                $days <= 30 => 'due_30',
                default => 'later',
            };
            $grouped[$key][] = $this->row($entry, $days);
        }

        /** @var array<string, array{label: string, color: string}> $definitions */
        $definitions = [
            'overdue' => ['label' => __('Overdue'), 'color' => 'danger'],
            'due_7' => ['label' => __('Due within 7 days'), 'color' => 'warning'],
            'due_30' => ['label' => __('Due within 30 days'), 'color' => 'info'],
            'later' => ['label' => __('Later'), 'color' => 'gray'],
        ];

        $buckets = [];
        foreach ($definitions as $key => $definition) {
            $buckets[] = [
                'key' => $key,
                'label' => $definition['label'],
                'color' => $definition['color'],
                'count' => count($grouped[$key]),
                'rows' => $grouped[$key],
            ];
        }

        return $buckets;
    }

    /**
     * Mapea una entrada a su fila legible del tablero. NUNCA expone el UUID: la referencia humana y los
     * nombres de depósito/proveedor resuelven por los helpers cacheados.
     *
     * @return array<string, mixed>
     */
    private function row(BondedEntryRecord $entry, int $days): array
    {
        $lines = $entry->getAttribute('lines');
        $currency = (string) $entry->getAttribute('currency');
        $currency = $currency !== '' ? $currency : 'BOB';

        return [
            'reference' => (string) $entry->getAttribute('reference'),
            'bonded_node' => CustomsReadNames::nodeLabel((string) $entry->getAttribute('bonded_node_id')),
            'supplier' => CustomsReadNames::supplierLabel($entry->getAttribute('supplier_id') !== null ? (string) $entry->getAttribute('supplier_id') : null),
            'deadline' => $this->deadlineString($entry),
            'days_to_deadline' => $days,
            'lines' => is_array($lines) ? count($lines) : 0,
            'estimated' => ImportCostEstimate::money($this->landedCents($entry), $currency),
        ];
    }

    /**
     * Landed cost estimado (centavos) de una entrada, a partir de sus campos actuales.
     */
    private function landedCents(BondedEntryRecord $entry): int
    {
        return ImportCostEstimate::landedCents(
            $entry->getAttribute('lines'),
            (int) $entry->getAttribute('freight_cents'),
            (int) $entry->getAttribute('insurance_cents'),
            (int) $entry->getAttribute('clearance_cents'),
            (int) $entry->getAttribute('storage_cents'),
        );
    }

    /**
     * Días (con signo) desde hoy hasta el plazo del régimen; negativo si ya venció.
     */
    private function daysToDeadline(BondedEntryRecord $entry, Carbon $today): int
    {
        $deadline = $entry->getAttribute('deadline');
        if (!$deadline instanceof Carbon) {
            return 0;
        }

        return (int) $today->copy()->startOfDay()->diffInDays($deadline->copy()->startOfDay(), false);
    }

    private function deadlineString(BondedEntryRecord $entry): string
    {
        $deadline = $entry->getAttribute('deadline');

        return $deadline instanceof Carbon ? $deadline->format('Y-m-d') : '';
    }
}
