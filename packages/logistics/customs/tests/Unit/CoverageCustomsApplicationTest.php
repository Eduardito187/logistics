<?php

declare(strict_types=1);

use Logistics\Customs\Application\Command\AbandonBondedEntry\AbandonBondedEntry;
use Logistics\Customs\Application\Command\AbandonBondedEntry\AbandonBondedEntryHandler;
use Logistics\Customs\Application\Command\PartiallyNationalizeBondedEntry\PartiallyNationalizeBondedEntry;
use Logistics\Customs\Application\Command\PartiallyNationalizeBondedEntry\PartiallyNationalizeBondedEntryHandler;
use Logistics\Customs\Application\Command\PresentImportDeclaration\PresentImportDeclaration;
use Logistics\Customs\Application\Command\PresentImportDeclaration\PresentImportDeclarationHandler;
use Logistics\Customs\Application\Contract\ImportCostingErp;
use Logistics\Customs\Application\Query\GetBondedEntryByReference\GetBondedEntryByReference;
use Logistics\Customs\Application\Query\GetBondedEntryByReference\GetBondedEntryByReferenceHandler;
use Logistics\Customs\Application\Query\ListBondedEntriesPage\ListBondedEntriesPage;
use Logistics\Customs\Application\Query\ListBondedEntriesPage\ListBondedEntriesPageHandler;
use Logistics\Customs\Application\ReadModel\BondedEntryView;
use Logistics\Customs\Application\ReadModel\PaginatedBondedEntries;
use Logistics\Customs\Application\Service\ImportCostingResolver;
use Logistics\Customs\Domain\Contract\BondedEntryRepository;
use Logistics\Customs\Domain\Exception\CustomsException;
use Logistics\Customs\Domain\Model\BondedEntry;
use Logistics\Customs\Domain\Service\ImportLandedCostCalculator;
use Logistics\Customs\Domain\ValueObject\BondedEntryId;
use Logistics\Customs\Domain\ValueObject\BondedEntryStatus;
use Logistics\Customs\Domain\ValueObject\BondedLine;
use Logistics\Customs\Infrastructure\Erp\LoggingImportCostingErp;
use Logistics\Customs\Infrastructure\Outbox\PostImportCostingToSapDispatcher;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Outbox\Domain\Contract\OutboxStore;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Outbox\Domain\ValueObject\OutboxMessageId;
use Logistics\Outbox\Domain\ValueObject\OutboxStatus;
use Logistics\Shared\Domain\Clock\Clock;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Psr\Log\AbstractLogger;

// --- Fakes en memoria (PHP puro, sin Laravel) -------------------------------------------------

/**
 * Arma una entrada en depósito abierta (in_bond) con una línea, SIN eventos pendientes (reconstituida):
 * así `releaseEvents()` tras la acción bajo prueba devuelve solo el evento de esa acción.
 */
function cuscovEntry(string $reference = 'BOND-000777'): BondedEntry
{
    return BondedEntry::reconstitute(
        BondedEntryId::generate(),
        $reference,
        'node-bond-1',
        'wh-dest-1',
        'BOB',
        'CIF',
        null,
        null,
        new DateTimeImmutable('2027-01-31'),
        BondedEntryStatus::InBond,
        [BondedLine::of('DIS-TV-55', 10, 123450)],
        [],
    );
}

/**
 * Repositorio de dominio en memoria: resuelve findById/findByReference desde los mapas inyectados
 * y devuelve la página inyectada en paginate(). El resto de métodos son inertes (no se ejercitan aquí).
 *
 * @param array<string, BondedEntry>                       $byId
 * @param array<string, BondedEntry>                       $byRef
 * @param array{items: list<BondedEntry>, total: int}|null $paginate
 */
