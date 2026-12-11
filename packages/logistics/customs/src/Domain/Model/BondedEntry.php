<?php

declare(strict_types=1);

namespace Logistics\Customs\Domain\Model;

use DateTimeImmutable;
use Logistics\Customs\Domain\Event\BondedEntryAbandoned;
use Logistics\Customs\Domain\Event\BondedEntryCancelled;
use Logistics\Customs\Domain\Event\BondedEntryRegistered;
use Logistics\Customs\Domain\Event\BondedEntryStatusChanged;
use Logistics\Customs\Domain\Event\CustomsDocumentAttached;
use Logistics\Customs\Domain\Event\GoodsNationalized;
use Logistics\Customs\Domain\Event\ImportDeclarationPresented;
use Logistics\Customs\Domain\Exception\CustomsException;
use Logistics\Customs\Domain\ValueObject\BondedEntryId;
use Logistics\Customs\Domain\ValueObject\BondedEntryStatus;
use Logistics\Customs\Domain\ValueObject\BondedLine;
use Logistics\Customs\Domain\ValueObject\CustomsDocument;
use Logistics\Customs\Domain\ValueObject\CustomsDocumentType;
use Logistics\Customs\Domain\ValueObject\CustomsRegime;
use Logistics\Customs\Domain\ValueObject\CustomsValuation;
use Logistics\Customs\Domain\ValueObject\DuiNumber;
use Logistics\Customs\Domain\ValueObject\ExchangeRate;
use Logistics\Customs\Domain\ValueObject\ImportCharges;
use Logistics\Customs\Domain\ValueObject\NationalizedCosting;
use Logistics\Shared\Domain\Aggregate\AggregateRoot;

/**
 * Entrada en depósito transitorio aduanero (importación bajo régimen transitorio, ley de Bolivia).
 *
 * Frontera de consistencia: la cabecera (referencia humana, nodo de depósito, almacén destino, moneda,
 * incoterm, proveedor/PO opcionales, régimen aduanero, número de DUI, tipo de cambio, plazo del régimen,
 * estado) y sus colecciones embebidas —líneas (value objects {@see BondedLine}), documentos aduaneros
 * ({@see CustomsDocument}) y los saldos nacionalizados/rechazados por SKU— persistidas como JSONB en la
 * misma fila, no en tablas aparte. La referencia (`BOND-000123`) la genera el repositorio; el agregado
 * nunca la deriva del UUID.
 *
 * Camino (I-008): nace `in_bond`; puede presentar DUI (`declaration_presented`), aforarse (`assessed`),
 * pagar tributos (`taxes_paid`), nacionalizar total (`nationalized`) o por partes (`partially_nationalized`
 * ⟲ hasta agotar el saldo), anularse (`cancelled`) o abandonarse por vencimiento (`abandoned`, I-009). La
 * nacionalización emite el PIN {@see GoodsNationalized} que inventory consume por outbox.
 */
final class BondedEntry extends AggregateRoot
{
    /**
     * @param list<BondedLine>      $lines
     * @param list<CustomsDocument> $documents
     * @param array<string, int>    $nationalizedBySku cantidades ya nacionalizadas por SKU (saldo, I-015)
     * @param array<string, int>    $rejectedBySku     cantidades rechazadas/merma por SKU (I-016)
     */
    private function __construct(
        private readonly BondedEntryId $id,
        private readonly string $reference,
        private readonly string $bondedNodeId,
        private readonly string $destinationWarehouseId,
        private readonly string $currency,
        private readonly ?string $incoterm,
        private readonly ?string $supplierId,
        private readonly ?string $purchaseOrderNumber,
        private readonly DateTimeImmutable $deadline,
        private BondedEntryStatus $status,
        private array $lines,
        private array $documents,
        private readonly ImportCharges $charges,
        private readonly ?string $purchaseOrderId,
        private ?CustomsRegime $regime,
        private ?DuiNumber $duiNumber,
        private ?string $customsOffice,
        private readonly ?ExchangeRate $exchangeRate,
        private readonly ?string $countryOfOrigin,
        private readonly ?string $foreignSupplierName,
        private readonly ?string $idempotencyKey,
        private array $nationalizedBySku,
        private array $rejectedBySku,
    ) {}

