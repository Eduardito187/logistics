<?php

declare(strict_types=1);

namespace Logistics\Execution\Domain\Model;

use DateTimeImmutable;
use Logistics\Execution\Domain\Event\DriverRouteAssembled;
use Logistics\Execution\Domain\Event\DriverRouteClosed;
use Logistics\Execution\Domain\Event\DriverRouteStarted;
use Logistics\Execution\Domain\Event\DriverRouteStopArrived;
use Logistics\Execution\Domain\Event\DriverRouteStopAttached;
use Logistics\Execution\Domain\Event\DriverRouteStopCompleted;
use Logistics\Execution\Domain\Event\DriverRouteStopDetached;
use Logistics\Execution\Domain\Event\DriverRouteStopFailed;
use Logistics\Execution\Domain\Event\DriverRouteStopSkipped;
use Logistics\Execution\Domain\Event\DriverRouteStopsReordered;
use Logistics\Execution\Domain\Event\DriverRouteStopUnskipped;
use Logistics\Execution\Domain\Exception\ExecutionException;
use Logistics\Execution\Domain\ValueObject\ArrivalSource;
use Logistics\Execution\Domain\ValueObject\GeoPoint;
use Logistics\Execution\Domain\ValueObject\IncidentSeverity;
use Logistics\Execution\Domain\ValueObject\RouteDate;
use Logistics\Execution\Domain\ValueObject\RouteId;
use Logistics\Execution\Domain\ValueObject\RouteLifecycleSnapshot;
use Logistics\Execution\Domain\ValueObject\RouteStatus;
use Logistics\Execution\Domain\ValueObject\RouteStopId;
use Logistics\Execution\Domain\ValueObject\RouteStopStatus;
use Logistics\Shared\Domain\Aggregate\AggregateRoot;

/**
 * Agregado raíz: la ruta del chofer para un camión y un día.
 *
 * Es la secuencia ordenada de TODAS las paradas (pedidos) que el chofer debe atender: deja una y procede
 * con la siguiente. Se arma a partir del plan publicado (contexto Planificación) y acompaña la ejecución
 * en terreno exponiendo, en cada momento, la "parada actual" (la primera pendiente) y las "restantes".
 *
 * No registra escaneos ni prueba de entrega: eso es del agregado Delivery. Esta ruta solo lleva el
 * AVANCE —qué parada se completó o falló— para guiar al chofer y alimentar al seguimiento (tracking) con
 * las paradas restantes. Cada parada que se cierra graba un evento con las paradas que faltan.
 *
 * Referencia a camión y envíos por id string: no se acopla a fleet, shipments ni planning.
 */
final class VehicleRoute extends AggregateRoot
{
    /**
     * @param list<RouteStop> $stops
     */
    private function __construct(
        private readonly RouteId $id,
        private readonly string $vehicleId,
        private readonly RouteDate $date,
        private RouteStatus $status,
        private array $stops,
        private ?DateTimeImmutable $startedAt = null,
        private ?DateTimeImmutable $closedAt = null,
        private ?float $startOdometerKm = null,
        private ?float $closeOdometerKm = null,
    ) {}

    /**
     * Arma la ruta del día para un camión a partir de sus paradas (en el orden de reparto del plan). Las
     * paradas deben traer una secuencia 1..n sin huecos ni repetidos, y ningún envío dos veces.
     *
     * @param list<RouteStop> $stops
     */
    public static function assemble(RouteId $id, string $vehicleId, RouteDate $date, array $stops): self
    {
        $vehicle = trim($vehicleId);
        if ($vehicle === '') {
            throw ExecutionException::because('la ruta requiere el id del vehículo');
        }
        if ($stops === []) {
            throw ExecutionException::because('la ruta necesita al menos una parada');
        }

        $ordered = self::sortAndGuard($stops);

        $route = new self($id, $vehicle, $date, RouteStatus::Planned, $ordered);

        $route->recordEvent(new DriverRouteAssembled(
            $id->toString(),
            $vehicle,
            $date->toString(),
            count($ordered),
        ));

        return $route;
    }

