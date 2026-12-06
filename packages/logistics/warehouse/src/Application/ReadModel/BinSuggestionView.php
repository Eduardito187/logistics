<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\ReadModel;

use Logistics\Warehouse\Domain\ValueObject\RankedBin;

/**
 * Sugerencia de bin del slotting (OLA VI, F11.3): el bin recomendado para un put-away, con su puntaje y la
 * razón legible (en inglés). La consume el put-away (preselección + mensaje) y la app. Primitivos.
 */
final readonly class BinSuggestionView
{
    public function __construct(
        public string $locationId,
        public string $code,
        public string $pathLabel,
        public float $score,
        public string $reason,
    ) {}

    public static function fromRanked(RankedBin $bin): self
    {
        return new self($bin->locationId, $bin->code, $bin->pathLabel, $bin->score, $bin->reason);
    }

    /**
     * @return array{location_id: string, code: string, path_label: string, score: float, reason: string}
     */
    public function toArray(): array
    {
        return [
            'location_id' => $this->locationId,
            'code' => $this->code,
            'path_label' => $this->pathLabel,
            'score' => $this->score,
            'reason' => $this->reason,
        ];
    }
}