function cuscovRepo(array $byId = [], array $byRef = [], ?array $paginate = null): BondedEntryRepository
{
    return new class($byId, $byRef, $paginate) implements BondedEntryRepository
    {
        /** @var list<array{status: ?string, bondedNodeId: ?string, supplierId: ?string, q: ?string, page: int, perPage: int}> */
        public array $paginateCalls = [];

        /** @var list<BondedEntry> */
        public array $saved = [];

        /**
         * @param array<string, BondedEntry>                       $byId
         * @param array<string, BondedEntry>                       $byRef
         * @param array{items: list<BondedEntry>, total: int}|null $paginate
         */
        public function __construct(
            private array $byId,
            private array $byRef,
            private ?array $paginate,
        ) {}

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
            $this->saved[] = $entry;
        }

        public function findById(BondedEntryId $id): ?BondedEntry
        {
            return $this->byId[$id->toString()] ?? null;
        }

        public function findByReference(string $reference): ?BondedEntry
        {
            return $this->byRef[$reference] ?? null;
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
            $this->paginateCalls[] = [
                'status' => $status,
                'bondedNodeId' => $bondedNodeId,
                'supplierId' => $supplierId,
                'q' => $q,
                'page' => $page,
                'perPage' => $perPage,
            ];

            return $this->paginate ?? ['items' => [], 'total' => 0];
        }

        public function all(): array
        {
            return array_values($this->byId);
        }

        public function filter(?string $status, ?string $bondedNodeId, ?int $limit = null, ?int $offset = null): array
        {
            return array_values($this->byId);
        }

        public function countFilter(?string $status, ?string $bondedNodeId): int
        {
            return count($this->byId);
        }

        public function inBond(): array
        {
            return array_values($this->byId);
        }
    };
}

/**
 * Store de outbox que colecciona los mensajes grabados.
 */
function cuscovStore(): OutboxStore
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
            // Fake de test: la grabación se colecciona en append().
        }
    };
}

function cuscovClock(string $date = '2026-12-10T00:00:00+00:00'): Clock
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

function cuscovRecordEvents(OutboxStore $store): RecordDomainEvents
{
    return new RecordDomainEvents($store, cuscovClock());
}

/**
 * Mensaje de outbox mínimo para los dispatchers (payload + nombre de evento).
 *
 * @param array<string, mixed> $payload
 */
function cuscovOutboxMessage(array $payload, string $eventName): OutboxMessage
{
    $now = new DateTimeImmutable('2026-12-10T00:00:00+00:00');

    return OutboxMessage::restore(
        OutboxMessageId::generate(),
        Uuid::generate(),
        'customs.bonded_entry',
        Uuid::generate()->value,
        $eventName,
        $payload,
        OutboxStatus::Pending,
        0,
        $now,
        $now,
        null,
        null,
    );
}

// --- Query: GetBondedEntryByReference ---------------------------------------------------------

it('devuelve la vista de lectura buscando por referencia humana', function (): void {
    $entry = cuscovEntry('BOND-000123');
    $handler = new GetBondedEntryByReferenceHandler(cuscovRepo(byRef: ['BOND-000123' => $entry]));

    $view = $handler->handle(new GetBondedEntryByReference('BOND-000123'));

    expect($view)->toBeInstanceOf(BondedEntryView::class)
        ->and($view->reference)->toBe('BOND-000123');
});

it('devuelve null cuando la referencia no existe', function (): void {
    $handler = new GetBondedEntryByReferenceHandler(cuscovRepo());

    expect($handler->handle(new GetBondedEntryByReference('BOND-404')))->toBeNull();
});

// --- Query: ListBondedEntriesPage -------------------------------------------------------------

it('pagina delegando en el repositorio y mapea a vistas de lectura', function (): void {
    $repo = cuscovRepo(paginate: ['items' => [cuscovEntry('BOND-000001')], 'total' => 1]);
    $handler = new ListBondedEntriesPageHandler($repo);

    $page = $handler->handle(new ListBondedEntriesPage(status: 'in_bond', page: 2, perPage: 5));

    expect($page)->toBeInstanceOf(PaginatedBondedEntries::class)
        ->and($page->total)->toBe(1)
        ->and($page->page)->toBe(2)
        ->and($page->perPage)->toBe(5)
        ->and($page->items)->toHaveCount(1)
        ->and($page->items[0])->toBeInstanceOf(BondedEntryView::class);
});