    /**
     * Reconstituye la ruta desde la persistencia, sin grabar eventos (no es un hecho nuevo). Los datos de
     * inicio/cierre (horas y odómetros) llegan agrupados en la foto del ciclo de vida; sin ella, vacíos.
     *
     * @param list<RouteStop> $stops
     */
    public static function reconstitute(
        RouteId $id,
        string $vehicleId,
        RouteDate $date,
        RouteStatus $status,
        array $stops,
        ?RouteLifecycleSnapshot $lifecycle = null,
    ): self {
        return new self(
            $id,
            $vehicleId,
            $date,
            $status,
            self::bySequence($stops),
            $lifecycle?->startedAt,
            $lifecycle?->closedAt,
            $lifecycle?->startOdometerKm,
            $lifecycle?->closeOdometerKm,
        );
    }

    /**
     * El chofer INICIA la ruta del día: queda en curso y se registra la hora real de salida (y el odómetro,
     * si lo informó). Idempotente: si ya estaba iniciada, no hace nada y devuelve false (la primera gana).
     * Una ruta SUSPENDIDA por incidente mayor no se puede iniciar; una ya cerrada tampoco.
     */
    public function start(DateTimeImmutable $at, ?float $odometerKm = null, ?GeoPoint $geo = null): bool
    {
        if ($this->startedAt !== null) {
            return false;
        }
        if ($this->status === RouteStatus::Suspended) {
            throw ExecutionException::because('la ruta está suspendida por un incidente del camión: no se puede iniciar');
        }
        if ($this->closedAt !== null) {
            throw ExecutionException::because('la ruta ya está cerrada: no se puede iniciar');
        }
        self::guardOdometer($odometerKm);

        $this->startedAt = $at;
        $this->startOdometerKm = $odometerKm;
        if ($this->status === RouteStatus::Planned) {
            $this->status = RouteStatus::InProgress;
        }

        $this->recordEvent(new DriverRouteStarted(
            $this->id->toString(),
            $this->vehicleId,
            $this->date->toString(),
            $this->totalStops(),
            $this->stopsRemaining(),
            $odometerKm,
            $geo?->lat,
            $geo?->lng,
            $at,
        ));

        return true;
    }

    /**
     * El chofer CIERRA la ruta del día. NO exige que todas las paradas estén atendidas: las pendientes
     * quedan tal cual (no se fallan ni reprograman acá) y se informan en el evento. La ruta pasa a
     * Completed (salvo si estaba suspendida, que conserva su estado). Idempotente: si ya estaba cerrada,
     * no hace nada y devuelve false. Si nunca se inició, el inicio queda vacío (dato real, no se inventa).
     */
    public function close(DateTimeImmutable $at, ?float $odometerKm = null, ?GeoPoint $geo = null): bool
    {
        if ($this->closedAt !== null) {
            return false;
        }
        self::guardOdometer($odometerKm);
        if ($odometerKm !== null && $this->startOdometerKm !== null && $odometerKm < $this->startOdometerKm) {
            throw ExecutionException::because('el odómetro de cierre no puede ser menor que el de salida');
        }

        $this->closedAt = $at;
        $this->closeOdometerKm = $odometerKm;
        if ($this->status !== RouteStatus::Suspended) {
            // Completed SOLO si se entregaron todas las paradas; si quedaron fallidas/replanificadas/sin
            // atender, la ruta se cierra con excepciones (no es un reparto completo).
            $this->status = $this->closedTerminalStatus();
        }

        $this->recordEvent(new DriverRouteClosed(
            $this->id->toString(),
            $this->vehicleId,
            $this->date->toString(),
            $this->totalStops(),
            // Completadas = ENTREGADAS (consistente con el read model); fallidas/replanificadas no cuentan.
            $this->deliveredCount(),
            $this->stopsRemaining(),
            $odometerKm,
            $geo?->lat,
            $geo?->lng,
            $at,
        ));

        return true;
    }

