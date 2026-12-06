<?php

declare(strict_types=1);

namespace Logistics\Execution\Domain\Model;

use DateTimeImmutable;
use Logistics\Execution\Domain\Event\DeliveryFailed;
use Logistics\Execution\Domain\Event\DeliveryFailureResolved;
use Logistics\Execution\Domain\Event\DeliveryOpened;
use Logistics\Execution\Domain\Event\DeliveryVehicleReassigned;
use Logistics\Execution\Domain\Event\NodeReceptionRecorded;
use Logistics\Execution\Domain\Event\PaymentCollected;
use Logistics\Execution\Domain\Event\ShipmentDelivered;
use Logistics\Execution\Domain\Event\ShipmentDeparted;
use Logistics\Execution\Domain\Event\ShipmentDroppedAtStore;
use Logistics\Execution\Domain\Event\ShipmentHandedToCarrier;
use Logistics\Execution\Domain\Event\ShipmentLegClosed;
use Logistics\Execution\Domain\Event\ShipmentLoaded;
use Logistics\Execution\Domain\Event\ShipmentPartiallyDelivered;
use Logistics\Execution\Domain\Event\ShipmentPrepared;
use Logistics\Execution\Domain\Event\ShipmentUnloaded;
use Logistics\Execution\Domain\Event\UnitLoaded;
use Logistics\Execution\Domain\Event\UnitPrepared;
use Logistics\Execution\Domain\Exception\ExecutionException;
use Logistics\Execution\Domain\ValueObject\CollectedPayment;
use Logistics\Execution\Domain\ValueObject\DeliveryId;
use Logistics\Execution\Domain\ValueObject\DeliveryStatus;
use Logistics\Execution\Domain\ValueObject\DeviceContext;
use Logistics\Execution\Domain\ValueObject\FailureResolution;
use Logistics\Execution\Domain\ValueObject\GeoPoint;
use Logistics\Execution\Domain\ValueObject\MissingUnitDeclaration;
use Logistics\Execution\Domain\ValueObject\ProofOfDelivery;
use Logistics\Execution\Domain\ValueObject\ScanEventId;
use Logistics\Execution\Domain\ValueObject\ScanType;
use Logistics\Shared\Domain\Aggregate\AggregateRoot;
use Logistics\Shared\Domain\ValueObject\FulfillmentMode;

/**
 * Agregado raíz de la ejecución en terreno: la entrega de un envío por un vehículo.
 *
 * Es la fuente de verdad de los escaneos (inmutables, append-only) y de la máquina de estados que
 * gobierna la operación: preparación → carga → (nodos) → entrega o fallo. Cada método de registro:
 *   1) es idempotente por idempotencyKey (reintento offline no duplica);
 *   2) valida la transición permitida;
 *   3) agrega un ScanEvent inmutable y graba el evento de dominio correspondiente.
 *
 * Referencia a envío y vehículo por id string: no se acopla a shipments ni a fleet.
 *
 * Dimensión de fulfillment (marketplace/dropship, ver docs/marketplace-dropship-roadmap.md §8): la entrega
 * arrastra el `FulfillmentMode` del envío solo como dato (reportes/liquidaciones). Decisión de negocio: cada
 * pedido se despacha igual sin importar la propiedad (OWNED, FBD, DROPSHIP), con un único flujo de escaneos
 * propios: preparación → carga → salida → entrega/fallo. El modo NO cambia el comportamiento del agregado.
 */
final class Delivery extends AggregateRoot
{
    /** Valor de `confirmation` del hecho de entrega cuando un traspaso se cierra con su entrega en tienda. */
    public const string STORE_DROP_CONFIRMATION = 'STORE_DROP';

    /**
     * @param list<ScanEvent> $scans
     */
    private function __construct(
        private readonly DeliveryId $id,
        private readonly string $shipmentId,
        private string $vehicleId,
        private DeliveryStatus $status,
        private array $scans,
        private ?ProofOfDelivery $proofOfDelivery,
        private ?string $failureReason,
        private readonly FulfillmentMode $fulfillmentMode,
    ) {}

    /** Nota libre del intento fallido (contexto o lo que exige el motivo elegido); null si no se dio. */
    private ?string $failureNote = null;

    /** Salida que se le dio al fallo (reprogramar/reintentar/retornar); null si aún no se resolvió. */
    private ?FailureResolution $failureResolution = null;

    /** Quién resolvió la salida del fallo (id de usuario); null si fue automática. */
    private ?string $failureResolvedBy = null;

    /** Fecha objetivo de la reprogramación (YYYY-MM-DD); null si no aplica. */
    private ?string $failureResolutionTargetDate = null;

    /**
     * Bultos ya entregados (acumulado entre lotes). Solo crece: cada POD parcial agrega sus bultos aquí.
     * Permite saber si la próxima entrega cierra el envío o queda parcial.
     *
     * @var list<string>
     */
    private array $deliveredUnitIds = [];

    /**
     * Cobro en destino (COD) capturado con la última prueba de entrega; null si la entrega no cobró. Es la
     * foto del último cobro: el hecho inmutable de cada cobro vive en los eventos `PaymentCollected` (COD
     * parcial: cada lote de POD puede traer el suyo), que es lo que concilia tesorería.
     */
    private ?CollectedPayment $collectedPayment = null;

    /** Cuándo se registró el cobro en destino; null si no hubo. */
    private ?DateTimeImmutable $collectedAt = null;

    /** Cuándo dejó el chofer el pedido en la tienda (entrega en tienda); null si no aplica o aún no pasó. */
    private ?DateTimeImmutable $storeDroppedAt = null;

    /** Tienda (nodo) donde el chofer dejó el pedido. */
    private ?string $storeDropNodeId = null;

    /** Foto de la entrega en tienda, si se subió. */
    private ?string $storeDropPhotoPath = null;

    /**
     * Productos que el chofer declaró que NO pudo dejar en la tienda, con su motivo. Vacío = pedido completo.
     *
     * @var list<MissingUnitDeclaration>
     */
    private array $storeDropMissingUnits = [];

    /** ¿El traspaso se cerró dejando faltantes documentados (conciliación con diferencias o cierre de oficina)? */
    private bool $closedWithShortage = false;

    /** Cuándo se cerró con faltantes; null si no aplica. */
    private ?DateTimeImmutable $shortageClosedAt = null;