    /**
     * Registra una entrada en depósito transitorio (nace en depósito, `in_bond`).
     *
     * @param list<BondedLine>      $lines
     * @param list<CustomsDocument> $documents
     */
    public static function register(
        BondedEntryId $id,
        string $reference,
        string $bondedNodeId,
        string $destinationWarehouseId,
        string $currency,
        DateTimeImmutable $deadline,
        array $lines,
        ?string $supplierId = null,
        ?string $purchaseOrderNumber = null,
        ?string $incoterm = null,
        array $documents = [],
        ?ImportCharges $charges = null,
        ?string $purchaseOrderId = null,
        ?CustomsRegime $regime = null,
        ?DuiNumber $duiNumber = null,
        ?string $customsOffice = null,
        ?ExchangeRate $exchangeRate = null,
        ?string $countryOfOrigin = null,
        ?string $foreignSupplierName = null,
        ?string $idempotencyKey = null,
    ): self {
        $reference = trim($reference);
        if ($reference === '') {
            throw CustomsException::because('La referencia de la entrada no puede estar vacía.');
        }
        $bondedNodeId = trim($bondedNodeId);
        if ($bondedNodeId === '') {
            throw CustomsException::because('El nodo de depósito transitorio es obligatorio.');
        }
        $destinationWarehouseId = trim($destinationWarehouseId);
        if ($destinationWarehouseId === '') {
            throw CustomsException::because('El almacén destino de nacionalización es obligatorio.');
        }
        $currency = self::normalizeCurrency($currency);
        $incoterm = self::normalizeIncoterm($incoterm);
        $supplierId = $supplierId !== null && trim($supplierId) !== '' ? trim($supplierId) : null;
        $purchaseOrderNumber = $purchaseOrderNumber !== null && trim($purchaseOrderNumber) !== ''
            ? trim($purchaseOrderNumber)
            : null;
        $lines = self::normalizeLines($lines);
        if ($lines === []) {
            throw CustomsException::because('La entrada en depósito debe tener al menos una línea.');
        }
        $documents = self::normalizeDocuments($documents);
        $purchaseOrderId = $purchaseOrderId !== null && trim($purchaseOrderId) !== '' ? trim($purchaseOrderId) : null;
        $customsOffice = $customsOffice !== null && trim($customsOffice) !== '' ? trim($customsOffice) : null;
        $countryOfOrigin = self::normalizeCountry($countryOfOrigin);
        $foreignSupplierName = $foreignSupplierName !== null && trim($foreignSupplierName) !== ''
            ? trim($foreignSupplierName)
            : null;
        $idempotencyKey = $idempotencyKey !== null && trim($idempotencyKey) !== '' ? trim($idempotencyKey) : null;

        $entry = new self(
            $id,
            $reference,
            $bondedNodeId,
            $destinationWarehouseId,
            $currency,
            $incoterm,
            $supplierId,
            $purchaseOrderNumber,
            $deadline,
            BondedEntryStatus::InBond,
            $lines,
            $documents,
            $charges ?? ImportCharges::zero(),
            $purchaseOrderId,
            $regime,
            $duiNumber,
            $customsOffice,
            $exchangeRate,
            $countryOfOrigin,
            $foreignSupplierName,
            $idempotencyKey,
            [],
            [],
        );
        $entry->recordEvent(new BondedEntryRegistered(
            $id->toString(),
            $reference,
            $bondedNodeId,
            $destinationWarehouseId,
            $currency,
            $deadline->format('Y-m-d'),
            array_map(static fn (BondedLine $line): array => $line->toArray(), $lines),
            $supplierId,
            $purchaseOrderNumber,
            $incoterm,
            array_map(static fn (CustomsDocument $document): array => $document->toArray(), $documents),
            $regime?->value,
            $duiNumber?->value,
        ));

        return $entry;
    }

