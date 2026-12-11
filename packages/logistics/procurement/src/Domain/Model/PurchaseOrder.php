<?php

declare(strict_types=1);

namespace Logistics\Procurement\Domain\Model;

use Logistics\Procurement\Domain\Event\ImportGoodsReceived;
use Logistics\Procurement\Domain\Event\PurchaseOrderApproved;
use Logistics\Procurement\Domain\Event\PurchaseOrderCancelled;
use Logistics\Procurement\Domain\Event\PurchaseOrderClosed;
use Logistics\Procurement\Domain\Event\PurchaseOrderCreated;
use Logistics\Procurement\Domain\Event\PurchaseOrderReceived;
use Logistics\Procurement\Domain\Exception\ProcurementException;
use Logistics\Procurement\Domain\ValueObject\PoLine;
use Logistics\Procurement\Domain\ValueObject\PurchaseOrderId;
use Logistics\Procurement\Domain\ValueObject\PurchaseOrderStatus;
use Logistics\Procurement\Domain\ValueObject\SupplierId;
use Logistics\Shared\Domain\Aggregate\AggregateRoot;

/**
 * Orden de compra (nota de compra) emitida a un proveedor para reponer stock PROPIO.
 *
 * Frontera de consistencia: la cabecera (proveedor, número humano, moneda, incoterm, estado) y sus
 * líneas (value objects {@see PoLine}, persistidas como JSONB, no en tabla aparte). El número humano
 * (`PO-000123`) lo genera el handler/repo; el agregado nunca lo deriva del UUID.
 *
 * Camino: draft → approved → (partially_received) → received → closed. Desde draft/approved sin recibir
 * nada se puede cancelar. Cada recepción suma a `receivedQuantity` de la línea (sin exceder lo ordenado)
 * y emite {@see PurchaseOrderReceived} (evento PIN que inventory consume vía outbox).
 */
final class PurchaseOrder extends AggregateRoot
{
    /**
     * @param list<PoLine> $lines
     */
    private function __construct(
        private readonly PurchaseOrderId $id,
        private readonly SupplierId $supplierId,
        private readonly string $number,
        private readonly string $currency,
        private readonly string $incoterm,
        private PurchaseOrderStatus $status,
        private array $lines,
        private readonly bool $isImport,
    ) {}

    /**
     * Crea una orden de compra en borrador.
     *
     * @param list<PoLine> $lines
     */
    public static function create(
        PurchaseOrderId $id,
        SupplierId $supplierId,
        string $number,
        string $currency,
        string $incoterm,
        array $lines,
        bool $isImport = false,
    ): self {
        $number = trim($number);
        if ($number === '') {
            throw ProcurementException::because('El número de la orden de compra no puede estar vacío.');
        }
        $currency = self::normalizeCurrency($currency);
        $incoterm = self::normalizeIncoterm($incoterm);
        $lines = self::normalizeLines($lines);

        $po = new self($id, $supplierId, $number, $currency, $incoterm, PurchaseOrderStatus::Draft, $lines, $isImport);
        $po->recordEvent(new PurchaseOrderCreated(
            $id->toString(),
            $number,
            $supplierId->toString(),
            $currency,
            $incoterm,
            array_map(static fn (PoLine $line): array => $line->toArray(), $lines),
        ));

        return $po;
    }

    /**
     * Reconstituye una orden desde persistencia, sin grabar eventos (ya ocurrieron).
     *
     * @param list<PoLine> $lines
     */
    public static function reconstitute(
        PurchaseOrderId $id,
        SupplierId $supplierId,
        string $number,
        string $currency,
        string $incoterm,
        PurchaseOrderStatus $status,
        array $lines,
        bool $isImport = false,
    ): self {
        return new self($id, $supplierId, $number, $currency, $incoterm, $status, $lines, $isImport);
    }

    /**
     * Reemplaza las líneas de la orden. Solo en borrador.
     *
     * @param list<PoLine> $lines
     */
    public function setLines(array $lines): void
    {
        if ($this->status !== PurchaseOrderStatus::Draft) {
            throw ProcurementException::because('Solo se pueden editar las líneas de una orden en borrador.');
        }
        $this->lines = self::normalizeLines($lines);
    }