    /** Motivo que dio la oficina al cerrar el traspaso a mano; null si lo cerró la conciliación de la tienda. */
    private ?string $shortageCloseReason = null;

    /** Quién de la oficina cerró el traspaso a mano (id de usuario); null si lo cerró la conciliación. */
    private ?string $shortageClosedBy = null;

    /**
     * ENTREGA EN TIENDA: el chofer deja el pedido en la tienda donde el cliente lo va a retirar (o adonde va
     * el traspaso). NO cierra la entrega: sigue abierta hasta la prueba de entrega del mostrador (un traspaso
     * se cierra aparte, con {@see closeByStoreDrop()}). Graba ShipmentDroppedAtStore una sola vez; repetirla
     * solo completa la foto si faltaba. No aplica a una entrega ya cerrada (entregada o fallida), salvo el
     * traspaso que cerró su propia entrega en tienda: ahí repetirla no hace nada.
     *
     * `$missingUnits` son los productos que el chofer NO pudo dejar (faltantes), con su motivo: quedan en la
     * entrega y viajan en el hecho. Un producto se declara una sola vez.
     *
     * @param list<MissingUnitDeclaration> $missingUnits
     */
    public function dropAtStore(string $nodeId, DateTimeImmutable $occurredAt, ?string $photoPath = null, array $missingUnits = []): void
    {
        $nodeId = trim($nodeId);
        if ($nodeId === '') {
            throw ExecutionException::because('la entrega en tienda requiere la tienda');
        }

        $photoPath = $photoPath !== null && trim($photoPath) !== '' ? trim($photoPath) : null;

        // Traspaso ya cerrado por su propia entrega en tienda (entregado, sin prueba de entrega): repetirla es
        // un no-op exitoso que solo completa la foto si faltaba. No reemite ningún hecho.
        if ($this->isClosedByStoreDrop()) {
            $this->storeDropPhotoPath ??= $photoPath;

            return;
        }
        if ($this->status === DeliveryStatus::Delivered || $this->status === DeliveryStatus::Failed) {
            throw ExecutionException::because('la entrega ya está cerrada: no se puede registrar la entrega en tienda');
        }

        $declared = [];
        foreach ($missingUnits as $missing) {
            $declared[$missing->unitId] ??= $missing;
        }
        $declared = array_values($declared);

        if ($this->storeDroppedAt !== null) {
            $this->storeDropPhotoPath ??= $photoPath;
            if ($this->storeDropMissingUnits === []) {
                $this->storeDropMissingUnits = $declared;
            }

            return;
        }

        $this->storeDroppedAt = $occurredAt;
        $this->storeDropNodeId = $nodeId;
        $this->storeDropPhotoPath = $photoPath;
        $this->storeDropMissingUnits = $declared;

        $this->recordEvent(new ShipmentDroppedAtStore(
            $this->id->toString(),
            $this->shipmentId,
            $nodeId,
            $this->vehicleId,
            $occurredAt,
            array_map(static fn (MissingUnitDeclaration $missing): array => $missing->toArray(), $declared),
        ));
    }

    /**
     * CIERRE DE UN TRASPASO: para un traspaso interno no hay cliente que firme, así que la entrega en tienda
     * en SU nodo destino ES la entrega. Pasa a Delivered y graba el mismo hecho de entrega que el resto del
     * sistema (ShipmentDelivered), sin prueba de entrega (ni foto ni firma obligatorias).
     *
     * Quién decide que el envío es un traspaso y que la tienda es su destino es la capa de aplicación: el
     * agregado solo cuida sus invariantes. No cierra (devuelve false) si no hay entrega en tienda registrada,
     * si la entrega ya está cerrada (entregada o fallida) o si el chofer declaró faltantes; en este último
     * caso solo cierra cuando la tienda concilió la recepción (`$receptionReconciled`): la conciliación es el
     * acuse formal de la tienda, sea completa o con diferencias.
     *
     * `$shortageUnitIds` son los productos que quedaron como faltantes al conciliar con diferencias: si hay
     * alguno, el traspaso se cierra CON FALTANTES (el hecho lo dice y no los cuenta como entregados). Los
     * faltantes se siguen por el reporte de discrepancias, no manteniendo el envío abierto.
     *
     * Idempotente: sobre una entrega ya cerrada no cambia nada ni reemite el hecho.
     *
     * @param list<string> $unitIds         productos del envío (informativo, viaja en el hecho)
     * @param list<string> $shortageUnitIds productos que no llegaron (cierre con faltantes)
     */
    public function closeByStoreDrop(DateTimeImmutable $deliveredAt, array $unitIds = [], bool $receptionReconciled = false, array $shortageUnitIds = []): bool
    {
        if ($this->storeDroppedAt === null) {
            return false;
        }
        if ($this->status === DeliveryStatus::Delivered || $this->status === DeliveryStatus::Failed) {
            return false;
        }
        if ($this->storeDropMissingUnits !== [] && !$receptionReconciled) {
            return false;
        }

        $this->deliverByStoreDrop($deliveredAt, $unitIds, $shortageUnitIds);

        return true;
    }

