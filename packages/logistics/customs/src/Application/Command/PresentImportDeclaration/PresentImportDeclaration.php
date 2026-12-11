<?php

declare(strict_types=1);

namespace Logistics\Customs\Application\Command\PresentImportDeclaration;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de presentar la DUI/DIM de una entrada en depósito (I-027): registra el número oficial, la
 * aduana/recinto y, opcionalmente, el régimen aduanero. Transición `in_bond → declaration_presented`.
 */
final readonly class PresentImportDeclaration implements Command
{
    public function __construct(
        public string $bondedEntryId,
        public string $duiNumber,
        public ?string $customsOffice = null,
        public ?string $regime = null,
        // Actor auditado (I-035): sale del token en Presentation, nunca del body.
        public ?string $actorUserId = null,
        public ?string $actorDeviceId = null,
    ) {}
}