    /**
     * Reconstituye una entrada desde persistencia, sin grabar eventos (ya ocurrieron).
     *
     * @param list<BondedLine>      $lines
     * @param list<CustomsDocument> $documents
     * @param array<string, int>    $nationalizedBySku
     * @param array<string, int>    $rejectedBySku
     */
    public static function reconstitute(
        BondedEntryId $id,
        string $reference,
        string $bondedNodeId,
        string $destinationWarehouseId,
        string $currency,
        ?string $incoterm,
        ?string $supplierId,
        ?string $purchaseOrderNumber,
        DateTimeImmutable $deadline,
        BondedEntryStatus $status,
        array $lines,
        array $documents,
        ?ImportCharges $charges = null,
        ?string $purchaseOrderId = null,
        ?CustomsRegime $regime = null,
        ?DuiNumber $duiNumber = null,
        ?string $customsOffice = null,
        ?ExchangeRate $exchangeRate = null,
        ?string $countryOfOrigin = null,
        ?string $foreignSupplierName = null,
        ?string $idempotencyKey = null,
        array $nationalizedBySku = [],
        array $rejectedBySku = [],
    ): self {
        return new self(
            $id,
            $reference,
            $bondedNodeId,
            $destinationWarehouseId,
            $currency,
            $incoterm,
            $supplierId,
            $purchaseOrderNumber,
            $deadline,
            $status,
            $lines,
            $documents,
            $charges ?? ImportCharges::zero(),
            $purchaseOrderId,
            $regime,
            $duiNumber,
            $customsOffice,
            $exchangeRate,
            $countryOfOrigin,
            $foreignSupplierName,
            $idempotencyKey,
            $nationalizedBySku,
            $rejectedBySku,
        );
    }

    /**
     * Adjunta un documento aduanero a la entrada. Mientras la entrada siga abierta.
     */
    public function attachDocument(CustomsDocument $document): void
    {
        if (!$this->status->isOpen()) {
            throw CustomsException::because('Solo se pueden adjuntar documentos a una entrada abierta.');
        }
        $this->documents[] = $document;
        $this->recordEvent(new CustomsDocumentAttached(
            $this->id->toString(),
            $this->reference,
            $document->type->value,
            $document->reference,
            $document->issuedAt,
        ));
    }

    /**
     * Presenta la DUI/DIM (I-027): registra el número oficial (ya validado como {@see DuiNumber}), la aduana
     * y, si se informa, el régimen. Transición `in_bond → declaration_presented`. El número queda como campo
     * de primera clase y además se adjunta como documento DUI para la trazabilidad.
     */
    public function presentDeclaration(
        DuiNumber $duiNumber,
        ?string $customsOffice = null,
        ?CustomsRegime $regime = null,
        ?string $actorUserId = null,
        ?string $actorDeviceId = null,
    ): void {
        $this->guardTransition(BondedEntryStatus::DeclarationPresented);

        $this->duiNumber = $duiNumber;
        if ($customsOffice !== null && trim($customsOffice) !== '') {
            $this->customsOffice = trim($customsOffice);
        }
        if ($regime !== null) {
            $this->regime = $regime;
        }
        $this->documents[] = CustomsDocument::of(CustomsDocumentType::Dui, $duiNumber->value);
        $this->status = BondedEntryStatus::DeclarationPresented;

        $this->recordEvent(new ImportDeclarationPresented(
            $this->id->toString(),
            $this->reference,
            $duiNumber->value,
            $this->customsOffice,
            $this->regime?->value,
            $actorUserId,
            $actorDeviceId,
        ));
    }

    /**
     * Marca el aforo de la aduana (`→ assessed`).
     */
    public function markAssessed(?string $actorUserId = null, ?string $actorDeviceId = null): void
    {
        $this->changeStatus(BondedEntryStatus::Assessed, $actorUserId, $actorDeviceId);
    }

    /**
     * Marca el pago de tributos (`→ taxes_paid`).
     */
    public function markTaxesPaid(?string $actorUserId = null, ?string $actorDeviceId = null): void
    {
        $this->changeStatus(BondedEntryStatus::TaxesPaid, $actorUserId, $actorDeviceId);
    }