    /**
     * CIERRE MANUAL DE OFICINA de un traspaso con faltantes que la tienda nunca concilió: el traspaso quedó
     * en su tienda con productos faltantes declarados por el chofer y nadie más lo va a cerrar. La oficina lo
     * da por entregado con un motivo; los faltantes quedan documentados y viajan en el hecho de entrega.
     *
     * Quién decide que el envío es un traspaso y que la tienda es su destino es la capa de aplicación.
     * Idempotente: sobre una entrega ya entregada devuelve false sin cambiar nada ni reemitir el hecho.
     *
     * @param list<string> $unitIds productos del envío (informativo, viaja en el hecho)
     */
    public function closeTransferWithShortage(DateTimeImmutable $closedAt, string $reason, string $closedBy, array $unitIds = []): bool
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ExecutionException::because('el cierre del traspaso con faltantes requiere el motivo');
        }
        if ($this->status === DeliveryStatus::Delivered) {
            return false;
        }
        if ($this->status === DeliveryStatus::Failed) {
            throw ExecutionException::because('la entrega está cerrada como fallida: no se puede cerrar el traspaso');
        }
        if ($this->storeDroppedAt === null) {
            throw ExecutionException::because('el traspaso todavía no tiene la entrega en tienda registrada');
        }
        if ($this->storeDropMissingUnits === []) {
            throw ExecutionException::because('el traspaso no tiene faltantes declarados: se cierra con la entrega en tienda, no con el cierre de oficina');
        }

        $closedBy = trim($closedBy);
        $this->shortageCloseReason = $reason;
        $this->shortageClosedBy = $closedBy !== '' ? $closedBy : null;

        $this->deliverByStoreDrop(
            $closedAt,
            $unitIds,
            array_map(static fn (MissingUnitDeclaration $missing): string => $missing->unitId, $this->storeDropMissingUnits),
        );

        return true;
    }

    /**
     * Deja el traspaso entregado por su entrega en tienda y graba el hecho de entrega. Con faltantes, los
     * marca en la entrega y en el hecho, y no los cuenta entre los productos entregados.
     *
     * @param list<string> $unitIds
     * @param list<string> $shortageUnitIds
     */
    private function deliverByStoreDrop(DateTimeImmutable $deliveredAt, array $unitIds, array $shortageUnitIds): void
    {
        $shortage = self::distinctIds($shortageUnitIds);
        $units = array_values(array_diff(self::distinctIds($unitIds), $shortage));

        $this->status = DeliveryStatus::Delivered;
        if ($shortage !== []) {
            $this->closedWithShortage = true;
            $this->shortageClosedAt = $deliveredAt;
        }

        $this->recordEvent(new ShipmentDelivered(
            $this->id->toString(),
            $this->shipmentId,
            self::STORE_DROP_CONFIRMATION,
            null,
            $deliveredAt,
            $units,
            [],
            $shortage !== [],
            $shortage,
        ));
    }

    /**
     * Ids sin vacíos ni repetidos, en el orden recibido.
     *
     * @param  list<string> $ids
     * @return list<string>
     */
    private static function distinctIds(array $ids): array
    {
        $distinct = [];
        foreach ($ids as $id) {
            $trimmed = trim($id);
            if ($trimmed !== '' && !in_array($trimmed, $distinct, true)) {
                $distinct[] = $trimmed;
            }
        }

        return $distinct;
    }

    /**
     * Repone el cierre con faltantes al reconstituir desde la persistencia (sin grabar eventos).
     */
    public function restoreShortageClosure(bool $closedWithShortage, ?DateTimeImmutable $closedAt, ?string $reason, ?string $closedBy): void
    {
        $this->closedWithShortage = $closedWithShortage;
        $this->shortageClosedAt = $closedAt;
        $this->shortageCloseReason = $reason;
        $this->shortageClosedBy = $closedBy;
    }

    /** ¿El traspaso se cerró dejando faltantes documentados? */
    public function isClosedWithShortage(): bool
    {
        return $this->closedWithShortage;
    }

    public function shortageClosedAt(): ?DateTimeImmutable
    {
        return $this->shortageClosedAt;
    }

    /** Motivo del cierre manual de oficina; null si no hubo (o lo cerró la conciliación de la tienda). */
    public function shortageCloseReason(): ?string
    {
        return $this->shortageCloseReason;
    }

    /** Usuario de oficina que cerró el traspaso a mano; null si no aplica. */
    public function shortageClosedBy(): ?string
    {
        return $this->shortageClosedBy;
    }

    /**
     * ¿La entrega quedó entregada por su entrega en tienda, sin prueba de entrega? Solo le pasa a un traspaso:
     * un pedido de cliente siempre se cierra con la prueba de entrega (domicilio o mostrador).
     */
    public function isClosedByStoreDrop(): bool
    {
        return $this->status === DeliveryStatus::Delivered
            && $this->storeDroppedAt !== null
            && $this->proofOfDelivery === null;
    }

    /**
     * Repone la entrega en tienda al reconstituir desde la persistencia (sin grabar eventos).
     *
     * @param list<MissingUnitDeclaration> $missingUnits
     */
    public function restoreStoreDrop(?DateTimeImmutable $droppedAt, ?string $nodeId, ?string $photoPath, array $missingUnits = []): void
    {
        $this->storeDroppedAt = $droppedAt;
        $this->storeDropNodeId = $nodeId;
        $this->storeDropPhotoPath = $photoPath;
        $this->storeDropMissingUnits = $missingUnits;
    }

    /**
     * Productos que el chofer declaró que no pudo dejar en la tienda (faltantes de la entrega en tienda).
     *
     * @return list<MissingUnitDeclaration>
     */
    public function storeDropMissingUnits(): array
    {
        return $this->storeDropMissingUnits;
    }

    public function storeDroppedAt(): ?DateTimeImmutable
    {
        return $this->storeDroppedAt;
    }

    public function storeDropNodeId(): ?string
    {
        return $this->storeDropNodeId;
    }

    public function storeDropPhotoPath(): ?string
    {
        return $this->storeDropPhotoPath;
    }

    /**
     * Named constructor: abre una entrega nueva en estado Pending, sin escaneos todavía.
     *
     * Por defecto es OWNED (retail). `$fulfillmentMode` permite registrarla como FBD o DROPSHIP; es solo un
     * dato para reportes: las tres ejecutan exactamente el mismo flujo.
     */
    public static function start(
        DeliveryId $id,
        string $shipmentId,
        string $vehicleId,
        FulfillmentMode $fulfillmentMode = FulfillmentMode::Owned,
    ): self {
        if (trim($shipmentId) === '') {
            throw ExecutionException::because('la entrega requiere el id del envío');
        }
        if (trim($vehicleId) === '') {
            throw ExecutionException::because('la entrega requiere el id del vehículo');
        }

        return new self(
            $id,
            $shipmentId,
            $vehicleId,
            DeliveryStatus::Pending,
            [],
            null,
            null,
            $fulfillmentMode,
        );
    }

    /**
     * Abre la entrega al ASIGNAR el camión de reparto (flujo vigente: asignar vehículo = preparar). Igual
     * que `start`, pero graba `DeliveryOpened`: el envío entra en ejecución y sale del worklist "por
     * preparar" (shipments avanza PLANNED/RECEIVED → IN_EXECUTION al consumir ese hecho). El flujo viejo del
     * escaneo de preparación sigue usando `start` (su `ShipmentPrepared` hace el mismo avance).
     */
    public static function open(
        DeliveryId $id,
        string $shipmentId,
        string $vehicleId,
        FulfillmentMode $fulfillmentMode,
        DateTimeImmutable $occurredAt,
    ): self {
        $delivery = self::start($id, $shipmentId, $vehicleId, $fulfillmentMode);
        // Abre en LOADED (no Pending): el app ya no manda escaneos de preparación ni de carga, así que la
        // entrega queda lista para el POD directo (Loaded → Delivered) y para salida/recepción/fallo, sin
        // clavarse en Pending. Solo graba DeliveryOpened (el envío avanza a IN_EXECUTION); NO emite
        // ShipmentPrepared/ShipmentLoaded, para no disparar notificaciones de "preparando/en camino" antes
        // de tiempo (la pantalla de carga, si manda escaneos, sigue válida: Loaded → Loaded).
        $delivery->status = DeliveryStatus::Loaded;
        $delivery->recordEvent(new DeliveryOpened(
            $id->toString(),
            $delivery->shipmentId,
            $delivery->vehicleId,
            $occurredAt,
        ));

        return $delivery;
    }

    /**
     * Abre una entrega de MOSTRADOR: el cliente retira el pedido en la tienda y el personal se lo entrega
     * (retiro en tienda). No hay camión ni ruta, así que la entrega no lleva vehículo. Abre en LOADED, igual
     * que {@see open()}, para que la prueba de entrega la cierre directo (Loaded → Delivered).
     */
    public static function openAtCounter(
        DeliveryId $id,
        string $shipmentId,
        FulfillmentMode $fulfillmentMode,
        DateTimeImmutable $occurredAt,
    ): self {
        if (trim($shipmentId) === '') {
            throw ExecutionException::because('la entrega requiere el id del envío');
        }

        $delivery = new self($id, $shipmentId, '', DeliveryStatus::Loaded, [], null, null, $fulfillmentMode);
        $delivery->recordEvent(new DeliveryOpened($id->toString(), $shipmentId, '', $occurredAt));

        return $delivery;
    }

    /** ¿Es una entrega de mostrador (sin vehículo)? */
    public function isCounterHandover(): bool
    {
        return trim($this->vehicleId) === '';
    }

    /**
     * Reconstituye el agregado desde la persistencia, sin grabar eventos (no es un hecho nuevo).
     *
     * @param list<ScanEvent> $scans
     */
    public static function reconstitute(
        DeliveryId $id,
        string $shipmentId,
        string $vehicleId,
        DeliveryStatus $status,
        array $scans,
        ?ProofOfDelivery $proofOfDelivery,
        ?string $failureReason,
        FulfillmentMode $fulfillmentMode = FulfillmentMode::Owned,
    ): self {
        return new self(
            $id,
            $shipmentId,
            $vehicleId,
            $status,
            array_values($scans),
            $proofOfDelivery,
            $failureReason,
            $fulfillmentMode,
        );
    }

    /**
     * Escaneo de preparación de un bulto (EAN → etiqueta → carril). Se puede escanear varios bultos;
     * el primero mueve la entrega a Prepared y graba ShipmentPrepared.
     */
    public function recordPreparationScan(
        string $unitId,
        GeoPoint $geo,
        DeviceContext $device,
        DateTimeImmutable $occurredAt,
        string $idempotencyKey,
    ): void {
        if ($this->isDuplicate($idempotencyKey)) {
            return;
        }

        $this->guardTransition([DeliveryStatus::Pending, DeliveryStatus::Prepared], 'Prepared');

        $this->appendScan(ScanType::Preparation, $unitId, $geo, $device, $occurredAt, $idempotencyKey);

        // Señal liviana POR BULTO: cada escaneo de preparación emite su propio hecho, para que los
        // observadores de tiempo real reflejen en vivo cada bulto ya preparado (no solo el primero).
        $this->recordEvent(new UnitPrepared(
            $this->id->toString(),
            $this->shipmentId,
            $this->vehicleId,
            $unitId,
            $occurredAt,
        ));

        if ($this->status === DeliveryStatus::Pending) {
            $this->status = DeliveryStatus::Prepared;
            $this->recordEvent(new ShipmentPrepared(
                $this->id->toString(),
                $this->shipmentId,
                $this->vehicleId,
                $unitId,
                $occurredAt,
            ));
        }
    }

    /**
     * Escaneo de carga validada de un bulto al vehículo. El primero mueve a Loaded y graba
     * ShipmentLoaded.
     */
    public function recordLoadScan(
        string $unitId,
        GeoPoint $geo,
        DeviceContext $device,
        DateTimeImmutable $occurredAt,
        string $idempotencyKey,
    ): void {
        if ($this->isDuplicate($idempotencyKey)) {
            return;
        }

        $this->guardTransition([DeliveryStatus::Prepared, DeliveryStatus::Loaded], 'Loaded');

        $this->appendScan(ScanType::Load, $unitId, $geo, $device, $occurredAt, $idempotencyKey);

        // Señal liviana POR BULTO: cada escaneo de carga emite su propio hecho, para que el andén vea en vivo
        // cada bulto ya subido al camión (no solo el primero).
        $this->recordEvent(new UnitLoaded(
            $this->id->toString(),
            $this->shipmentId,
            $this->vehicleId,
            $unitId,
            $occurredAt,
        ));

        if ($this->status === DeliveryStatus::Prepared) {
            $this->status = DeliveryStatus::Loaded;
            $this->recordEvent(new ShipmentLoaded(
                $this->id->toString(),
                $this->shipmentId,
                $this->vehicleId,
                $unitId,
                $occurredAt,
            ));
        }
    }

    /**
     * El camión SALIÓ: el chofer inició la ruta. Transición Loaded → InTransit; graba ShipmentDeparted
     * (separa «cargada» de «en camino»). Idempotente: si la entrega ya salió o está resuelta, no hace nada.
     */
    public function markDeparted(DateTimeImmutable $occurredAt): void
    {
        // Ya en tránsito o resuelta: la salida ya ocurrió (o no aplica). Idempotente, sin reemitir.
        if ($this->status !== DeliveryStatus::Loaded) {
            return;
        }

        $this->status = DeliveryStatus::InTransit;
        $this->recordEvent(new ShipmentDeparted(
            $this->id->toString(),
            $this->shipmentId,
            $this->vehicleId,
            $occurredAt,
        ));
    }

    /**
     * Prueba de entrega en el punto del cliente. Transición terminal a Delivered; graba
     * ShipmentDelivered. El unitId referencia el bulto o el envío entregado. El GPS es opcional (null =
     * sin señal; nunca 0,0).
     */
    public function recordProofOfDelivery(
        string $unitId,
        ProofOfDelivery $proof,
        ?GeoPoint $geo,
        DeviceContext $device,
        DateTimeImmutable $occurredAt,
        string $idempotencyKey,
        ?CollectedPayment $payment = null,
    ): void {
        $this->recordProofOfDeliveryForUnits([$unitId], $proof, $geo, $device, $occurredAt, $idempotencyKey, 0, $payment);
    }

    /**
     * Prueba de entrega en LOTE: una sola confirmación/firma/GPS entrega los bultos dados. Con
     * `$totalUnitsInShipment > 0`, la entrega se cierra SOLO si TODOS los bultos del envío fueron
     * entregados (acumulado entre lotes); si quedan pendientes, pasa a PartiallyDelivered y sigue
     * abierta para recibir más PODs.
     *
     * Sin `$totalUnitsInShipment` (o 0): comportamiento LEGADO, cierra la entrega completa.
     *
     * Deja un escaneo inmutable por bulto: el primero con la clave de idempotencia del lote y los demás con
     * una clave derivada (`{clave}:{bulto}`), así el índice único de la base sigue respaldando el reintento.
     * Idempotente por la clave del lote: reenviar el mismo lote no duplica nada ni reemite el evento.
     *
     * COBRO EN DESTINO (COD): si viene `$payment`, además de la entrega el agregado graba un hecho
     * `PaymentCollected` (el cliente pagó al recibir). COD parcial: cada lote de POD puede traer su propio
     * cobro; cada uno emite su evento. Idempotente: un POD reintentado (misma clave o ya entregado) no
     * vuelve a cobrar.
     *
     * @param list<string> $unitIds              bultos entregados en ESTE lote (al menos uno; sin repetidos)
     * @param int          $totalUnitsInShipment total de bultos del envío (0 = desconocido, cierre legado)
     */
    public function recordProofOfDeliveryForUnits(
        array $unitIds,
        ProofOfDelivery $proof,
        ?GeoPoint $geo,
        DeviceContext $device,
        DateTimeImmutable $occurredAt,
        string $idempotencyKey,
        int $totalUnitsInShipment = 0,
        ?CollectedPayment $payment = null,
    ): void {
        if ($this->isDuplicate($idempotencyKey)) {
            return;
        }

        // Idempotente a nivel de ESTADO: si la entrega YA está entregada, un POD reintentado —incluso con
        // OTRA clave de idempotencia, como cuando la cola offline del app reencola con una clave nueva— es
        // un no-op EXITOSO, no un error de transición ("transición inválida a Delivered desde DELIVERED").
        // Así un reintento no figura como fallo en la cola del teléfono.
        if ($this->status === DeliveryStatus::Delivered) {
            return;
        }

        $units = $this->sanitizeUnitIds($unitIds);

        // Acepta también Pending/Prepared además de Loaded/InTransit: en el flujo vigente (sin escaneos de
        // preparación/carga en el app) una entrega abierta puede estar todavía en Pending/Prepared y aun así
        // debe poder entregarse. PartiallyDelivered admite otro lote de POD.
        $this->guardTransition(
            [DeliveryStatus::Pending, DeliveryStatus::Prepared, DeliveryStatus::Loaded, DeliveryStatus::InTransit, DeliveryStatus::PartiallyDelivered],
            'Delivered',
        );

        foreach ($units as $index => $unitId) {
            $key = $index === 0 ? $idempotencyKey : self::derivedKey($idempotencyKey, $unitId);
            $this->appendScan(ScanType::ProofOfDelivery, $unitId, $geo, $device, $occurredAt, $key);
        }

        $this->accumulateDelivered($units);
        $this->proofOfDelivery = $proof;
        $this->applyDeliveryOutcome($proof, $units, $occurredAt, $totalUnitsInShipment);

        if ($payment !== null) {
            $this->collectPayment($payment, $device, $occurredAt);
        }
    }

    /**
     * Registra el cobro en destino (COD) de este lote de POD: guarda la foto del cobro y graba el hecho
     * inmutable `PaymentCollected`. `order_reference`/`carrier_id` van null (la entrega no los conoce; los
     * resuelve el consumidor). El usuario y el dispositivo salen del escaneo del POD.
     */
    private function collectPayment(CollectedPayment $payment, DeviceContext $device, DateTimeImmutable $occurredAt): void
    {
        $this->collectedPayment = $payment;
        $this->collectedAt = $occurredAt;

        $this->recordEvent(new PaymentCollected(
            $this->id->toString(),
            $this->shipmentId,
            null,
            $payment->method->value,
            $payment->amountCents,
            $payment->currency,
            $device->userId,
            $device->deviceId,
            $this->fulfillmentMode->value,
            null,
            $occurredAt,
        ));
    }

    /** Cobro en destino (COD) de la última prueba de entrega; null si la entrega no cobró. */
    public function collectedPayment(): ?CollectedPayment
    {
        return $this->collectedPayment;
    }

    /** Cuándo se registró el cobro en destino; null si no hubo. */
    public function collectedAt(): ?DateTimeImmutable
    {
        return $this->collectedAt;
    }

    /**
     * Repone el cobro en destino al reconstituir desde la persistencia (sin grabar eventos).
     */
    public function restoreCollectedPayment(?CollectedPayment $payment, ?DateTimeImmutable $collectedAt): void
    {
        $this->collectedPayment = $payment;
        $this->collectedAt = $payment !== null ? $collectedAt : null;
    }

    /**
     * @param  list<string> $rawIds
     * @return list<string>
     */
    private function sanitizeUnitIds(array $rawIds): array
    {
        $units = [];
        foreach ($rawIds as $unitId) {
            $trimmed = trim($unitId);
            if ($trimmed !== '' && !in_array($trimmed, $units, true)) {
                $units[] = $trimmed;
            }
        }
        if ($units === []) {
            throw ExecutionException::because('la prueba de entrega requiere al menos un producto (unitId)');
        }

        return $units;
    }

    /** @param list<string> $units */
    private function accumulateDelivered(array $units): void
    {
        foreach ($units as $unitId) {
            if (!in_array($unitId, $this->deliveredUnitIds, true)) {
                $this->deliveredUnitIds[] = $unitId;
            }
        }
    }

    /** @param list<string> $batchUnits */
    private function applyDeliveryOutcome(
        ProofOfDelivery $proof,
        array $batchUnits,
        DateTimeImmutable $occurredAt,
        int $totalUnitsInShipment,
    ): void {
        $isPartial = $totalUnitsInShipment > 0 && count($this->deliveredUnitIds) < $totalUnitsInShipment;

        if ($isPartial) {
            $this->status = DeliveryStatus::PartiallyDelivered;
            $this->recordEvent(new ShipmentPartiallyDelivered(
                $this->id->toString(),
                $this->shipmentId,
                $proof->confirmation,
                $proof->photoUrl,
                $occurredAt,
                $batchUnits,
                $this->deliveredUnitIds,
                $totalUnitsInShipment,
                $proof->evidenceIds,
            ));
        } else {
            $this->status = DeliveryStatus::Delivered;
            $this->recordEvent(new ShipmentDelivered(
                $this->id->toString(),
                $this->shipmentId,
                $proof->confirmation,
                $proof->photoUrl,
                $occurredAt,
                $this->deliveredUnitIds,
                $proof->evidenceIds,
            ));
        }
    }

    /**
     * Intento de entrega fallido, con motivo tipificado. Transición terminal a Failed; graba
     * DeliveryFailed. El escaneo deja la evidencia (GPS, dispositivo, hora) del intento.
     */
    public function recordFailed(
        string $reason,
        ?string $note,
        string $unitId,
        GeoPoint $geo,
        DeviceContext $device,
        DateTimeImmutable $occurredAt,
        string $idempotencyKey,
    ): void {
        if ($this->isDuplicate($idempotencyKey)) {
            return;
        }

        // Mismo criterio que la entrega: un intento fallido también vale desde Pending/Prepared (flujo sin
        // escaneos de preparación/carga en el app) y desatasca las entregas ya abiertas en PENDING.
        // PartiallyDelivered: los bultos restantes pueden fallar (el chofer no puede entregarlos).
        $this->guardTransition(
            [DeliveryStatus::Pending, DeliveryStatus::Prepared, DeliveryStatus::Loaded, DeliveryStatus::InTransit, DeliveryStatus::PartiallyDelivered],
            'Failed',
        );

        $this->appendScan(ScanType::ProofOfDelivery, $unitId, $geo, $device, $occurredAt, $idempotencyKey);

        // El motivo es un code del catálogo CONFIGURABLE (ya no un enum fijo): el dominio lo guarda tal cual;
        // la validación contra el catálogo activo la hace el handler antes de llegar aquí.
        $cleanNote = $note !== null && trim($note) !== '' ? trim($note) : null;
        $this->status = DeliveryStatus::Failed;
        $this->failureReason = $reason;
        $this->failureNote = $cleanNote;
        $this->recordEvent(new DeliveryFailed(
            $this->id->toString(),
            $this->shipmentId,
            $reason,
            $occurredAt,
            $cleanNote,
        ));
    }

    /**
     * Resuelve la salida de una entrega fallida: qué pasa con el envío después del fallo.
     *
     * Solo vale sobre entregas en estado Failed y sin resolución previa (idempotente: si ya tiene la MISMA
     * resolución, no-op). La resolución no cambia el estado (sigue Failed); lo que cambia es la decisión
     * de operación para el envío, que los contextos de tracking/shipments/notifications recogen del outbox.
     *
     * - RESCHEDULED: `$targetDate` obligatoria (a qué día se reprograma).
     * - RETRY_TODAY: se reintenta en la misma jornada.
     * - RETURN_TO_WAREHOUSE: el envío regresa al almacén.
     */
    public function resolveFailure(
        FailureResolution $resolution,
        ?string $targetDate,
        ?string $resolvedBy,
        DateTimeImmutable $at,
    ): void {
        if ($this->status !== DeliveryStatus::Failed) {
            throw ExecutionException::because("solo una entrega fallida puede resolverse (actual: {$this->status->value})");
        }

        if ($this->failureResolution === $resolution) {
            return;
        }

        if ($this->failureResolution !== null) {
            throw ExecutionException::because(
                "la entrega ya tiene resolución ({$this->failureResolution->value}); no se puede cambiar a {$resolution->value}",
            );
        }

        if ($resolution === FailureResolution::Rescheduled && ($targetDate === null || trim($targetDate) === '')) {
            throw ExecutionException::because('la reprogramación requiere una fecha objetivo (target_date)');
        }

        $this->failureResolution = $resolution;
        $this->failureResolvedBy = $resolvedBy;
        $this->failureResolutionTargetDate = $resolution === FailureResolution::Rescheduled ? trim((string) $targetDate) : null;

        $this->recordEvent(new DeliveryFailureResolved(
            $this->id->toString(),
            $this->shipmentId,
            $resolution->value,
            $this->failureReason ?? 'unknown',
            $this->failureResolutionTargetDate,
            $resolvedBy,
            $at,
        ));
    }

    public function failureResolution(): ?FailureResolution
    {
        return $this->failureResolution;
    }

    public function failureResolvedBy(): ?string
    {
        return $this->failureResolvedBy;
    }

    public function failureResolutionTargetDate(): ?string
    {
        return $this->failureResolutionTargetDate;
    }

    /**
     * Descarga guiada de un bulto en una parada (nodo o punto de la ruta): qué baja y dónde. No es el
     * desenlace de la entrega; confirma/mantiene la entrega en InTransit y graba ShipmentUnloaded.
     *
     * Se puede descargar en varias paradas; cada descarga deja su escaneo inmutable con GPS y hora.
     */
    public function recordUnloadScan(
        string $nodeId,
        string $unitId,
        GeoPoint $geo,
        DeviceContext $device,
        DateTimeImmutable $occurredAt,
        string $idempotencyKey,
    ): void {
        if ($this->isDuplicate($idempotencyKey)) {
            return;
        }

        if (trim($nodeId) === '') {
            throw ExecutionException::because('la descarga guiada requiere el id de la parada (nodo)');
        }

        $this->guardTransition([DeliveryStatus::Loaded, DeliveryStatus::InTransit], 'InTransit');

        $this->appendScan(ScanType::Unload, $unitId, $geo, $device, $occurredAt, $idempotencyKey);

        $this->status = DeliveryStatus::InTransit;
        $this->recordEvent(new ShipmentUnloaded(
            $this->id->toString(),
            $this->shipmentId,
            $nodeId,
            $unitId,
            $occurredAt,
        ));
    }

    /**
     * Recepción de un bulto en un nodo logístico (paso por nodo). Pone/confirma la entrega en
     * InTransit y graba NodeReceptionRecorded.
     */
    public function recordNodeReception(
        string $nodeId,
        string $unitId,
        GeoPoint $geo,
        DeviceContext $device,
        DateTimeImmutable $occurredAt,
        string $idempotencyKey,
    ): void {
        if ($this->isDuplicate($idempotencyKey)) {
            return;
        }

        if (trim($nodeId) === '') {
            throw ExecutionException::because('la recepción en nodo requiere el id del nodo');
        }

        $this->guardTransition([DeliveryStatus::Loaded, DeliveryStatus::InTransit], 'InTransit');

        $this->appendScan(ScanType::NodeReception, $unitId, $geo, $device, $occurredAt, $idempotencyKey);

        $this->status = DeliveryStatus::InTransit;
        $this->recordEvent(new NodeReceptionRecorded(
            $this->id->toString(),
            $this->shipmentId,
            $nodeId,
            $unitId,
            $occurredAt,
        ));
    }

    /**
     * CIERRE DE UN TRAMO en un nodo INTERMEDIO del itinerario multi-tramo: llegar a un `to_node_id` que no es
     * el destino final NO es la entrega. Cierra el tramo (graba ShipmentLegClosed) y deja la entrega ABIERTA
     * para que siga el próximo tramo. Quién decide que el nodo es intermedio es la capa de aplicación (lee el
     * itinerario); el agregado solo cuida su invariante: no toca una entrega ya cerrada.
     *
     * `$seq` es la posición del tramo cerrado (tabla shipment_legs); informativo para el consumidor.
     */
    public function closeLegAtHub(int $seq, string $nodeId, DateTimeImmutable $occurredAt): void
    {
        $nodeId = trim($nodeId);
        if ($nodeId === '') {
            throw ExecutionException::because('el cierre de tramo requiere el nodo');
        }

        // Entrega ya resuelta: no hay tramo que cerrar (idempotente, sin reemitir).
        if ($this->status === DeliveryStatus::Delivered || $this->status === DeliveryStatus::Failed) {
            return;
        }

        $this->recordEvent(new ShipmentLegClosed(
            $this->id->toString(),
            $this->shipmentId,
            $seq,
            $nodeId,
            $occurredAt,
        ));
    }

    /**
     * HANDOFF a la transportadora: NUESTRO lado dejó la carga en el almacén de la transportadora (nodo
     * `carrier_hub`). Decisión del dueño: el "entregado a transportadora" se marca con este escaneo propio,
     * NO cuando el tercero arranca. Efecto: cierra el tramo de flota propia (ShipmentLegClosed) y declara que
     * la carga pasó a manos del tercero (ShipmentHandedToCarrier). NO marca la entrega como Delivered: el
     * envío sigue su recorrido con la transportadora.
     *
     * Idempotente por idempotencyKey (reintento offline no duplica) y también a nivel de ESTADO: sobre una
     * entrega ya cerrada (entregada o fallida) es un no-op que no reemite nada. `$legSeq` es el tramo de flota
     * propia que se cierra; `$carrierId` puede ser null si el tramo todavía no tiene transportadora.
     */
    public function recordCarrierHandoff(
        string $carrierHubNodeId,
        ?string $carrierId,
        int $legSeq,
        ?GeoPoint $geo,
        DeviceContext $device,
        DateTimeImmutable $occurredAt,
        string $idempotencyKey,
    ): void {
        if ($this->isDuplicate($idempotencyKey)) {
            return;
        }

        $carrierHubNodeId = trim($carrierHubNodeId);
        if ($carrierHubNodeId === '') {
            throw ExecutionException::because('la entrega a la transportadora requiere el almacén de la transportadora (nodo)');
        }

        // Entrega ya resuelta: el envío no se puede volver a entregar a la transportadora (idempotente).
        if ($this->status === DeliveryStatus::Delivered || $this->status === DeliveryStatus::Failed) {
            return;
        }

        $carrierId = $carrierId !== null && trim($carrierId) !== '' ? trim($carrierId) : null;

        // Escaneo inmutable del handoff (append-only). El bulto de referencia es el propio envío: se entrega el
        // envío completo a la transportadora, no un bulto suelto.
        $this->appendScan(ScanType::Handoff, $this->shipmentId, $geo, $device, $occurredAt, $idempotencyKey);

        // Cierra el tramo de flota propia...
        $this->recordEvent(new ShipmentLegClosed(
            $this->id->toString(),
            $this->shipmentId,
            $legSeq,
            $carrierHubNodeId,
            $occurredAt,
        ));
        // ...y declara el pase al tercero. El envío sigue abierto (no es Delivered).
        $this->recordEvent(new ShipmentHandedToCarrier(
            $this->id->toString(),
            $this->shipmentId,
            $carrierId,
            $carrierHubNodeId,
            $occurredAt,
        ));
    }

    /**
     * Punto GPS de tránsito (breadcrumb): posición del camión en ruta entre paradas. Es TELEMETRÍA pura,
     * no un hito de la máquina de estados: no valida transición, no cambia el estado ni graba evento de
     * negocio; solo agrega el escaneo inmutable para reconstruir el recorrido real en el mapa. Idempotente
     * por clave, igual que el resto de escaneos.
     */
    public function recordTransitPing(
        string $unitId,
        GeoPoint $geo,
        DeviceContext $device,
        DateTimeImmutable $occurredAt,
        string $idempotencyKey,
    ): void {
        if ($this->isDuplicate($idempotencyKey)) {
            return;
        }

        $this->appendScan(ScanType::InTransit, $unitId, $geo, $device, $occurredAt, $idempotencyKey);
    }

    public function id(): DeliveryId
    {
        return $this->id;
    }

    public function shipmentId(): string
    {
        return $this->shipmentId;
    }

    public function vehicleId(): string
    {
        return $this->vehicleId;
    }

    public function status(): DeliveryStatus
    {
        return $this->status;
    }

    /**
     * @return list<ScanEvent>
     */
    public function scans(): array
    {
        return $this->scans;
    }

    public function proofOfDelivery(): ?ProofOfDelivery
    {
        return $this->proofOfDelivery;
    }

    /**
     * Liga fotos a una entrega YA entregada cuya foto llegó después (opción A: POD asíncrono). Solo tiene
     * efecto si la entrega está DELIVERED y hay fotos nuevas que agregar; devuelve true si algo cambió, para
     * que el repositorio guarde solo cuando corresponde. Idempotente: reenviar la misma foto no cambia nada.
     *
     * @param list<string> $paths
     */
    public function attachPodPhotos(array $paths): bool
    {
        if ($this->status !== DeliveryStatus::Delivered || $this->proofOfDelivery === null || $paths === []) {
            return false;
        }

        $updated = $this->proofOfDelivery->withPhotos($paths);
        if ($updated->equals($this->proofOfDelivery)) {
            return false;
        }

        $this->proofOfDelivery = $updated;

        return true;
    }

    /**
     * Mueve la entrega al camión nuevo (el pedido pasa al ÚLTIMO camión asignado y ESE chofer lo entrega).
     * Regla del dueño — NUNCA perder una entrega REAL: si ya está entregada (DELIVERED) o fallida (FAILED),
     * NO se mueve (se respeta el POD/desenlace ya registrado). Solo se mueve mientras está en curso
     * (Pending/Prepared/Loaded/InTransit). Idempotente: mismo camión o id vacío → no hace nada.
     *
     * Devuelve true si realmente cambió (para que el repositorio guarde y se grabe el evento de auditoría).
     */
    public function reassignVehicle(string $newVehicleId, DateTimeImmutable $occurredAt): bool
    {
        $newVehicleId = trim($newVehicleId);

        // Una entrega completamente entregada o fallida no se reasigna. PartiallyDelivered SÍ se
        // puede reasignar (quedan bultos por entregar, otro camión los lleva).
        if ($this->status === DeliveryStatus::Delivered || $this->status === DeliveryStatus::Failed) {
            return false;
        }
        if ($newVehicleId === '' || $newVehicleId === $this->vehicleId) {
            return false;
        }

        $fromVehicleId = $this->vehicleId;
        $this->vehicleId = $newVehicleId;
        $this->recordEvent(new DeliveryVehicleReassigned(
            $this->id->toString(),
            $this->shipmentId,
            $fromVehicleId,
            $newVehicleId,
            $occurredAt,
        ));

        return true;
    }

    /**
     * ¿La entrega se cerró sin foto y sigue esperándola? (DELIVERED sin path ni evidencia ligada).
     */
    public function isPendingPhoto(): bool
    {
        return $this->status === DeliveryStatus::Delivered
            && $this->proofOfDelivery !== null
            && $this->proofOfDelivery->lacksPhoto();
    }

    /**
     * Bultos ya entregados (acumulado entre lotes de POD). Vacío si ninguno fue entregado.
     *
     * @return list<string>
     */
    public function deliveredUnitIds(): array
    {
        return $this->deliveredUnitIds;
    }

    /**
     * Repone los bultos entregados al reconstituir desde la persistencia (sin grabar eventos).
     *
     * @param list<string> $unitIds
     */
    public function restoreDeliveredUnits(array $unitIds): void
    {
        $this->deliveredUnitIds = array_values($unitIds);
    }

    public function failureReason(): ?string
    {
        return $this->failureReason;
    }

    public function failureNote(): ?string
    {
        return $this->failureNote;
    }

    /**
     * Restaura la nota del fallo al rehidratar desde persistencia (no graba evento).
     */
    public function restoreFailureNote(?string $note): void
    {
        $this->failureNote = $note !== null && trim($note) !== '' ? trim($note) : null;
    }

    /**
     * Restaura la resolución del fallo al rehidratar desde persistencia (no graba evento).
     */
    public function restoreFailureResolution(?FailureResolution $resolution, ?string $resolvedBy, ?string $targetDate): void
    {
        $this->failureResolution = $resolution;
        $this->failureResolvedBy = $resolvedBy;
        $this->failureResolutionTargetDate = $targetDate;
    }

    public function fulfillmentMode(): FulfillmentMode
    {
        return $this->fulfillmentMode;
    }

    /**
     * ¿Ya se registró un escaneo con esta clave de idempotencia? Base de la idempotencia offline.
     */
    private function isDuplicate(string $idempotencyKey): bool
    {
        foreach ($this->scans as $scan) {
            if ($scan->idempotencyKey === $idempotencyKey) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<DeliveryStatus> $allowed
     */
    private function guardTransition(array $allowed, string $target): void
    {
        if (!in_array($this->status, $allowed, true)) {
            // La comparación es por IDENTIDAD de enum (no por string), así que ya es inmune a mayúsculas:
            // "Delivered" y "DELIVERED" son el MISMO case. En el mensaje usamos `->name` (CamelCase) para que
            // coincida con el casing del `$target` y no parezca un falso problema de mayúsculas.
            throw ExecutionException::because("transición inválida a {$target} desde {$this->status->name}");
        }
    }

    /**
     * Clave derivada para el escaneo de cada producto adicional de un POD en lote (cabe en 191 caracteres).
     */
    private static function derivedKey(string $idempotencyKey, string $unitId): string
    {
        $key = $idempotencyKey.':'.$unitId;

        return strlen($key) <= 191 ? $key : $idempotencyKey.':'.substr(hash('sha256', $unitId), 0, 40);
    }

    private function appendScan(
        ScanType $type,
        string $unitId,
        ?GeoPoint $geo,
        DeviceContext $device,
        DateTimeImmutable $occurredAt,
        string $idempotencyKey,
    ): void {
        $this->scans[] = ScanEvent::record(
            ScanEventId::generate(),
            $this->id->toString(),
            $type,
            $unitId,
            $geo,
            $device,
            $occurredAt,
            $idempotencyKey,
        );
    }
}
