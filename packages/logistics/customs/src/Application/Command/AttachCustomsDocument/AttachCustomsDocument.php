<?php

declare(strict_types=1);

namespace Logistics\Customs\Application\Command\AttachCustomsDocument;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de adjuntar un documento aduanero (DUI, póliza, manifiesto, otro) a una entrada en depósito.
 */
final readonly class AttachCustomsDocument implements Command
{
    public function __construct(
        public string $bondedEntryId,
        public string $type,
        public string $reference,
        public ?string $issuedAt = null,
    ) {}
}
