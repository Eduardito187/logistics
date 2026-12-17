<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Support\Cockpit\AttentionQueues;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Logistics\Execution\Domain\ValueObject\DeliveryStatus;
use Logistics\Execution\Infrastructure\Persistence\Eloquent\DeliveryRecord;
use Logistics\Inbound\Domain\ValueObject\AsnStatus;
use Logistics\Inbound\Infrastructure\Persistence\Eloquent\Model\AsnRecord;
use Logistics\Warehouse\Presentation\Support\WarehouseHealthReport;

/**
 * Conteos de TRABAJO PENDIENTE por tarea núcleo para la señal viva de la home y los hubs (Ola 7). Cada
 * número sale de una fuente que YA existe (un read-side/ReadModel que su propio cockpit usa), se envuelve en
 * una caché de TTL corto y se devuelve como ENTERO PRIMITIVO (nunca un objeto de dominio; regla 7 de CLAUDE.md).
 *
 * Es solo presentación: no toca dominio ni agrega consultas nuevas al dominio; reutiliza los mismos read-sides
 * que los asistentes y cockpits (DispatchGuide, ReceiveGuide, Necesita atención). TOLERANTE por diseño: ante
 * cualquier error —tabla sin migrar, fuente ausente— devuelve 0, para que la home nunca se rompa por un badge.
 */
final class PendingWorkCounts
{
    /** TTL de la caché de conteos (segundos): señal viva sin pegarle a la base en cada carga de la home. */
    private const TTL = 60;

    /**
     * Entregas LISTAS PARA SALIR hoy: estados Prepared/Loaded cuyo pedido vence hoy. Misma cola que lee el
     * asistente DispatchGuide (read-side `execution_deliveries`), aquí solo contada. 0 si la tabla no existe.
     */
    public static function dispatchReady(): int
    {
        // La clave incluye el día: el conteo es "listo para HOY" y debe renovarse al cambiar de fecha.
        return self::remember('admin.pending.dispatch_ready.'.now()->toDateString(), static function (): int {
            if (!Schema::hasTable('execution_deliveries')) {
                return 0;
            }

            $ready = [DeliveryStatus::Prepared->value, DeliveryStatus::Loaded->value];
            $today = now()->toDateString();

            return DeliveryRecord::query()
                ->whereIn('status', $ready)
                // Solo las del día de hoy: el pedido guarda la fecha prometida de entrega.
                ->whereHas('shipment', static function (Builder $query) use ($today): void {
                    $query->where('delivery_date', $today);
                })
                ->count();
        });
    }

    /**
     * Envíos entrantes que todavía esperan acción de recepción: ASN en Announced/Scheduled/Arrived/Receiving.
     * Mismo conjunto de estados que trata como "pendiente" el asistente ReceiveGuide (read-side `inbound_asns`),
     * aquí contado directo. 0 si la tabla no existe.
     */
    public static function incomingToReceive(): int
    {
        return self::remember('admin.pending.incoming_receive', static function (): int {
            if (!Schema::hasTable('inbound_asns')) {
                return 0;
            }

            $pending = [
                AsnStatus::Announced->value,
                AsnStatus::Scheduled->value,
                AsnStatus::Arrived->value,
                AsnStatus::Receiving->value,
            ];

            return AsnRecord::query()->whereIn('status', $pending)->count();
        });
    }

    /**
     * Total de ítems que "necesitan atención": suma de las cuatro colas de triage que ya compone
     * {@see AttentionQueues} (envíos atascados, entregas fallidas, pagados sin envío, documentos por vencer).
     * Reutiliza esa fuente tolerante tal cual; si todas degradan a vacío, el total es 0.
     */
    public static function needsAttention(): int
    {
        return self::remember('admin.pending.needs_attention', static function (): int {
            $queues = app(AttentionQueues::class)->all();

            $total = 0;
            foreach ($queues as $queue) {
                $total += (int) ($queue['count'] ?? 0);
            }

            return $total;
        });
    }

    /**
     * Señales de almacén que piden acción: reservas colgadas + bins sobre capacidad + discrepancias de conteo
     * (30d), agregadas sobre TODOS los nodos. Reutiliza el mismo read-side que el cockpit de almacén
     * ({@see WarehouseHealthReport}); aquí solo sumado y contado. 0 si el WMS no responde.
     */
    public static function warehouseAttention(): int
    {
        return self::remember('admin.pending.warehouse_attention', static function (): int {
            $metrics = (new WarehouseHealthReport)->metrics(null);

            return (int) ($metrics['dangling_reservations'] ?? 0)
                + (int) ($metrics['over_capacity_bins'] ?? 0)
                + (int) ($metrics['count_discrepancies'] ?? 0);
        });
    }

    /**
     * Cachea un conteo primitivo con TTL corto. TOLERANTE: si la lectura falla, devuelve 0 SIN cachearlo
     * (el error es transitorio; el próximo intento vuelve a la fuente), para que ningún badge rompa la home.
     *
     * @param Closure(): int $resolver
     */
    private static function remember(string $key, Closure $resolver): int
    {
        try {
            return (int) Cache::remember($key, self::TTL, $resolver);
        } catch (\Throwable) {
            return 0;
        }
    }
}
