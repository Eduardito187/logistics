<?php

declare(strict_types=1);

namespace Logistics\Capacity\Infrastructure\Queue;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Logistics\Capacity\Application\Service\CapacityWindowActivator;
use Logistics\Capacity\Domain\ValueObject\ActivationWindow;
use Logistics\Capacity\Domain\ValueObject\SlotDate;

/**
 * Trabajo encolado que materializa los cupos de una activación por rango para UNA zona (eje alternativo al
 * municipio), troceado por LOTES de días. Espejo EXACTO de ActivateCapacityWindowJob pero sobre el eje
 * zona: procesa un lote con CapacityWindowActivator::activateZoneChunk y, si el rango no terminó, se
 * re-encola desde la fecha de continuación.
 *
 * - Asíncrono: corre en el worker (cola 'planning'), nunca en el request que lo disparó (principio 4).
 * - Idempotente: DefineCapacity se salta los cupos ya existentes por su clave natural (zona incluida), así
 *   que reintentos o solapes no duplican cupos; ShouldBeUnique evita dos copias del mismo lote a la vez.
 *
 * Lleva solo primitivos (zona, fechas, días de la semana, ventanas como arrays): nada de objetos de
 * dominio ni modelos Eloquent cruza la cola.
 */
final class ActivateCapacityWindowForZoneJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /** Días de calendario que procesa cada lote antes de re-encolarse (acota la duración del job). */
    public const int CHUNK_DAYS = 14;

    /** Reintentos ante fallos transitorios. */
    public int $tries = 3;

    /** Ventana de unicidad (segundos) del lote. */
    public int $uniqueFor = 3600;

    /**
     * @param list<int>                                                         $weekdays
     * @param list<array{time_slot: string, unit: string, quantity: float|int}> $windows
     */
    public function __construct(
        private readonly string $zoneId,
        private readonly string $fromDate,
        private readonly string $toDate,
        private readonly array $weekdays,
        private readonly array $windows,
    ) {
        // Cola dedicada para separar la activación masiva del resto del trabajo del worker.
        $this->onQueue('planning');
    }

    public function handle(CapacityWindowActivator $activator): void
    {
        $result = $activator->activateZoneChunk(
            $this->zoneId,
            SlotDate::fromString($this->fromDate),
            SlotDate::fromString($this->toDate),
            $this->weekdays,
            array_map(ActivationWindow::fromArray(...), $this->windows),
            self::CHUNK_DAYS,
        );

        // Si el rango no terminó en este lote, continúa desde la fecha devuelta en un job nuevo.
        if ($result->nextFrom !== null) {
            self::dispatch(
                $this->zoneId,
                $result->nextFrom->toString(),
                $this->toDate,
                $this->weekdays,
                $this->windows,
            );
        }
    }

    /**
     * Clave de unicidad: un lote por zona + fecha de inicio + fecha fin. La continuación cambia la fecha
     * de inicio, así que cada lote tiene su propia clave y no se bloquea con el siguiente.
     */
    public function uniqueId(): string
    {
        return "zone|{$this->zoneId}|{$this->fromDate}|{$this->toDate}";
    }
}
