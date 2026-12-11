<?php

declare(strict_types=1);

namespace Logistics\Customs\Application\Command\AbandonBondedEntry;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de declarar en ABANDONO aduanero una entrada cuyo plazo venció sin nacionalizar (I-009).
 * Lo dispara un operador o un barrido programado (la política de abandono vive fuera del agregado).
 */
final readonly class AbandonBondedEntry implements Command
{
    public function __construct(
        public string $bondedEntryId,
        public string $reason,
        // Actor auditado (I-035): sale del token en Presentation, nunca del body.
        public ?string $actorUserId = null,
        public ?string $actorDeviceId = null,
    ) {}
}