    /**
     * Nacionaliza por completo el saldo pendiente (in_bond/… → nationalized). Emite el PIN con el almacén destino
     * (override opcional) y cada línea con su saldo como stock propio a crear. Terminal.
     *
     * Con costeo ({@see NationalizedCosting}), el `unit_cost_cents` de cada línea es el LANDED COST unitario
     * (CIF + tributos + prorrateo) y el evento se enriquece con el desglose por línea y los totales (SAP).
     * Sin costeo (null), cae al costo CRUDO (`unitCostCents`), conservando el comportamiento retrocompatible.
     */
    public function nationalize(?string $warehouseIdOverride = null, ?NationalizedCosting $costing = null): void
    {
        $this->guardTransition(BondedEntryStatus::Nationalized);

        $warehouseId = $this->resolveWarehouse($warehouseIdOverride);

        $eventLines = [];
        foreach ($this->lines as $line) {
            $remaining = $this->remainingForSku($line->sku);
            if ($remaining <= 0) {
                continue;
            }
            // Contrato EXACTO con inventory: sku/accepted/unit_cost_cents/expires_at. El resto de claves
            // (cif_cents, ga_cents, …) son enriquecimiento ADITIVO que inventory ignora y SAP aprovecha.
            $base = [
                'sku' => $line->sku,
                'accepted' => $remaining,
                'unit_cost_cents' => $line->unitCostCents,
                'expires_at' => null,
            ];
            if ($costing !== null) {
                $cost = $costing->forSku($line->sku);
                $base = array_merge($base, [
                    // El costo nacionalizado (landed) reemplaza al crudo en el MISMO campo del contrato.
                    'unit_cost_cents' => $cost->landedUnitCents,
                ], $cost->toArray());
            }
            $eventLines[] = $base;
            $this->nationalizedBySku[$line->sku] = ($this->nationalizedBySku[$line->sku] ?? 0) + $remaining;
        }

        if ($eventLines === []) {
            throw CustomsException::because('No queda saldo pendiente para nacionalizar en esta entrada.');
        }

        $totals = $costing !== null ? [
            'cif_cents' => $costing->totalCifCents(),
            'taxes_cents' => $costing->totalTaxesCents(),
            'landed_total_cents' => $costing->totalLandedCents(),
        ] : [];

        $this->status = BondedEntryStatus::Nationalized;
        $this->recordEvent(new GoodsNationalized(
            $this->id->toString(),
            $this->reference,
            $warehouseId,
            $this->currency,
            $eventLines,
            $totals,
            $this->purchaseOrderId,
        ));
    }

    /**
     * Nacionaliza PARTE de las líneas/cantidades (I-015/I-016): cada decisión acepta una cantidad (crea stock)
     * y, opcionalmente, rechaza otra (merma/rechazo aduanero, no crea stock). Reduce el saldo. Si tras aplicar
     * no queda saldo en ninguna línea, la entrada queda `nationalized` (terminal); si queda, `partially_nationalized`.
     * Emite un PIN {@see GoodsNationalized} SOLO con las cantidades aceptadas de este lote (varios eventos por
     * entrada). Con costeo, el `unit_cost_cents` es el landed unitario (computado sobre la entrada completa).
     *
     * @param list<array{sku: string, accepted?: int, rejected?: int}> $decisions
     */
    public function nationalizePartial(
        array $decisions,
        ?string $warehouseIdOverride = null,
        ?NationalizedCosting $costing = null,
    ): void {
        if ($decisions === []) {
            throw CustomsException::because('La nacionalización parcial requiere al menos una decisión de línea.');
        }

        // Valida y consolida las decisiones por SKU contra el saldo pendiente ANTES de mutar nada.
        $accepted = [];
        $rejected = [];
        $touched = 0;
        foreach ($decisions as $decision) {
            $sku = strtoupper(trim($decision['sku']));
            if (!$this->hasLine($sku)) {
                throw CustomsException::because("El SKU {$sku} no pertenece a esta entrada.");
            }
            $acceptQty = (int) ($decision['accepted'] ?? 0);
            $rejectQty = (int) ($decision['rejected'] ?? 0);
            if ($acceptQty < 0 || $rejectQty < 0) {
                throw CustomsException::because("Las cantidades del SKU {$sku} no pueden ser negativas.");
            }
            $move = $acceptQty + $rejectQty;
            if ($move <= 0) {
                continue;
            }
            if ($move > $this->remainingForSku($sku)) {
                throw CustomsException::because("El SKU {$sku} no tiene saldo suficiente para nacionalizar/rechazar.");
            }
            $accepted[$sku] = ($accepted[$sku] ?? 0) + $acceptQty;
            $rejected[$sku] = ($rejected[$sku] ?? 0) + $rejectQty;
            $touched++;
        }

        if ($touched === 0) {
            throw CustomsException::because('La nacionalización parcial no mueve ninguna cantidad.');
        }

        // Determina el estado destino con el saldo que QUEDARÍA tras aplicar este lote.
        $target = $this->targetStatusAfter($accepted, $rejected);
        $this->guardTransition($target);

        $warehouseId = $this->resolveWarehouse($warehouseIdOverride);

        // Aplica los saldos.
        foreach ($accepted as $sku => $qty) {
            if ($qty > 0) {
                $this->nationalizedBySku[$sku] = ($this->nationalizedBySku[$sku] ?? 0) + $qty;
            }
        }
        foreach ($rejected as $sku => $qty) {
            if ($qty > 0) {
                $this->rejectedBySku[$sku] = ($this->rejectedBySku[$sku] ?? 0) + $qty;
            }
        }

        $eventLines = [];
        $landedTotal = 0;
        foreach ($this->lines as $line) {
            $qty = $accepted[$line->sku] ?? 0;
            if ($qty <= 0) {
                continue;
            }
            $unitCost = $costing !== null ? $costing->forSku($line->sku)->landedUnitCents : $line->unitCostCents;
            $eventLines[] = [
                'sku' => $line->sku,
                'accepted' => $qty,
                'unit_cost_cents' => $unitCost,
                'expires_at' => null,
            ];
            $landedTotal += $unitCost * $qty;
        }

        $this->status = $target;

        if ($eventLines !== []) {
            $totals = $costing !== null ? ['landed_total_cents' => $landedTotal] : [];
            $this->recordEvent(new GoodsNationalized(
                $this->id->toString(),
                $this->reference,
                $warehouseId,
                $this->currency,
                $eventLines,
                $totals,
                $this->purchaseOrderId,
            ));
        }
    }