    /**
     * Aprueba la orden (draft → approved). Debe tener al menos una línea.
     */
    public function approve(): void
    {
        if ($this->status !== PurchaseOrderStatus::Draft) {
            throw ProcurementException::because('Solo se puede aprobar una orden en borrador.');
        }
        if ($this->lines === []) {
            throw ProcurementException::because('No se puede aprobar una orden de compra sin líneas.');
        }
        $this->status = PurchaseOrderStatus::Approved;
        $this->recordEvent(new PurchaseOrderApproved(
            $this->id->toString(),
            $this->number,
            $this->supplierId->toString(),
        ));
    }

    /**
     * Recibe mercadería contra la orden (total o parcial). Solo en approved | partially_received.
     *
     * Suma `accepted` a la línea del SKU (sin exceder lo ordenado) y recalcula el estado. Emite el evento
     * PIN con SOLO las líneas aceptadas en esta recepción (unit_cost_cents tomado de la línea de la orden).
     *
     * @param list<array{sku: string, accepted: int, expiresAt?: ?string}> $acceptedLines
     */
    public function receive(string $warehouseId, array $acceptedLines): void
    {
        if (!in_array($this->status, [PurchaseOrderStatus::Approved, PurchaseOrderStatus::PartiallyReceived], true)) {
            throw ProcurementException::because(
                'Solo se puede recibir mercadería de una orden aprobada o parcialmente recibida.',
            );
        }
        $warehouseId = trim($warehouseId);
        if ($warehouseId === '') {
            throw ProcurementException::because('El almacén de recepción es obligatorio.');
        }
        if ($acceptedLines === []) {
            throw ProcurementException::because('La recepción debe incluir al menos una línea.');
        }

        // Se muta una copia local (sigue siendo lista: solo se reemplazan índices existentes) y al final se
        // reasigna con array_values, para conservar el tipo `list<PoLine>` de la propiedad.
        $lines = $this->lines;
        $eventLines = [];
        foreach ($acceptedLines as $accepted) {
            $sku = strtoupper(trim((string) ($accepted['sku'] ?? '')));
            $quantity = (int) ($accepted['accepted'] ?? 0);
            if ($sku === '') {
                throw ProcurementException::because('Cada línea de recepción debe indicar un SKU.');
            }
            if ($quantity <= 0) {
                throw ProcurementException::because("La cantidad recibida del SKU {$sku} debe ser mayor a cero.");
            }

            $index = $this->lineIndexOf($sku);
            if ($index === null) {
                throw ProcurementException::because("El SKU {$sku} no pertenece a la orden de compra.");
            }

            $line = $lines[$index];
            // PoLine::receive valida el tope (no exceder la cantidad ordenada).
            $lines[$index] = $line->receive($quantity);

            $expiresAt = $accepted['expiresAt'] ?? null;
            $eventLines[] = [
                'sku' => $sku,
                'accepted' => $quantity,
                // El costo unitario sale SIEMPRE de la línea de la orden, no de la recepción.
                'unit_cost_cents' => $line->unitCostCents,
                'expires_at' => is_string($expiresAt) && trim($expiresAt) !== '' ? trim($expiresAt) : null,
            ];
        }

        $this->lines = array_values($lines);
        $this->status = $this->recalculateStatus();

        // Camino ÚNICO de stock (I-040/I-082): una OC de IMPORTACIÓN NO crea stock en inventory al recibir;
        // emite el hecho que `customs` consume para abrir/alimentar la entrada bonded. El stock nacerá recién
        // al NACIONALIZAR (customs.goods_nationalized). Una OC nacional sigue emitiendo el PIN a inventory.
        if ($this->isImport) {
            $this->recordEvent(new ImportGoodsReceived(
                $this->id->toString(),
                $this->number,
                $this->supplierId->toString(),
                $warehouseId,
                $this->currency,
                $this->incoterm,
                $eventLines,
            ));

            return;
        }

        $this->recordEvent(new PurchaseOrderReceived(
            $this->id->toString(),
            $this->number,
            $this->supplierId->toString(),
            $warehouseId,
            $this->currency,
            $eventLines,
        ));
    }

