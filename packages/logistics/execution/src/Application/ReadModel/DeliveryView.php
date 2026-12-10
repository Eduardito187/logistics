<?php

declare(strict_types=1);

namespace Logistics\Execution\Application\ReadModel;

use Logistics\Execution\Domain\Model\Delivery;
use Logistics\Execution\Domain\ValueObject\MissingUnitDeclaration;
use Logistics\Execution\Domain\ValueObject\ScanType;

/**
 * Modelo de lectura de la entrega: forma plana en primitivos para APIs, listados y la app del chofer.
 *
 * Se arma desde el agregado con fromDelivery(); las consultas nunca exponen el objeto de dominio.
 *
 * Conteo en BULTOS (shipment_units), no en cantidades de producto: `units_total` (esperados), `unit_ids`,
 * `units_loaded` (bultos distintos con escaneo de carga) y `units_delivered` (bultos con POD). Es lo que
 * la app usa para el POD y la pantalla de carga.
 */
final readonly class DeliveryView
{
    /**
     * @param list<ScanEventView> $scans
     * @param list<string>        $unitIds
     * @param list<string>        $podPhotoPaths fotos de la entrega ya subidas (la principal incluida)
     */
    public function __construct(
        public string $id,
        public string $shipmentId,
        public string $vehicleId,
        public string $status,
        public ?string $podConfirmation,
        public ?string $podPhotoUrl,
        public ?string $podPhotoPath,
        public ?string $failureReason,
        public array $scans,
        // Referencia LEGIBLE del envío para el chofer (NUNCA el UUID): pedido, cliente y dirección.
        public ?string $orderReference = null,
        public ?string $customerName = null,
        public ?string $address = null,
        public array $unitIds = [],
        public int $unitsLoaded = 0,
        public int $unitsDelivered = 0,
        public bool $podPhotoPending = false,
        public array $podPhotoPaths = [],
        // Entrega en tienda del chofer: cuándo y en qué tienda quedó el pedido (null si no aplica).
        public ?string $storeDroppedAt = null,
        public ?string $storeDropNodeId = null,
        /** @var list<array{unit_id: string, reason: string}> productos que el chofer no pudo dejar en la tienda */
        public array $storeDropMissingUnits = [],
        // Traspaso cerrado CON FALTANTES (conciliación con diferencias o cierre manual de oficina). El motivo
        // solo viene en el cierre manual.
        public bool $withShortage = false,
        public ?string $shortageClosedAt = null,
        public ?string $shortageCloseReason = null,
        public ?string $failureResolution = null,
        public ?string $failureResolvedBy = null,
        public ?string $failureResolutionTargetDate = null,
        // Cobro contra entrega (COD) adeudado por el envío: monto en centavos y moneda (p. ej. "BOB"), tomados
        // cross-context de shipments, para que el POD de la app autocomplete el cobro. Null = sin COD.
        public ?int $codAmountCents = null,
        public ?string $codCurrency = null,
    ) {}

    /**
     * @param array{order_reference: string|null, customer_name: string|null, address: string|null, cod_amount_cents?: int|null, cod_currency?: string|null}|null $reference
     * @param list<string>                                                                                                                                        $unitIds   bultos del envío (orden estable)
     */
    public static function fromDelivery(Delivery $delivery, ?array $reference = null, array $unitIds = []): self
    {
        $scans = [];
        foreach ($delivery->scans() as $scan) {
            $scans[] = ScanEventView::fromScanEvent($scan);
        }

        $proof = $delivery->proofOfDelivery();

        return new self(
            $delivery->id()->toString(),
            $delivery->shipmentId(),
            $delivery->vehicleId(),
            $delivery->status()->value,
            $proof?->confirmation,
            $proof?->photoUrl,
            $proof?->photoPath,
            $delivery->failureReason(),
            $scans,
            $reference['order_reference'] ?? null,
            $reference['customer_name'] ?? null,
            $reference['address'] ?? null,
            $unitIds,
            self::distinctUnits($delivery, ScanType::Load),
            self::distinctUnits($delivery, ScanType::ProofOfDelivery),
            $delivery->isPendingPhoto(),
            $proof !== null ? $proof->photoPaths : [],
            $delivery->storeDroppedAt()?->format(DATE_ATOM),
            $delivery->storeDropNodeId(),
            array_map(
                static fn (MissingUnitDeclaration $missing): array => $missing->toArray(),
                $delivery->storeDropMissingUnits(),
            ),
            $delivery->isClosedWithShortage(),
            $delivery->shortageClosedAt()?->format(DATE_ATOM),
            $delivery->shortageCloseReason(),
            $delivery->failureResolution()?->value,
            $delivery->failureResolvedBy(),
            $delivery->failureResolutionTargetDate(),
            $reference['cod_amount_cents'] ?? null,
            $reference['cod_currency'] ?? null,
        );
    }

    /**
     * Bultos DISTINTOS con al menos un escaneo del tipo dado (reescanear el mismo bulto no suma).
     */
    private static function distinctUnits(Delivery $delivery, ScanType $type): int
    {
        $units = [];
        foreach ($delivery->scans() as $scan) {
            if ($scan->type === $type) {
                $units[$scan->unitId] = true;
            }
        }

        return count($units);
    }

    /**
     * Dirección corta para la tarjeta (pantalla chica): el primer tramo antes de la coma, recortado a 60
     * caracteres. Null si no hay dirección.
     */
    public function shortAddress(): ?string
    {
        if ($this->address === null || trim($this->address) === '') {
            return null;
        }

        $first = trim(explode(',', $this->address)[0]);
        if ($first === '') {
            $first = trim($this->address);
        }

        return mb_strlen($first) > 60 ? rtrim(mb_substr($first, 0, 59)).'…' : $first;
    }

    /**
     * Etiqueta legible SIEMPRE presente para mostrar en lugar del UUID: pedido, si no cliente, si no un
     * texto neutro. Nunca null ni vacío (regla: el chofer jamás ve un UUID).
     */
    public function referenceLabel(): string
    {
        foreach ([$this->orderReference, $this->customerName] as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                return trim($candidate);
            }
        }

        return 'Envío sin referencia';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'shipment_id' => $this->shipmentId,
            'vehicle_id' => $this->vehicleId,
            'status' => $this->status,
            // Referencia legible del envío (NUNCA UUID): el cliente muestra `reference` / cliente / dirección.
            'reference' => $this->referenceLabel(),
            'order_reference' => $this->orderReference,
            'customer_name' => $this->customerName,
            'address' => $this->address,
            'short_address' => $this->shortAddress(),
            // Bultos (no productos): total esperado, ids, cargados y entregados.
            'units_total' => count($this->unitIds),
            'unit_ids' => $this->unitIds,
            'units_loaded' => $this->unitsLoaded,
            'units_delivered' => $this->unitsDelivered,
            'pod_confirmation' => $this->podConfirmation,
            'pod_photo_url' => $this->podPhotoUrl,
            'pod_photo_path' => $this->podPhotoPath,
            'pod_photo_paths' => $this->podPhotoPaths,
            // Opción A: entregado pero la foto todavía no subió (se liga cuando llega por /app/deliveries/photos).
            'pod_photo_pending' => $this->podPhotoPending,
            // Entrega en tienda del chofer: el pedido quedó en la tienda, listo para que el cliente lo retire.
            'store_dropped_at' => $this->storeDroppedAt,
            'store_drop_node_id' => $this->storeDropNodeId,
            // Productos que el chofer declaró que NO pudo dejar en la tienda, con su motivo (vacío = completo).
            'store_drop_missing_units' => $this->storeDropMissingUnits,
            // Traspaso cerrado con faltantes: entregado aunque no llegaron todos los productos.
            'with_shortage' => $this->withShortage,
            'shortage_closed_at' => $this->shortageClosedAt,
            'shortage_close_reason' => $this->shortageCloseReason,
            'failure_reason' => $this->failureReason,
            'failure_resolution' => $this->failureResolution,
            'failure_resolved_by' => $this->failureResolvedBy,
            'failure_resolution_target_date' => $this->failureResolutionTargetDate,
            // Cobro contra entrega (COD) adeudado: monto en centavos y moneda; null cuando el envío no es COD.
            'cod_amount_cents' => $this->codAmountCents,
            'cod_currency' => $this->codCurrency,
            'scans' => array_map(static fn (ScanEventView $scan): array => $scan->toArray(), $this->scans),
        ];
    }
}