    /**
     * Anula la entrada (→ cancelled) mientras siga abierta. Terminal.
     */
    public function cancel(string $reason, ?string $actorUserId = null, ?string $actorDeviceId = null): void
    {
        $this->guardTransition(BondedEntryStatus::Cancelled);
        $reason = trim($reason);
        if ($reason === '') {
            throw CustomsException::because('La anulación debe indicar un motivo.');
        }
        $this->status = BondedEntryStatus::Cancelled;
        $this->recordEvent(new BondedEntryCancelled(
            $this->id->toString(),
            $this->reference,
            $reason,
            $actorUserId,
            $actorDeviceId,
        ));
    }

    /**
     * Abandona la entrada por vencimiento de plazo (→ abandoned, I-009). Terminal.
     *
     * POLÍTICA DE ABANDONO (DECISIÓN DE NEGOCIO a confirmar con el dueño): una entrada abierta cuyo plazo del
     * régimen venció cae a abandono aduanero. No se dispara sola desde el dominio; lo dispara el comando
     * `AbandonBondedEntry` (manual o barrido programado) para dejar la política fuera del agregado.
     */
    public function abandon(string $reason, ?string $actorUserId = null, ?string $actorDeviceId = null): void
    {
        $this->guardTransition(BondedEntryStatus::Abandoned);
        $reason = trim($reason);
        if ($reason === '') {
            throw CustomsException::because('El abandono debe indicar un motivo.');
        }
        $this->status = BondedEntryStatus::Abandoned;
        $this->recordEvent(new BondedEntryAbandoned(
            $this->id->toString(),
            $this->reference,
            $reason,
            $actorUserId,
            $actorDeviceId,
        ));
    }

    /**
     * ¿El plazo del régimen venció a la fecha dada?
     */
    public function isOverdueAt(DateTimeImmutable $reference): bool
    {
        return $this->deadline->format('Y-m-d') < $reference->format('Y-m-d');
    }

    /**
     * Días (con signo) desde la fecha dada hasta el plazo: negativo si ya venció.
     */
    public function daysToDeadlineFrom(DateTimeImmutable $reference): int
    {
        $from = new DateTimeImmutable($reference->format('Y-m-d'));
        $to = new DateTimeImmutable($this->deadline->format('Y-m-d'));

        return (int) $from->diff($to)->format('%r%a');
    }

    /**
     * Valoración en aduana de la entrada (I-012): FOB + flete + seguro = CIF (totales, en centavos).
     */
    public function customsValuation(): CustomsValuation
    {
        $fob = 0;
        foreach ($this->lines as $line) {
            $fob += $line->fobCents();
        }

        return CustomsValuation::of(
            $this->currency,
            $fob,
            $this->charges->freightCents,
            $this->charges->insuranceCents,
        );
    }