    /**
     * El camión LLEGÓ a la parada del envío (geocerca o manual). La primera llegada gana; las siguientes
     * son no-op (idempotente, sin reemitir). Graba DriverRouteStopArrived.
     */
    public function arriveAtStop(string $shipmentId, DateTimeImmutable $at, ArrivalSource $source, ?GeoPoint $geo = null): bool
    {
        $stop = $this->requireStop($shipmentId);
        if (!$stop->markArrived($at, $source)) {
            return false;
        }

        $this->recordEvent(new DriverRouteStopArrived(
            $this->id->toString(),
            $this->vehicleId,
            $shipmentId,
            $stop->sequence(),
            $source->value,
            $geo?->lat,
            $geo?->lng,
            $stop->etaAt()?->format(DATE_ATOM),
            $at,
        ));

        return true;
    }

    public function startedAt(): ?DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function closedAt(): ?DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function startOdometerKm(): ?float
    {
        return $this->startOdometerKm;
    }

    public function closeOdometerKm(): ?float
    {
        return $this->closeOdometerKm;
    }

    public function isClosed(): bool
    {
        return $this->closedAt !== null;
    }

    private static function guardOdometer(?float $odometerKm): void
    {
        if ($odometerKm !== null && $odometerKm < 0.0) {
            throw ExecutionException::because("odómetro negativo: {$odometerKm}");
        }
    }

    /**
     * Cierra con éxito la parada del envío dado (el chofer entregó) y avanza: la siguiente pendiente pasa
     * a ser la parada actual. Idempotente: si la parada ya estaba cerrada, no hace nada.
     *
     * Graba DriverRouteStopCompleted con las paradas que quedan, que es lo que consume el seguimiento.
     */
    public function completeStop(string $shipmentId, DateTimeImmutable $at): void
    {
        $stop = $this->requireStop($shipmentId);
        if (!$stop->status()->needsAttention()) {
            return;
        }

        $stop->complete($at);
        $this->refreshStatus();

        $this->recordEvent(new DriverRouteStopCompleted(
            $this->id->toString(),
            $this->vehicleId,
            $shipmentId,
            $stop->sequence(),
            $this->stopsRemaining(),
            $at,
        ));
    }

    /**
     * Cierra como fallida la parada del envío dado (intento fallido) y avanza igual que completeStop:
     * la parada queda atendida y el chofer pasa a la siguiente. Idempotente si ya estaba cerrada.
     *
     * Graba DriverRouteStopFailed con el motivo y las paradas restantes.
     */
    public function failStop(string $shipmentId, string $reason, DateTimeImmutable $at): void
    {
        $stop = $this->requireStop($shipmentId);
        if (!$stop->status()->needsAttention()) {
            return;
        }

        $stop->fail($at);
        $this->refreshStatus();

        $this->recordEvent(new DriverRouteStopFailed(
            $this->id->toString(),
            $this->vehicleId,
            $shipmentId,
            $stop->sequence(),
            $reason,
            $this->stopsRemaining(),
            $at,
        ));
    }

    /**
     * El chofer SALTA una parada temporalmente: no la va a atender ahora, vuelve más tarde (nadie abrió,
     * dirección difícil, mejor orden de ruta). La parada pasa a Skipped y se salta en currentStop()/
     * remainingStops(). Solo sobre paradas pendientes. Idempotente: si ya estaba skipped, no-op.
     */
    public function skipStop(string $shipmentId, ?string $reason, DateTimeImmutable $at): void
    {
        $stop = $this->requireStop($shipmentId);
        if ($stop->status() === RouteStopStatus::Skipped) {
            return;
        }

        $stop->skip();

        $this->recordEvent(new DriverRouteStopSkipped(
            $this->id->toString(),
            $this->vehicleId,
            $shipmentId,
            $stop->sequence(),
            $reason,
            $this->stopsRemaining(),
            $at,
        ));
    }

