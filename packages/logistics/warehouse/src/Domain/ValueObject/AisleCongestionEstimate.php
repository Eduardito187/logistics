<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

/**
 * Estimación de congestión de un pasillo para una ventana horaria (AI-003, gemelo predictivo). Es una
 * ESTIMACIÓN determinista por regla (no un pronóstico de ML): el `pickLoad` es la demanda relativa de picks
 * del pasillo (Σ por bin de peso de rotación × unidades), `capacity` la cantidad de frentes de picking
 * (bins con stock) del pasillo, y `congestionIndex` = pickLoad × multiplicador de la ventana / capacity.
 * `level` clasifica ese índice en bandas fijas. PHP puro, inmutable.
 */
final readonly class AisleCongestionEstimate
{
    public const string LEVEL_LOW = 'low';

    public const string LEVEL_MODERATE = 'moderate';

    public const string LEVEL_HIGH = 'high';

    public const string LEVEL_CRITICAL = 'critical';

    public function __construct(
        public string $aisle,
        public string $window,
        public float $pickLoad,
        public int $capacity,
        public float $congestionIndex,
        public string $level,
    ) {}
}
