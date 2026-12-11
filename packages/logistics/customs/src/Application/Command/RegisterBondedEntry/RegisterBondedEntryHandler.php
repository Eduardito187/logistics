<?php

declare(strict_types=1);

namespace Logistics\Customs\Application\Command\RegisterBondedEntry;

use DateTimeImmutable;
use Logistics\Customs\Domain\Contract\BondedEntryRepository;
use Logistics\Customs\Domain\Exception\CustomsException;
use Logistics\Customs\Domain\Model\BondedEntry;
use Logistics\Customs\Domain\ValueObject\BondedLine;
use Logistics\Customs\Domain\ValueObject\CustomsDocument;
use Logistics\Customs\Domain\ValueObject\CustomsDocumentType;
use Logistics\Customs\Domain\ValueObject\CustomsRegime;
use Logistics\Customs\Domain\ValueObject\DuiNumber;
use Logistics\Customs\Domain\ValueObject\ExchangeRate;
use Logistics\Customs\Domain\ValueObject\ImportCharges;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Registra la entrada en depósito transitorio, generando su id (UUID v7) y su referencia humana
 * correlativa (`BOND-000123`, nunca el UUID), y publica el hecho al outbox.
 *
 * @implements CommandHandler<RegisterBondedEntry>
 */
final readonly class RegisterBondedEntryHandler implements CommandHandler
{
    public function __construct(
        private BondedEntryRepository $entries,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof RegisterBondedEntry);

        // Idempotencia (I-040/I-081): si ya existe una entrada para esta OC de importación, no abrir otra.
        // El outbox reentrega at-least-once el evento que abre la entrada; esto evita entradas duplicadas.
        if ($command->purchaseOrderId !== null && trim($command->purchaseOrderId) !== ''
            && $this->entries->existsForPurchaseOrderId(trim($command->purchaseOrderId))) {
            return;
        }

        // Idempotencia general por clave estable (I-023): dedupe de re-POST/reentrega sin OC de procurement.
        if ($command->idempotencyKey !== null && trim($command->idempotencyKey) !== ''
            && $this->entries->existsForIdempotencyKey(trim($command->idempotencyKey))) {
            return;
        }

        $lines = [];
        foreach ($command->lines as $line) {
            $weight = $line['weight_grams'] ?? null;
            $lines[] = BondedLine::of(
                (string) $line['sku'],
                (int) $line['quantity'],
                (int) $line['unit_cost_cents'],
                $weight !== null ? (int) $weight : null,
            );
        }
        if ($lines === []) {
            throw CustomsException::because('La entrada en depósito debe tener al menos una línea.');
        }

        $documents = [];
        foreach ($command->documents as $document) {
            $issuedAt = $document['issued_at'] ?? null;
            $documents[] = CustomsDocument::of(
                CustomsDocumentType::fromLoose((string) $document['type']),
                (string) $document['reference'],
                is_string($issuedAt) ? $issuedAt : null,
            );
        }

        $exchangeRate = null;
        if ($command->exchangeRateFrom !== null && $command->exchangeRateTo !== null && $command->exchangeRateMicros !== null) {
            $exchangeRate = ExchangeRate::of(
                $command->exchangeRateFrom,
                $command->exchangeRateTo,
                $command->exchangeRateMicros,
            );
        }

        $entry = BondedEntry::register(
            $this->entries->nextIdentity(),
            $this->entries->nextReference(),
            $command->bondedNodeId,
            $command->destinationWarehouseId,
            $command->currency,
            new DateTimeImmutable($command->deadline),
            $lines,
            $command->supplierId,
            $command->purchaseOrderNumber,
            $command->incoterm,
            $documents,
            ImportCharges::of(
                $command->freightCents,
                $command->insuranceCents,
                $command->clearanceCents,
                $command->storageCents,
            ),
            $command->purchaseOrderId,
            CustomsRegime::tryFromLoose($command->regime),
            $command->duiNumber !== null && trim($command->duiNumber) !== '' ? DuiNumber::of($command->duiNumber) : null,
            $command->customsOffice,
            $exchangeRate,
            $command->countryOfOrigin,
            $command->foreignSupplierName,
            $command->idempotencyKey,
        );

        $this->entries->save($entry);

        $this->recordEvents->record($entry->releaseEvents(), 'customs.bonded_entry');
    }
}