    /**
     * Cierra la orden (received | partially_received → closed).
     */
    public function close(): void
    {
        if (!in_array($this->status, [PurchaseOrderStatus::Received, PurchaseOrderStatus::PartiallyReceived], true)) {
            throw ProcurementException::because(
                'Solo se puede cerrar una orden recibida (total o parcialmente).',
            );
        }
        $this->status = PurchaseOrderStatus::Closed;
        $this->recordEvent(new PurchaseOrderClosed($this->id->toString(), $this->number));
    }

    /**
     * Cancela la orden (draft | approved con CERO recibido → cancelled).
     */
    public function cancel(): void
    {
        if (!in_array($this->status, [PurchaseOrderStatus::Draft, PurchaseOrderStatus::Approved], true)) {
            throw ProcurementException::because('Solo se puede cancelar una orden en borrador o aprobada.');
        }
        if ($this->totalReceived() > 0) {
            throw ProcurementException::because('No se puede cancelar una orden que ya tuvo recepción.');
        }
        $this->status = PurchaseOrderStatus::Cancelled;
        $this->recordEvent(new PurchaseOrderCancelled($this->id->toString(), $this->number));
    }

    private function recalculateStatus(): PurchaseOrderStatus
    {
        $allComplete = true;
        $anyReceived = false;
        foreach ($this->lines as $line) {
            if ($line->receivedQuantity > 0) {
                $anyReceived = true;
            }
            if (!$line->isFullyReceived()) {
                $allComplete = false;
            }
        }

        if ($allComplete) {
            return PurchaseOrderStatus::Received;
        }

        return $anyReceived ? PurchaseOrderStatus::PartiallyReceived : PurchaseOrderStatus::Approved;
    }

    private function lineIndexOf(string $sku): ?int
    {
        foreach ($this->lines as $index => $line) {
            if ($line->sku === $sku) {
                return $index;
            }
        }

        return null;
    }

    private function totalReceived(): int
    {
        $total = 0;
        foreach ($this->lines as $line) {
            $total += $line->receivedQuantity;
        }

        return $total;
    }

    /**
     * @param  list<PoLine> $lines
     * @return list<PoLine>
     */
    private static function normalizeLines(array $lines): array
    {
        $bySku = [];
        foreach ($lines as $line) {
            if ($line->sku === '') {
                throw ProcurementException::because('Una línea de la orden no puede tener SKU vacío.');
            }
            if (isset($bySku[$line->sku])) {
                throw ProcurementException::because("El SKU {$line->sku} está repetido en la orden de compra.");
            }
            $bySku[$line->sku] = $line;
        }

        return array_values($bySku);
    }

    private static function normalizeCurrency(string $currency): string
    {
        $currency = strtoupper(trim($currency));
        if (strlen($currency) !== 3) {
            throw ProcurementException::because('La moneda de la orden debe ser un código ISO-3 (p. ej. BOB).');
        }

        return $currency;
    }

    private static function normalizeIncoterm(string $incoterm): string
    {
        $incoterm = strtoupper(trim($incoterm));
        if ($incoterm === '') {
            throw ProcurementException::because('El incoterm de la orden no puede estar vacío.');
        }

        return $incoterm;
    }

    public function id(): PurchaseOrderId
    {
        return $this->id;
    }

    public function supplierId(): SupplierId
    {
        return $this->supplierId;
    }

    public function number(): string
    {
        return $this->number;
    }

    public function currency(): string
    {
        return $this->currency;
    }

    public function incoterm(): string
    {
        return $this->incoterm;
    }

    public function status(): PurchaseOrderStatus
    {
        return $this->status;
    }

    /**
     * ¿Es una OC de IMPORTACIÓN? Si lo es, su recepción NO crea stock directo: pasa por el depósito
     * transitorio aduanero (bonded) y el stock nace al nacionalizar (camino único de stock, I-040/I-082).
     */
    public function isImport(): bool
    {
        return $this->isImport;
    }

    /**
     * @return list<PoLine>
     */
    public function lines(): array
    {
        return $this->lines;
    }
}