    /**
     * Cambia el estado del trámite validando la transición y grabando el evento genérico (I-008).
     */
    private function changeStatus(BondedEntryStatus $target, ?string $actorUserId, ?string $actorDeviceId): void
    {
        $from = $this->status;
        $this->guardTransition($target);
        $this->status = $target;
        $this->recordEvent(new BondedEntryStatusChanged(
            $this->id->toString(),
            $this->reference,
            $from->value,
            $target->value,
            $actorUserId,
            $actorDeviceId,
        ));
    }

    /**
     * Guarda la validez de una transición desde el estado actual (I-008): lanza si no está permitida.
     */
    private function guardTransition(BondedEntryStatus $target): void
    {
        if (!$this->status->canTransitionTo($target)) {
            throw CustomsException::because(sprintf(
                'Transición inválida: no se puede pasar de «%s» a «%s».',
                $this->status->value,
                $target->value,
            ));
        }
    }

    /**
     * Estado destino tras aplicar un lote de aceptados/rechazados: `nationalized` si no quedaría saldo,
     * `partially_nationalized` si quedara.
     *
     * @param array<string, int> $accepted
     * @param array<string, int> $rejected
     */
    private function targetStatusAfter(array $accepted, array $rejected): BondedEntryStatus
    {
        $anyRemaining = false;
        foreach ($this->lines as $line) {
            $remaining = $this->remainingForSku($line->sku)
                - ($accepted[$line->sku] ?? 0)
                - ($rejected[$line->sku] ?? 0);
            if ($remaining > 0) {
                $anyRemaining = true;
                break;
            }
        }

        return $anyRemaining ? BondedEntryStatus::PartiallyNationalized : BondedEntryStatus::Nationalized;
    }

    private function resolveWarehouse(?string $warehouseIdOverride): string
    {
        return $warehouseIdOverride !== null && trim($warehouseIdOverride) !== ''
            ? trim($warehouseIdOverride)
            : $this->destinationWarehouseId;
    }

    private function hasLine(string $sku): bool
    {
        foreach ($this->lines as $line) {
            if ($line->sku === $sku) {
                return true;
            }
        }

        return false;
    }

    /**
     * Saldo pendiente de un SKU = cantidad original − nacionalizada − rechazada.
     */
    public function remainingForSku(string $sku): int
    {
        $sku = strtoupper(trim($sku));
        $original = 0;
        foreach ($this->lines as $line) {
            if ($line->sku === $sku) {
                $original = $line->quantity;
                break;
            }
        }

        return $original - ($this->nationalizedBySku[$sku] ?? 0) - ($this->rejectedBySku[$sku] ?? 0);
    }

    /**
     * @param  list<BondedLine> $lines
     * @return list<BondedLine>
     */
    private static function normalizeLines(array $lines): array
    {
        $bySku = [];
        foreach ($lines as $line) {
            if ($line->sku === '') {
                throw CustomsException::because('Una línea de la entrada no puede tener SKU vacío.');
            }
            if (isset($bySku[$line->sku])) {
                throw CustomsException::because("El SKU {$line->sku} está repetido en la entrada.");
            }
            $bySku[$line->sku] = $line;
        }

        return array_values($bySku);
    }

    /**
     * @param  list<CustomsDocument> $documents
     * @return list<CustomsDocument>
     */
    private static function normalizeDocuments(array $documents): array
    {
        return array_values($documents);
    }

    private static function normalizeCurrency(string $currency): string
    {
        $currency = strtoupper(trim($currency));
        if (strlen($currency) !== 3) {
            throw CustomsException::because('La moneda de la entrada debe ser un código ISO-3 (p. ej. BOB).');
        }

        return $currency;
    }

    private static function normalizeIncoterm(?string $incoterm): ?string
    {
        if ($incoterm === null) {
            return null;
        }
        $incoterm = strtoupper(trim($incoterm));

        return $incoterm !== '' ? $incoterm : null;
    }

    private static function normalizeCountry(?string $country): ?string
    {
        if ($country === null) {
            return null;
        }
        $country = strtoupper(trim($country));

        return $country !== '' ? $country : null;
    }