it('normaliza page y per_page fuera de rango antes de consultar', function (): void {
    $repo = cuscovRepo();
    $handler = new ListBondedEntriesPageHandler($repo);

    // page 0 → 1; perPage 9999 → tope 200.
    $handler->handle(new ListBondedEntriesPage(page: 0, perPage: 9999));

    expect($repo->paginateCalls[0]['page'])->toBe(1)
        ->and($repo->paginateCalls[0]['perPage'])->toBe(200);
});

// --- ReadModel: PaginatedBondedEntries --------------------------------------------------------

it('serializa la página con su meta y calcula last_page', function (): void {
    $page = new PaginatedBondedEntries(
        [BondedEntryView::fromDomain(cuscovEntry('BOND-000050'))],
        total: 42,
        page: 2,
        perPage: 10,
    );

    $array = $page->toArray();

    expect($array['meta'])->toBe([
        'total' => 42,
        'page' => 2,
        'per_page' => 10,
        'last_page' => 5,
    ])
        ->and($array['data'])->toHaveCount(1)
        ->and($array['data'][0]['reference'])->toBe('BOND-000050');
});

it('reporta last_page 1 cuando la página está vacía', function (): void {
    $page = new PaginatedBondedEntries([], total: 0, page: 1, perPage: 20);

    expect($page->toArray()['meta']['last_page'])->toBe(1);
});

// --- Command: AbandonBondedEntry --------------------------------------------------------------

it('declara en abandono una entrada abierta y graba el evento', function (): void {
    $entry = cuscovEntry();
    $store = cuscovStore();
    $repo = cuscovRepo(byId: [$entry->id()->toString() => $entry]);
    $handler = new AbandonBondedEntryHandler($repo, cuscovRecordEvents($store));

    $handler->handle(new AbandonBondedEntry(
        bondedEntryId: $entry->id()->toString(),
        reason: 'plazo vencido sin nacionalizar',
    ));

    expect($repo->saved)->toHaveCount(1)
        ->and($store->appended)->toHaveCount(1)
        ->and($store->appended[0]->eventName())->toBe('customs.bonded_entry_abandoned');
});

it('lanza si la entrada a abandonar no existe', function (): void {
    $handler = new AbandonBondedEntryHandler(cuscovRepo(), cuscovRecordEvents(cuscovStore()));

    expect(fn () => $handler->handle(new AbandonBondedEntry(
        bondedEntryId: BondedEntryId::generate()->toString(),
        reason: 'x',
    )))->toThrow(CustomsException::class);
});

// --- Command: PresentImportDeclaration --------------------------------------------------------

it('presenta la DUI de una entrada abierta y graba el evento', function (): void {
    $entry = cuscovEntry();
    $store = cuscovStore();
    $repo = cuscovRepo(byId: [$entry->id()->toString() => $entry]);
    $handler = new PresentImportDeclarationHandler($repo, cuscovRecordEvents($store));

    $handler->handle(new PresentImportDeclaration(
        bondedEntryId: $entry->id()->toString(),
        duiNumber: '2026 114 C 114477',
        customsOffice: 'Aduana Interior La Paz',
        regime: 'import_for_consumption',
    ));

    expect($repo->saved)->toHaveCount(1)
        ->and($store->appended)->toHaveCount(1)
        ->and($store->appended[0]->eventName())->toBe('customs.import_declaration_presented')
        ->and($entry->status()->value)->toBe('declaration_presented');
});

it('lanza si la entrada para presentar DUI no existe', function (): void {
    $handler = new PresentImportDeclarationHandler(cuscovRepo(), cuscovRecordEvents(cuscovStore()));

    expect(fn () => $handler->handle(new PresentImportDeclaration(
        bondedEntryId: BondedEntryId::generate()->toString(),
        duiNumber: '2026 114 C 114477',
    )))->toThrow(CustomsException::class);
});

// --- Command: PartiallyNationalizeBondedEntry -------------------------------------------------