    /**
     * El chofer RETOMA una parada que había saltado: la devuelve a Pending para atenderla. Idempotente:
     * si la parada ya es Pending, no-op.
     */
    public function unskipStop(string $shipmentId, DateTimeImmutable $at): void
    {
        $stop = $this->requireStop($shipmentId);
        if ($stop->status() === RouteStopStatus::Pending) {
            return;
        }

        $stop->unskip();

        $this->recordEvent(new DriverRouteStopUnskipped(
            $this->id->toString(),
            $this->vehicleId,
            $shipmentId,
            $stop->sequence(),
            $this->stopsRemaining(),
            $at,
        ));
    }

    /**
     * El chofer REORDENA las paradas que necesitan atención (Pending + Skipped). Las paradas terminales
     * conservan su posición relativa; las pendientes/skipped se reubican en el orden dado.
     *
     * @param list<string> $shipmentIdsInOrder IDs de envíos de TODAS las paradas no-terminales, en nuevo orden
     */
    public function reorderPendingStops(array $shipmentIdsInOrder, DateTimeImmutable $at): void
    {
        $actionable = [];
        $terminal = [];
        foreach ($this->stops as $stop) {
            if ($stop->status()->needsAttention()) {
                $actionable[$stop->shipmentId()] = $stop;
            } else {
                $terminal[] = $stop;
            }
        }

        if (count($shipmentIdsInOrder) !== count($actionable)) {
            throw ExecutionException::because(
                'el reorden debe incluir exactamente las '.count($actionable).' paradas pendientes/saltadas',
            );
        }

        $reordered = [];
        foreach ($shipmentIdsInOrder as $sid) {
            if (!isset($actionable[$sid])) {
                throw ExecutionException::because("el envío {$sid} no es una parada pendiente/saltada de esta ruta");
            }
            $reordered[] = $actionable[$sid];
            unset($actionable[$sid]);
        }

        $merged = array_merge($terminal, $reordered);
        foreach ($merged as $index => $stop) {
            $stop->resequence($index + 1);
        }
        $this->stops = self::bySequence($merged);

        $this->recordEvent(new DriverRouteStopsReordered(
            $this->id->toString(),
            $this->vehicleId,
            $shipmentIdsInOrder,
            $at,
        ));
    }

    /**
     * Reacción de la ruta ante un incidente del camión reportado por el chofer. Toca SOLO las paradas que
     * siguen PENDIENTES: las ya entregadas, fallidas o reprogramadas no se mueven. Devuelve, en orden, los
     * envíos de esas paradas pendientes (los afectados por el incidente).
     *
     * - MAJOR: la ruta pasa a SUSPENDIDA y cada parada pendiente se marca como REPROGRAMADA (sale de esta
     *   ruta; el envío se replanifica para otro día, aguas abajo).
     * - MINOR: la ruta NO cambia de estado; se empuja la ETA de cada parada pendiente por $delayMinutes
     *   (la parada sigue pendiente y el chofer la atiende, con retraso).
     *
     * No graba evento propio: el hecho inmutable del incidente lo registra el agregado VehicleIncident,
     * cuyo evento de dominio dispara la reacción en flota, planificación y notificaciones por el outbox.
     *
     * @return list<string> Envíos de las paradas pendientes al momento del incidente.
     */
    public function reportIncident(IncidentSeverity $severity, int $delayMinutes, DateTimeImmutable $at): array
    {
        $affected = [];

        foreach ($this->stops as $stop) {
            if (!$stop->status()->needsAttention()) {
                continue;
            }

            $affected[] = $stop->shipmentId();

            if ($severity === IncidentSeverity::Major) {
                $stop->reschedule($at);
            } else {
                $stop->delayEtaBy($delayMinutes);
            }
        }

        if ($severity === IncidentSeverity::Major) {
            $this->status = RouteStatus::Suspended;
        }

        return $affected;
    }

    public function id(): RouteId
    {
        return $this->id;
    }

