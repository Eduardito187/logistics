<?php

declare(strict_types=1);

namespace Logistics\Customs\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se adjuntó un documento aduanero (DUI, póliza, manifiesto, otro) a una entrada en depósito.
 */
final readonly class CustomsDocumentAttached extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $reference,
        public string $documentType,
        public string $documentReference,
        public ?string $issuedAt,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'customs.document_attached';
    }

    public function payload(): array
    {
        return [
            'reference' => $this->reference,
            'document_type' => $this->documentType,
            'document_reference' => $this->documentReference,
            'issued_at' => $this->issuedAt,
        ];
    }
}
