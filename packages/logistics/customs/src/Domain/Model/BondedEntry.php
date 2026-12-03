<?php

declare(strict_types=1);

namespace Logistics\Customs\Domain\Model;

use DateTimeImmutable;
use Logistics\Customs\Domain\Event\BondedEntryCancelled;
use Logistics\Customs\Domain\Event\BondedEntryRegistered;
use Logistics\Customs\Domain\Event\CustomsDocumentAttached;
use Logistics\Customs\Domain\Event\GoodsNationalized;
use Logistics\Customs\Domain\Exception\CustomsException;
use Logistics\Customs\Domain\ValueObject\BondedEntryId;
use Logistics\Customs\Domain\ValueObject\BondedEntryStatus;
use Logistics\Customs\Domain\ValueObject\BondedLine;
use Logistics\Customs\Domain\ValueObject\CustomsDocument;
use Logistics\Customs\Domain\ValueObject\CustomsDocumentType;
use Logistics\Shared\Domain\Aggregate\AggregateRoot;

/**
 * Entrada en depósito transitorio aduanero (importación bajo régimen transitorio, ley de Bolivia).
 *
 * Frontera de consistencia: la cabecera (referencia humana, nodo de depósito, almacén destino, moneda,
 * incoterm, proveedor/PO opcionales, plazo del régimen, estado) y sus colecciones embebidas —líneas
 * (value objects {@see BondedLine}) y documentos aduaneros ({@see CustomsDocument})— persistidas como
 * JSONB en la misma fila, no en tablas aparte. La referencia (`BOND-000123`) la genera el repositorio;
 * el agregado nunca la deriva del UUID.
 *
 * Camino: in_bond → nationalized (emite el evento PIN {@see GoodsNationalized} que inventory consume por
 * outbox para crear stock propio en el almacén destino) o in_bond → cancelled. Ambos son terminales.
 */
final class BondedEntry extends AggregateRoot
{
    /**
     * @param list<BondedLine>      $lines
     * @param list<CustomsDocument> $documents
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
        ));

        return $entry;
    }

    /**
     * Reconstituye una entrada desde persistencia, sin grabar eventos (ya ocurrieron).
     *
     * @param list<BondedLine>      $lines
     * @param list<CustomsDocument> $documents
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
        );
    }

    /**
     * Adjunta un documento aduanero a la entrada. Solo mientras está en depósito.
     */
    public function attachDocument(CustomsDocument $document): void
    {
        if ($this->status !== BondedEntryStatus::InBond) {
            throw CustomsException::because('Solo se pueden adjuntar documentos a una entrada en depósito.');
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
     * Nacionaliza la mercadería (in_bond → nationalized). Emite el evento PIN con el almacén destino
     * (override opcional) y cada línea como stock propio a crear. Terminal.
     */
    public function nationalize(?string $warehouseIdOverride = null): void
    {
        if ($this->status !== BondedEntryStatus::InBond) {
            throw CustomsException::because('Solo se puede nacionalizar una entrada que está en depósito.');
        }
        $warehouseId = $warehouseIdOverride !== null && trim($warehouseIdOverride) !== ''
            ? trim($warehouseIdOverride)
            : $this->destinationWarehouseId;

        $eventLines = array_map(
            static fn (BondedLine $line): array => [
                'sku' => $line->sku,
                'accepted' => $line->quantity,
                'unit_cost_cents' => $line->unitCostCents,
                'expires_at' => null,
            ],
            $this->lines,
        );

        $this->status = BondedEntryStatus::Nationalized;
        $this->recordEvent(new GoodsNationalized(
            $this->id->toString(),
            $this->reference,
            $warehouseId,
            $this->currency,
            array_values($eventLines),
        ));
    }

    /**
     * Anula la entrada (in_bond → cancelled). Terminal.
     */
    public function cancel(string $reason): void
    {
        if ($this->status !== BondedEntryStatus::InBond) {
            throw CustomsException::because('Solo se puede anular una entrada que está en depósito.');
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw CustomsException::because('La anulación debe indicar un motivo.');
        }
        $this->status = BondedEntryStatus::Cancelled;
        $this->recordEvent(new BondedEntryCancelled($this->id->toString(), $this->reference, $reason));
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

    public function deadline(): DateTimeImmutable
    {
        return $this->deadline;
    }

    public function status(): BondedEntryStatus
    {
        return $this->status;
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
     * Primera referencia de DUI adjunta, si existe (para los resúmenes/alertas). Null si no hay.
     */
    public function duiReference(): ?string
    {
        foreach ($this->documents as $document) {
            if ($document->type === CustomsDocumentType::Dui) {
                return $document->reference;
            }
        }

        return null;
    }
}
