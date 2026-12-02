<?php

declare(strict_types=1);

namespace App\Support\Cockpit;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Logistics\FleetOps\Application\Query\GetCarrierCostBreakdown\GetCarrierCostBreakdown;
use Logistics\FleetOps\Application\Query\GetVehicleCostBreakdown\GetVehicleCostBreakdown;
use Logistics\FleetOps\Application\Query\ListDepartures\ListDepartures;
use Logistics\FleetOps\Application\ReadModel\CarrierCostBreakdownView;
use Logistics\FleetOps\Application\ReadModel\DepartureView;
use Logistics\FleetOps\Application\ReadModel\VehicleCostBreakdownView;
use Logistics\FleetOps\Presentation\Filament\Support\VehiclePlates;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Application\ReadModel\Page;
use Throwable;

/**
 * Compositor de LECTURA del cockpit de GESTIÓN DE TRANSPORTE (TMS — ROADMAP 3.4): junta en UNA sola vista
 * el transporte de flota PROPIA y el TERCERIZADO, con sus viajes (tracks), su estado y su costo del período,
 * más los totales combinados. NO es un contexto nuevo: CONSOLIDA lo que ya existe sin reconstruirlo.
 *
 * Qué REUSA (nada de SQL de costos nuevo):
 *   - Flota propia: `GetVehicleCostBreakdown` (fleetops) → combustible + mantenimiento + gastos = TCO y km de
 *     telemetría para el costo por km; `ListDepartures` (fleetops) → viajes/salidas del período (tracks).
 *   - Tercero: `GetCarrierCostBreakdown` (fleetops, que ya lee las liquidaciones de carriers EN LOTE) → lo
 *     liquidado a transportistas en el período. Los viajes tercerizados (tracks) salen de `carrier_trips`
 *     con una lectura cruzada READ-ONLY (no existe un query de listado de viajes; es una proyección de
 *     presentación, tolerante, como en SettlementsBoard).
 *
 * SOLO lectura y tolerante: cada fuente en su try/catch; si un contexto/tabla no está presente, su sección
 * degrada a 0/vacío sin romper la página. Sin UUID hacia afuera: el vehículo sale por su placa (VehiclePlates)
 * y el transportista por su nombre. Dinero en centavos; el formateo a texto se hace aquí (nunca float suelto).
 */
final class TransportBoard
{
    /** Cuántos viajes recientes (tracks) se listan por frente. */
    private const TRACKS_LIMIT = 12;

    public function __construct(
        private readonly QueryBus $queryBus,
    ) {}

    /**
     * Todo lo que el cockpit de transporte necesita para un período de `$days` días (hasta hoy), en
     * primitivos y tolerante.
     *
     * @return array{period: array{days: int, from: string, to: string}, own: array<string, mixed>, carrier: array<string, mixed>, totals: array<string, mixed>}
     */
    public function overview(int $days): array
    {
        $days = max(1, $days);
        $to = new DateTimeImmutable('today');
        $from = $to->modify('-'.($days - 1).' days');
        $fromIso = $from->format('Y-m-d');
        $toIso = $to->format('Y-m-d');

        $own = $this->own($fromIso, $toIso);
        $carrier = $this->carrier($fromIso, $toIso);

        $currency = $own['currency'] !== '' ? $own['currency'] : $carrier['currency'];

        return [
            'period' => ['days' => $days, 'from' => $fromIso, 'to' => $toIso],
            'own' => $own,
            'carrier' => $carrier,
            'totals' => $this->totals(
                $own['cost_cents'],
                $carrier['cost_cents'],
                $own['trips'] + $carrier['trips'],
                $currency,
            ),
        ];
    }