    public function vehicleId(): string
    {
        return $this->vehicleId;
    }

    public function date(): RouteDate
    {
        return $this->date;
    }

    public function status(): RouteStatus
    {
        return $this->status;
    }

    /**
     * Agrega un envío a la ruta como parada pendiente al final de la secuencia (asignación manual desde el
     * andén: el preparador elige el camión de reparto). Idempotente: si el envío ya es una parada de esta
     * ruta, no hace nada. Reabre el estado a InProgress si la ruta estaba terminada (reasignación).
     *
     * La parada guarda las coordenadas del destino (si el envío las tiene) y el momento en que se sumó.
     */
    public function attachShipment(
        RouteStopId $stopId,
        string $shipmentId,
        ?string $orderReference,
        ?string $customerName,
        ?string $address,
        DateTimeImmutable $at,
        ?float $lat = null,
        ?float $lng = null,
    ): void {
        if ($this->hasShipment($shipmentId)) {
            return;
        }

        // Reasignación sobre una ruta ya cerrada: se reabre (la parada nueva necesita una ruta en curso).
        $this->closedAt = null;

        $sequence = $this->totalStops() + 1;
        $this->stops[] = RouteStop::plan(
            $stopId,
            $shipmentId,
            $sequence,
            $orderReference,
            $customerName,
            $address,
            null,
            $lat,
            $lng,
            $at,
        );
        $this->refreshStatus();

        $this->recordEvent(new DriverRouteStopAttached(
            $this->id->toString(),
            $this->vehicleId,
            $shipmentId,
            $sequence,
            $this->totalStops(),
            $at,
        ));
    }

    /**
     * Saca el envío de esta ruta porque se reasignó a OTRO camión (el pedido pasó al último asignado). SOLO
     * desengancha una parada aún PENDIENTE: si ya está atendida (entregada/fallida/reprogramada) se respeta
     * y no se toca (mismo criterio seguro que el movimiento de la entrega). Recompacta la secuencia 1..n y
     * graba DriverRouteStopDetached. Devuelve true si realmente quitó la parada.
     */
    public function detachShipment(string $shipmentId, DateTimeImmutable $at): bool
    {
        $target = null;
        foreach ($this->stops as $stop) {
            if ($stop->shipmentId() === $shipmentId) {
                $target = $stop;
                break;
            }
        }

        if ($target === null || !$target->status()->needsAttention()) {
            return false;
        }

        $sequence = $target->sequence();
        $this->stops = array_values(array_filter(
            $this->stops,
            static fn (RouteStop $stop): bool => $stop->shipmentId() !== $shipmentId,
        ));

        // Recompactar la secuencia para no dejar huecos (un futuro attach usa totalStops()+1).
        foreach ($this->stops as $index => $stop) {
            $stop->resequence($index + 1);
        }

        $this->refreshStatus();

        $this->recordEvent(new DriverRouteStopDetached(
            $this->id->toString(),
            $this->vehicleId,
            $shipmentId,
            $sequence,
            $this->totalStops(),
            $at,
        ));

        return true;
    }

    /**
     * Quita de la ruta las paradas de los envíos dados porque NO le corresponden (pedidos arrastrados de otro
     * día, o envíos que ya estaban cerrados antes del día de la ruta). Es un SANEO, no un hecho de negocio:
     * no graba eventos y no distingue el estado de la parada (quien llama decide cuáles salen). Recompacta la
     * secuencia 1..n para que «parada N de M» cuente solo las paradas reales. Devuelve cuántas quitó.
     *
     * No recalcula el estado de la ruta: para persistir el saneo, llamar después a
     * {@see recalculateStatusAfterCleanup()}.
     *
     * @param list<string> $shipmentIds
     */
    public function dropStops(array $shipmentIds): int
    {
        if ($shipmentIds === []) {
            return 0;
        }

        $before = count($this->stops);
        $this->stops = array_values(array_filter(
            $this->stops,
            static fn (RouteStop $stop): bool => !in_array($stop->shipmentId(), $shipmentIds, true),
        ));

        foreach ($this->stops as $index => $stop) {
            $stop->resequence($index + 1);
        }

        return $before - count($this->stops);
    }