    public function id(): BondedEntryId
    {
        return $this->id;
    }

    public function reference(): string
    {
        return $this->reference;
    }

    public function bondedNodeId(): string
    {
        return $this->bondedNodeId;
    }

    public function destinationWarehouseId(): string
    {
        return $this->destinationWarehouseId;
    }

    public function currency(): string
    {
        return $this->currency;
    }

    public function incoterm(): ?string
    {
        return $this->incoterm;
    }

    public function supplierId(): ?string
    {
        return $this->supplierId;
    }

    public function purchaseOrderNumber(): ?string
    {
        return $this->purchaseOrderNumber;
    }

    /**
     * Id (UUID) de la orden de compra de procurement que originó esta entrada (I-081). Null si la entrada
     * se registró a mano sin OC. Vínculo explícito (más fuerte que el número humano), y clave de idempotencia
     * para no abrir dos entradas por la misma OC de importación.
     */
    public function purchaseOrderId(): ?string
    {
        return $this->purchaseOrderId;
    }

    /**
     * Gastos de cabecera de la importación (flete/seguro/despacho/almacenaje) que se prorratean al nacionalizar.
     */
    public function charges(): ImportCharges
    {
        return $this->charges;
    }

    public function deadline(): DateTimeImmutable
    {
        return $this->deadline;
    }

    public function status(): BondedEntryStatus
    {
        return $this->status;
    }

    /**
     * Régimen aduanero de la entrada (I-004), si se informó.
     */
    public function regime(): ?CustomsRegime
    {
        return $this->regime;
    }

    /**
     * Número de DUI/DIM de primera clase (I-003), si ya se presentó.
     */
    public function duiNumber(): ?DuiNumber
    {
        return $this->duiNumber;
    }

    /**
     * Aduana/recinto donde se tramita (opcional).
     */
    public function customsOffice(): ?string
    {
        return $this->customsOffice;
    }

    /**
     * Tipo de cambio aplicado (I-011), si se informó.
     */
    public function exchangeRate(): ?ExchangeRate
    {
        return $this->exchangeRate;
    }

    /**
     * País de origen de la mercadería (ISO, I-022), si se informó.
     */
    public function countryOfOrigin(): ?string
    {
        return $this->countryOfOrigin;
    }

    /**
     * Nombre del proveedor del exterior (I-022), si se informó.
     */
    public function foreignSupplierName(): ?string
    {
        return $this->foreignSupplierName;
    }

    /**
     * Clave de idempotencia del registro (I-023), si se informó.
     */
    public function idempotencyKey(): ?string
    {
        return $this->idempotencyKey;
    }

    /**
     * @return list<BondedLine>
     */
    public function lines(): array
    {
        return $this->lines;
    }

    /**
     * @return list<CustomsDocument>
     */
    public function documents(): array
    {
        return $this->documents;
    }

    /**
     * @return array<string, int>
     */
    public function nationalizedQuantities(): array
    {
        return $this->nationalizedBySku;
    }

    /**
     * @return array<string, int>
     */
    public function rejectedQuantities(): array
    {
        return $this->rejectedBySku;
    }

    /**
     * Saldo pendiente por SKU (cantidad original − nacionalizada − rechazada); omite los SKU en cero.
     *
     * @return array<string, int>
     */
    public function remainingQuantities(): array
    {
        $remaining = [];
        foreach ($this->lines as $line) {
            $left = $this->remainingForSku($line->sku);
            if ($left > 0) {
                $remaining[$line->sku] = $left;
            }
        }

        return $remaining;
    }

    /**
     * Todas las referencias de DUI de la entrada (I-017): el número de primera clase más los documentos DUI,
     * sin repetir y en orden de aparición.
     *
     * @return list<string>
     */
    public function duiReferences(): array
    {
        $refs = [];
        if ($this->duiNumber !== null) {
            $refs[] = $this->duiNumber->value;
        }
        foreach ($this->documents as $document) {
            if ($document->type === CustomsDocumentType::Dui) {
                $refs[] = $document->reference;
            }
        }

        return array_values(array_unique($refs));
    }

    /**
     * Primera referencia de DUI de la entrada, si existe (para resúmenes/alertas). Null si no hay.
     */
    public function duiReference(): ?string
    {
        return $this->duiReferences()[0] ?? null;
    }
}