    /**
     * Frente FLOTA PROPIA: costo (TCO) del período por el desglose de fleetops, km y costo por km
     * agregados, conteo de viajes y la lista de viajes recientes (tracks) con la placa del vehículo.
     *
     * @return array{trips: int, cost_cents: int, cost_label: string, fuel_cents: int, maintenance_cents: int, expenses_cents: int, kilometers: int, cost_per_km_label: string, currency: string, tracks: list<array<string, mixed>>}
     */
    private function own(string $from, string $to): array
    {
        $currency = 'BOB';
        $costCents = 0;
        $fuelCents = 0;
        $maintenanceCents = 0;
        $expensesCents = 0;
        $kilometers = 0;

        try {
            $view = $this->queryBus->ask(new GetVehicleCostBreakdown($from, $to));
            if ($view instanceof VehicleCostBreakdownView) {
                $currency = $view->currency;
                $costCents = $view->totalCents;
                foreach ($view->lines as $line) {
                    $fuelCents += $line->fuelCents;
                    $maintenanceCents += $line->maintenanceCents;
                    $expensesCents += $line->expensesCents;
                    $kilometers += $line->kilometers;
                }
            }
        } catch (Throwable) {
            // Fleetops ausente en este entorno: el frente propio queda en ceros sin romper el cockpit.
        }

        $costPerKmCents = $kilometers > 0 ? (int) round($costCents / $kilometers) : null;

        return [
            'trips' => $this->ownTripCount($from, $to),
            'cost_cents' => $costCents,
            'cost_label' => $this->money($costCents, $currency),
            'fuel_cents' => $fuelCents,
            'maintenance_cents' => $maintenanceCents,
            'expenses_cents' => $expensesCents,
            'kilometers' => $kilometers,
            'cost_per_km_label' => $costPerKmCents === null ? '—' : $this->money($costPerKmCents, $currency),
            'currency' => $currency,
            'tracks' => $this->ownTracks($from, $to),
        ];
    }