    /**
     * Deja el estado de la ruta coherente con las paradas que quedaron tras un saneo ({@see dropStops()}),
     * sin grabar eventos. Una ruta suspendida o ya cerrada por el chofer conserva su estado; sin pendientes
     * queda Completed; si nunca arrancó (sin inicio ni paradas atendidas) sigue Planned; si no, InProgress.
     */
    public function recalculateStatusAfterCleanup(): void
    {
        if ($this->status === RouteStatus::Suspended || $this->closedAt !== null) {
            return;
        }

        if ($this->stopsRemaining() === 0) {
            // Sin pendientes: terminó. Completed si se entregaron todas las paradas; si hubo
            // fallidas/replanificadas, cerrada con excepciones.
            $this->status = $this->closedTerminalStatus();

            return;
        }

        $untouched = $this->startedAt === null && $this->settledCount() === 0;
        $this->status = $untouched && $this->status === RouteStatus::Planned
            ? RouteStatus::Planned
            : RouteStatus::InProgress;
    }

    /**
     * Paradas en el orden de reparto.
     *
     * @return list<RouteStop>
     */
    public function stops(): array
    {
        return $this->stops;
    }

    /**
     * Parada actual: la primera PENDIENTE en la secuencia (las Skipped se saltan), o null si no quedan
     * pendientes. Un chofer que quiera retomar una Skipped la des-salta primero (unskipStop).
     */
    public function currentStop(): ?RouteStop
    {
        foreach ($this->stops as $stop) {
            if ($stop->isPending()) {
                return $stop;
            }
        }

        return null;
    }

    /**
     * Paradas que necesitan atención (Pending + Skipped), en orden de secuencia. Las Skipped siguen en la
     * ruta y el chofer puede retomar cualquiera.
     *
     * @return list<RouteStop>
     */
    public function remainingStops(): array
    {
        return array_values(array_filter($this->stops, static fn (RouteStop $stop): bool => $stop->status()->needsAttention()));
    }

    /**
     * Paradas saltadas temporalmente por el chofer.
     *
     * @return list<RouteStop>
     */
    public function skippedStops(): array
    {
        return array_values(array_filter($this->stops, static fn (RouteStop $stop): bool => $stop->status() === RouteStopStatus::Skipped));
    }

    /**
     * ¿Contiene una parada para este envío?
     */
    public function hasShipment(string $shipmentId): bool
    {
        foreach ($this->stops as $stop) {
            if ($stop->shipmentId() === $shipmentId) {
                return true;
            }
        }

        return false;
    }

    public function totalStops(): int
    {
        return count($this->stops);
    }

    public function stopsRemaining(): int
    {
        return count($this->remainingStops());
    }

    /**
     * Paradas ya atendidas (cerradas): entregadas, fallidas o replanificadas. Es el complemento de las
     * restantes (pendientes). NO es lo mismo que "entregadas": para el conteo de completadas usar
     * {@see deliveredCount()}, porque un fallo o una replanificación cerró la parada pero NO la entregó.
     */
    public function settledCount(): int
    {
        return $this->countBy(static fn (RouteStop $stop): bool => $stop->status()->isTerminal());
    }

    /**
     * Paradas ENTREGADAS con éxito (solo Completed). Es el número que debe mostrarse como "completadas":
     * un intento fallido o una replanificación NO cuentan como completados (antes se usaba settledCount,
     * que los sumaba → "6 de 7 completada" aunque solo 5 se hubieran entregado).
     */
    public function deliveredCount(): int
    {
        return $this->countBy(static fn (RouteStop $stop): bool => $stop->status() === RouteStopStatus::Completed);
    }

    /** Paradas con intento fallido (se exponen aparte de las entregadas). */
    public function failedCount(): int
    {
        return $this->countBy(static fn (RouteStop $stop): bool => $stop->status() === RouteStopStatus::Failed);
    }