function cuscovCostingResolver(): ImportCostingResolver
{
    // Config vacía: tasas 0 y prorrateo por defecto; el landed unit = costo crudo (retrocompatible).
    return new ImportCostingResolver(new ImportLandedCostCalculator, []);
}

it('nacionaliza parcialmente y graba el PIN del lote aceptado', function (): void {
    $entry = cuscovEntry();
    $store = cuscovStore();
    $repo = cuscovRepo(byId: [$entry->id()->toString() => $entry]);
    $handler = new PartiallyNationalizeBondedEntryHandler($repo, cuscovRecordEvents($store), cuscovCostingResolver());

    $handler->handle(new PartiallyNationalizeBondedEntry(
        bondedEntryId: $entry->id()->toString(),
        decisions: [['sku' => 'DIS-TV-55', 'accepted' => 4]],
    ));

    expect($repo->saved)->toHaveCount(1)
        ->and($store->appended)->toHaveCount(1)
        ->and($store->appended[0]->eventName())->toBe('customs.goods_nationalized')
        ->and($entry->status()->value)->toBe('partially_nationalized')
        ->and($entry->remainingForSku('DIS-TV-55'))->toBe(6);
});

it('lanza si la entrada a nacionalizar parcialmente no existe', function (): void {
    $handler = new PartiallyNationalizeBondedEntryHandler(
        cuscovRepo(),
        cuscovRecordEvents(cuscovStore()),
        cuscovCostingResolver(),
    );

    expect(fn () => $handler->handle(new PartiallyNationalizeBondedEntry(
        bondedEntryId: BondedEntryId::generate()->toString(),
        decisions: [['sku' => 'DIS-TV-55', 'accepted' => 1]],
    )))->toThrow(CustomsException::class);
});

// --- Infrastructure: LoggingImportCostingErp --------------------------------------------------

it('loguea el costeo nacionalizado con sus datos clave', function (): void {
    $logger = new class extends AbstractLogger
    {
        /** @var list<array{level: mixed, message: string, context: array<string, mixed>}> */
        public array $entries = [];

        public function log($level, string | Stringable $message, array $context = []): void
        {
            $this->entries[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
        }
    };

    (new LoggingImportCostingErp($logger))->postNationalizedCosting([
        'bonded_entry_id' => 'be-1',
        'reference' => 'BOND-000001',
        'purchase_order_id' => 'po-1',
        'cost_totals' => ['landed_total_cents' => 500000],
    ]);

    expect($logger->entries)->toHaveCount(1)
        ->and($logger->entries[0]['context']['reference'])->toBe('BOND-000001')
        ->and($logger->entries[0]['context']['cost_totals'])->toBe(['landed_total_cents' => 500000]);
});

it('es un no-op sin logger inyectado', function (): void {
    (new LoggingImportCostingErp)->postNationalizedCosting(['reference' => 'BOND-000002']);

    // No explota sin logger: basta con que no lance.
    expect(true)->toBeTrue();
});

// --- Infrastructure: PostImportCostingToSapDispatcher -----------------------------------------

it('reenvía al ERP el payload del evento customs.goods_nationalized', function (): void {
    $erp = new class implements ImportCostingErp
    {
        /** @var array<string, mixed>|null */
        public ?array $received = null;

        public function postNationalizedCosting(array $costing): void
        {
            $this->received = $costing;
        }
    };

    $dispatcher = new PostImportCostingToSapDispatcher($erp);
    $dispatcher->dispatch(cuscovOutboxMessage(['reference' => 'BOND-000003'], 'customs.goods_nationalized'));

    expect($erp->received)->toBe(['reference' => 'BOND-000003']);
});

it('ignora los eventos del outbox que no son de nacionalización', function (): void {
    $erp = new class implements ImportCostingErp
    {
        public bool $called = false;

        public function postNationalizedCosting(array $costing): void
        {
            $this->called = true;
        }
    };

    $dispatcher = new PostImportCostingToSapDispatcher($erp);
    $dispatcher->dispatch(cuscovOutboxMessage(['reference' => 'BOND-000004'], 'customs.bonded_entry_registered'));

    expect($erp->called)->toBeFalse();
});