    /** Conteo de viajes/salidas de flota propia del período (reusa la paginación del listado de fleetops). */
    private function ownTripCount(string $from, string $to): int
    {
        try {
            $page = $this->queryBus->ask(new ListDepartures(
                from: $from.'T00:00:00',
                to: $to.'T23:59:59',
                limit: 1,
            ));

            return $page instanceof Page ? $page->total : 0;
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * Tracks de flota propia: viajes/salidas recientes del período con placa, destino, estado y km.
     *
     * @return list<array{title: string, subtitle: string, status: string, status_label: string, tone: string, metric: string}>
     */
    private function ownTracks(string $from, string $to): array
    {
        try {
            $page = $this->queryBus->ask(new ListDepartures(
                from: $from.'T00:00:00',
                to: $to.'T23:59:59',
                limit: self::TRACKS_LIMIT,
            ));
        } catch (Throwable) {
            return [];
        }

        $items = $page instanceof Page ? $page->items : [];

        $tracks = [];
        foreach ($items as $departure) {
            if (!$departure instanceof DepartureView) {
                continue;
            }

            $plate = VehiclePlates::label($departure->vehicleId) ?? '—';
            $km = $departure->kmTraveled;

            $tracks[] = [
                'title' => $plate,
                'subtitle' => $departure->destination ?? '—',
                'status' => $departure->status,
                'status_label' => $this->ownStatusLabel($departure->status),
                'tone' => $this->ownStatusTone($departure->status),
                'metric' => $km !== null ? number_format($km).' km' : '—',
            ];
        }

        return $tracks;
    }

    /**
     * Frente TERCERIZADO: costo liquidado del período por el desglose de fleetops (que lee las
     * liquidaciones de carriers), conteo de viajes tercerizados y los viajes recientes (tracks).
     *
     * @return array{trips: int, cost_cents: int, cost_label: string, settlements: int, carriers: int, currency: string, tracks: list<array<string, mixed>>}
     */
    private function carrier(string $from, string $to): array
    {
        $currency = 'BOB';
        $costCents = 0;
        $settlements = 0;
        $carriers = 0;

        try {
            $view = $this->queryBus->ask(new GetCarrierCostBreakdown($from, $to));
            if ($view instanceof CarrierCostBreakdownView) {
                $currency = $view->currency;
                $costCents = $view->totalCents;
                $carriers = count($view->lines);
                foreach ($view->lines as $line) {
                    $settlements += $line->settlements;
                }
            }
        } catch (Throwable) {
            // Carriers/fleetops ausente: el frente tercero queda en ceros sin romper el cockpit.
        }

        return [
            'trips' => $this->carrierTripCount($from, $to),
            'cost_cents' => $costCents,
            'cost_label' => $this->money($costCents, $currency),
            'settlements' => $settlements,
            'carriers' => $carriers,
            'currency' => $currency,
            'tracks' => $this->carrierTracks($from, $to),
        ];
    }

    /** Conteo de viajes tercerizados del período (por fecha programada), tolerante. */
    private function carrierTripCount(string $from, string $to): int
    {
        try {
            return DB::table('carrier_trips')
                ->whereBetween('scheduled_at', [$from.' 00:00:00', $to.' 23:59:59'])
                ->count();
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * Tracks tercerizados: viajes recientes de `carrier_trips` del período, con el nombre del
     * transportista (join read-only a `carriers`), el corredor, el estado y el nº de envíos.
     *
     * @return list<array{title: string, subtitle: string, status: string, status_label: string, tone: string, metric: string}>
     */
    private function carrierTracks(string $from, string $to): array
    {
        try {
            /** @var list<\stdClass> $rows */
            $rows = DB::table('carrier_trips as t')
                ->leftJoin('carriers as c', 'c.id', '=', 't.carrier_id')
                ->whereBetween('t.scheduled_at', [$from.' 00:00:00', $to.' 23:59:59'])
                ->orderByDesc('t.scheduled_at')
                ->limit(self::TRACKS_LIMIT)
                ->select([
                    't.corridor_from',
                    't.corridor_to',
                    't.status',
                    'c.name as carrier_name',
                ])
                // Los envíos de un viaje viven en `carrier_trip_shipments` (no hay columna en carrier_trips):
                // se cuentan con una subconsulta correlacionada.
                ->selectSub(
                    DB::table('carrier_trip_shipments')->whereColumn('trip_id', 't.id')->selectRaw('count(*)'),
                    'shipments_count',
                )
                ->get()
                ->all();
        } catch (Throwable) {
            return [];
        }

        $tracks = [];
        foreach ($rows as $row) {
            $status = (string) $row->status;
            $shipments = $row->shipments_count !== null ? (int) $row->shipments_count : 0;

            $tracks[] = [
                'title' => $this->str($row->carrier_name) ?? '—',
                'subtitle' => trim(($this->str($row->corridor_from) ?? '—').' → '.($this->str($row->corridor_to) ?? '—')),
                'status' => $status,
                'status_label' => $this->carrierStatusLabel($status),
                'tone' => $this->carrierStatusTone($status),
                'metric' => $shipments.' '.($shipments === 1 ? 'shipment' : 'shipments'),
            ];
        }

        return $tracks;
    }

    /**
     * Totales combinados: costo propio + tercero, viajes de ambos frentes y la participación de cada uno
     * en el costo total (para la lectura rápida "cuánto es propio vs tercero").
     *
     * @return array{cost_cents: int, cost_label: string, trips: int, currency: string, own_share_pct: int, carrier_share_pct: int}
     */
    private function totals(int $ownCents, int $carrierCents, int $trips, string $currency): array
    {
        $combinedCents = $ownCents + $carrierCents;
        $ownShare = $combinedCents > 0 ? (int) round($ownCents / $combinedCents * 100) : 0;

        return [
            'cost_cents' => $combinedCents,
            'cost_label' => $this->money($combinedCents, $currency),
            'trips' => $trips,
            'currency' => $currency,
            'own_share_pct' => $ownShare,
            'carrier_share_pct' => $combinedCents > 0 ? 100 - $ownShare : 0,
        ];
    }

    /** Etiqueta en inglés del estado de una salida de flota propia. */
    private function ownStatusLabel(string $status): string
    {
        return match ($status) {
            'out' => 'In transit',
            'returned' => 'Returned',
            default => ucfirst($status),
        };
    }

    /** Color semántico del estado de una salida de flota propia. */
    private function ownStatusTone(string $status): string
    {
        return match ($status) {
            'out' => 'agent',
            'returned' => 'positive',
            default => '',
        };
    }

    /** Etiqueta en inglés del estado de un viaje tercerizado. */
    private function carrierStatusLabel(string $status): string
    {
        return match ($status) {
            'scheduled' => 'Scheduled',
            'in_progress' => 'In progress',
            'closed' => 'Closed',
            'cancelled' => 'Cancelled',
            default => ucfirst(str_replace('_', ' ', $status)),
        };
    }

    /** Color semántico del estado de un viaje tercerizado. */
    private function carrierStatusTone(string $status): string
    {
        return match ($status) {
            'scheduled' => 'warning',
            'in_progress' => 'agent',
            'closed' => 'positive',
            'cancelled' => 'danger',
            default => '',
        };
    }

    /** Formatea centavos a «1,234.56 BOB». */
    private function money(int $cents, string $currency): string
    {
        return number_format($cents / 100, 2).' '.($currency !== '' ? $currency : 'BOB');
    }

    /** Normaliza a string no vacío o null. */
    private function str(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? $value : null;
    }
}
