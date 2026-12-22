<?php

declare(strict_types=1);

namespace Logistics\Notifications\Application\ReadModel;

/**
 * Modelo de lectura de una observación de drift de stock para el panel (B4): nodo, magnitud, proporción,
 * si es accionable y cuándo se detectó. Deriva un `severity` legible a partir de la proporción para que
 * el panel pueda colorear/ordenar sin recalcular.
 */
final readonly class DriftObservationView
{
    public function __construct(
        public string $nodeId,
        public int $discrepancies,
        public int $checkedSkus,
        public float $ratio,
        public bool $actionable,
        public string $detectedAt,
    ) {}

    /**
     * @param array{node_id: string, discrepancies: int, checked_skus: int, ratio: float, actionable: bool, detected_at: string} $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            $row['node_id'],
            $row['discrepancies'],
            $row['checked_skus'],
            $row['ratio'],
            $row['actionable'],
            $row['detected_at'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'node_id' => $this->nodeId,
            'discrepancies' => $this->discrepancies,
            'checked_skus' => $this->checkedSkus,
            'ratio' => $this->ratio,
            'actionable' => $this->actionable,
            'detected_at' => $this->detectedAt,
        ];
    }
}