    /** Paradas replanificadas por incidente del camión (se exponen aparte de las entregadas). */
    public function rescheduledCount(): int
    {
        return $this->countBy(static fn (RouteStop $stop): bool => $stop->status() === RouteStopStatus::Rescheduled);
    }

    /**
     * Encuentra la parada del envío o falla: el envío debe pertenecer a esta ruta.
     */
    private function requireStop(string $shipmentId): RouteStop
    {
        foreach ($this->stops as $stop) {
            if ($stop->shipmentId() === $shipmentId) {
                return $stop;
            }
        }

        throw ExecutionException::because("el envío {$shipmentId} no pertenece a esta ruta");
    }

    /**
     * Recalcula el estado de la ruta tras cerrar una parada: Completed si ya no quedan pendientes,
     * InProgress si quedan pero alguna ya se cerró.
     */
    private function refreshStatus(): void
    {
        // Una ruta CERRADA por el chofer se queda cerrada: un POD tardío (cola offline) de una parada que
        // quedó pendiente cierra la parada pero no reabre la ruta. Un POD tardío que completa la última
        // parada puede, eso sí, promoverla de ClosedWithExceptions a Completed.
        if ($this->closedAt !== null) {
            $this->status = $this->closedTerminalStatus();

            return;
        }

        if ($this->stopsRemaining() !== 0) {
            $this->status = RouteStatus::InProgress;

            return;
        }

        // Ya no quedan pendientes: Completed si se entregaron todas; si hubo fallidas/replanificadas, excepciones.
        $this->status = $this->closedTerminalStatus();
    }

    /**
     * Estado terminal correcto para una ruta que ya no tiene pendientes (o que el chofer cerró): Completed
     * si cada parada quedó entregada, ClosedWithExceptions si alguna quedó fallida, replanificada o sin
     * atender. Es el único punto que decide "completa vs. con excepciones".
     */
    private function closedTerminalStatus(): RouteStatus
    {
        return $this->deliveredCount() === $this->totalStops()
            ? RouteStatus::Completed
            : RouteStatus::ClosedWithExceptions;
    }

    /**
     * @param callable(RouteStop):bool $predicate
     */
    private function countBy(callable $predicate): int
    {
        $count = 0;
        foreach ($this->stops as $stop) {
            if ($predicate($stop)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Ordena las paradas por secuencia y valida que la secuencia sea 1..n sin huecos ni repetidos y que
     * ningún envío aparezca dos veces.
     *
     * @param  list<RouteStop> $stops
     * @return list<RouteStop>
     */
    private static function sortAndGuard(array $stops): array
    {
        $ordered = self::bySequence($stops);

        $seenShipments = [];
        $expected = 1;
        foreach ($ordered as $stop) {
            if ($stop->sequence() !== $expected) {
                throw ExecutionException::because('la secuencia de paradas debe ser 1..n sin huecos ni repetidos');
            }
            // El dedupe «ningún envío dos veces» aplica solo a las paradas de ENTREGA (su shipmentId es un
            // envío real). Las paradas de RECOJO se identifican por comercio/secuencia (su shipmentId puede ser
            // una referencia sintética), así que no entran al dedupe y no cambian el comportamiento de las
            // rutas de entrega de siempre.
            if (!$stop->isPickup()) {
                if (isset($seenShipments[$stop->shipmentId()])) {
                    throw ExecutionException::because("el envío {$stop->shipmentId()} está dos veces en la ruta");
                }
                $seenShipments[$stop->shipmentId()] = true;
            }
            $expected++;
        }

        return $ordered;
    }

    /**
     * @param  list<RouteStop> $stops
     * @return list<RouteStop>
     */
    private static function bySequence(array $stops): array
    {
        $ordered = array_values($stops);
        usort($ordered, static fn (RouteStop $a, RouteStop $b): int => $a->sequence() <=> $b->sequence());

        return $ordered;
    }
}
