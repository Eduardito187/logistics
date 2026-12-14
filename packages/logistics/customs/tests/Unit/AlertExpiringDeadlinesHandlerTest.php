<?php

declare(strict_types=1);

use Logistics\Customs\Application\Command\AlertExpiringDeadlines\AlertExpiringDeadlines;
use Logistics\Customs\Application\Command\AlertExpiringDeadlines\AlertExpiringDeadlinesHandler;
use Logistics\Customs\Domain\Contract\BondedEntryRepository;
use Logistics\Customs\Domain\Model\BondedEntry;
use Logistics\Customs\Domain\ValueObject\BondedEntryId;
use Logistics\Customs\Domain\ValueObject\BondedLine;
use Logistics\Customs\Domain\ValueObject\CustomsDocument;
use Logistics\Customs\Domain\ValueObject\CustomsDocumentType;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Outbox\Domain\Contract\OutboxStore;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Shared\Domain\Clock\Clock;

const ALERTDEADLINESTEST_DATE = '2026-12-01';

// --- Fakes en memoria (PHP puro, sin Laravel) -------------------------------------------------

function customsBondedEntry(string $deadline, ?string $dui = null): BondedEntry
{
    $documents = $dui !== null ? [CustomsDocument::of(CustomsDocumentType::Dui, $dui)] : [];

    return BondedEntry::register(
        BondedEntryId::generate(),
        'BOND-'.substr(md5($deadline.$dui), 0, 6),
        'node-bond-1',
        'wh-dest-1',
        'BOB',
        new DateTimeImmutable($deadline),
        [BondedLine::of('DIS-TV-55', 5, 100000)],
        null,
        null,
        'CIF',
        $documents,
    );
}

/**
 * @param list<BondedEntry> $entries
 */
function customsInBondRepo(array $entries): BondedEntryRepository
{
    return new class($entries) implements BondedEntryRepository
    {
        /** @param list<BondedEntry> $entries */
        public function __construct(private array $entries) {}

        public function nextIdentity(): BondedEntryId
        {
            return BondedEntryId::generate();
        }

        public function nextReference(): string
        {
            return 'BOND-000000';
        }

        public function save(BondedEntry $entry): void
        {
            // Fake de test: el barrido no persiste entradas, solo las lee; no se guarda nada.
        }

        public function findById(BondedEntryId $id): ?BondedEntry
        {
            return null;
        }

        public function findByReference(string $reference): ?BondedEntry
        {
            return null;
        }

        public function existsForPurchaseOrderId(string $purchaseOrderId): bool
        {
            return false;
        }

        public function existsForIdempotencyKey(string $idempotencyKey): bool
        {
            return false;
        }

        public function paginate(
            ?string $status,
            ?string $bondedNodeId,
            ?string $supplierId,
            ?string $q,
            int $page,
            int $perPage,
        ): array {
            return ['items' => $this->entries, 'total' => count($this->entries)];
        }

        public function all(): array
        {
            return $this->entries;
        }

        public function filter(?string $status, ?string $bondedNodeId, ?int $limit = null, ?int $offset = null): array
        {
            return $this->entries;
        }

        public function countFilter(?string $status, ?string $bondedNodeId): int
        {
            return count($this->entries);
        }

        public function inBond(): array
        {
            return $this->entries;
        }
    };
}

function customsCollectingStore(): OutboxStore
{
    return new class implements OutboxStore
    {
        /** @var list<OutboxMessage> */
        public array $appended = [];

        public function append(OutboxMessage $message): void
        {
            $this->appended[] = $message;
        }

        public function pullBatch(int $limit, DateTimeImmutable $now): array
        {
            return [];
        }

        public function save(OutboxMessage $message): void
        {
            // Fake de test: el store colecciona en `append()`; `save()` no se ejercita en este barrido.
        }
    };
}

function customsFixedClock(string $date): Clock
{
    return new class($date) implements Clock
    {
        public function __construct(private string $date) {}

        public function now(): DateTimeImmutable
        {
            return new DateTimeImmutable($this->date);
        }
    };
}

function customsAlertHandler(array $entries, OutboxStore $store, string $today = ALERTDEADLINESTEST_DATE): AlertExpiringDeadlinesHandler
{
    $clock = customsFixedClock($today);

    return new AlertExpiringDeadlinesHandler(
        customsInBondRepo($entries),
        new RecordDomainEvents($store, $clock),
        $clock,
    );
}

// --- Tests ------------------------------------------------------------------------------------

it('emite la alerta con las entradas dentro de la ventana y clasifica vencidas / por vencer', function (): void {
    $store = customsCollectingStore();
    $handler = customsAlertHandler(
        [
            customsBondedEntry('2026-11-20', 'DUI-1'), // vencida
            customsBondedEntry('2026-12-05'),          // por vencer (≤15 días)
            customsBondedEntry('2027-06-01'),          // fuera de la ventana
        ],
        $store,
        ALERTDEADLINESTEST_DATE,
    );

    $handler->handle(new AlertExpiringDeadlines(days: 15));

    expect($handler->lastExpired())->toBe(1)
        ->and($handler->lastExpiring())->toBe(1)
        ->and($handler->lastTotal())->toBe(2)
        ->and($handler->lastEmitted())->toBeTrue()
        ->and($store->appended)->toHaveCount(1);

    $payload = $store->appended[0]->payload();
    expect($store->appended[0]->eventName())->toBe('customs.deadlines_expiry_alerted')
        ->and($payload['expired_count'])->toBe(1)
        ->and($payload['expiring_count'])->toBe(1)
        ->and($payload['total_count'])->toBe(2)
        ->and($payload['threshold_days'])->toBe(15)
        ->and($payload['entries'])->toHaveCount(2)
        ->and($payload['entries'][0]['dui'])->toBe('DUI-1')
        ->and($payload['entries'][0]['expired'])->toBeTrue();
});

it('no emite nada si no hay entradas dentro de la ventana (no ensucia el outbox)', function (): void {
    $store = customsCollectingStore();
    $handler = customsAlertHandler([customsBondedEntry('2027-06-01')], $store, ALERTDEADLINESTEST_DATE);

    $handler->handle(new AlertExpiringDeadlines(days: 15));

    expect($handler->lastTotal())->toBe(0)
        ->and($handler->lastEmitted())->toBeFalse()
        ->and($store->appended)->toHaveCount(0);
});

it('usa el umbral por defecto del handler cuando no se fuerza', function (): void {
    $store = customsCollectingStore();
    // Plazo a 10 días: dentro del default de 15.
    $handler = customsAlertHandler([customsBondedEntry('2026-12-11')], $store, ALERTDEADLINESTEST_DATE);

    $handler->handle(new AlertExpiringDeadlines);

    expect($store->appended)->toHaveCount(1)
        ->and($store->appended[0]->payload()['threshold_days'])->toBe(AlertExpiringDeadlinesHandler::DEFAULT_ALERT_DAYS);
});
