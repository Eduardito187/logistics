<?php

declare(strict_types=1);

namespace Logistics\Customs\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se presentó la Declaración Única de Importación (DUI/DIM) de una entrada en depósito (I-027): se registró
 * el número oficial, la aduana/recinto y, opcionalmente, el régimen aduanero. Transición de estado
 * `in_bond → declaration_presented`.
 */
final readonly class ImportDeclarationPresented extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $reference,
        public string $duiNumber,
        public ?string $customsOffice,
        public ?string $regime,
        public ?string $actorUserId = null,
        public ?string $actorDeviceId = null,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'customs.import_declaration_presented';
    }

    public function payload(): array
    {
        return [
            'reference' => $this->reference,
            'dui_number' => $this->duiNumber,
            'customs_office' => $this->customsOffice,
            'regime' => $this->regime,
            'actor_user_id' => $this->actorUserId,
            'actor_device_id' => $this->actorDeviceId,
        ];
    }
}
