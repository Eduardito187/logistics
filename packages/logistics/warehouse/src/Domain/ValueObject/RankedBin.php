<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

/**
 * Resultado del slotting (OLA VI, F11.3): un bin candidato con su puntaje y la razón legible (en inglés) por
 * la que fue elegido. Mayor `score` = mejor. PHP puro, inmutable.
 */
final readonly class RankedBin
{
    public function __construct(
        public string $locationId,
        public string $code,
        public string $pathLabel,
        public float $score,
        public string $reason,
    ) {}
}
