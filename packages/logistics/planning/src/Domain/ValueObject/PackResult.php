<?php

declare(strict_types=1);

namespace Logistics\Planning\Domain\ValueObject;

/**
 * Resultado de evaluar si una carga cabe en un camión. Lleva, además del veredicto, CÓMO se decidió:
 *
 * - `method` = 'volumetric': se corrió el empaque geométrico (había dimensiones L×A×H del cajón y de
 *   todas las cajas). `volumeUtilization` es el volumen ocupado por las cajas sobre el volumen interior
 *   del cajón (0..1).
 * - `method` = 'heuristic': no había dimensiones suficientes y se decidió por la heurística kg/m3 de
 *   siempre. `volumeUtilization` es, si se aportó, la ocupación en m3 del chequeo kg/m3; si no, 0.
 *
 * Dato puro, inmutable, de salida del VolumetricPacker y de reportería del empaque.
 */
final readonly class PackResult
{
    public const string METHOD_VOLUMETRIC = 'volumetric';

    public const string METHOD_HEURISTIC = 'heuristic';

    private function __construct(
        public bool $fits,
        public string $method,
        public float $volumeUtilization,
    ) {}

    /**
     * Resultado del empaque geométrico (se usaron dimensiones reales).
     */
    public static function volumetric(bool $fits, float $volumeUtilization): self
    {
        return new self($fits, self::METHOD_VOLUMETRIC, self::clamp($volumeUtilization));
    }

    /**
     * Resultado degradado a la heurística kg/m3 (faltaban dimensiones): el veredicto lo pone el chequeo
     * kg/m3 de siempre, no la geometría.
     */
    public static function heuristic(bool $fits, float $volumeUtilization = 0.0): self
    {
        return new self($fits, self::METHOD_HEURISTIC, self::clamp($volumeUtilization));
    }

    public function isVolumetric(): bool
    {
        return $this->method === self::METHOD_VOLUMETRIC;
    }

    /**
     * La ocupación siempre vive en 0..1: se recorta por si el llamador aporta un valor fuera de rango.
     */
    private static function clamp(float $utilization): float
    {
        return max(0.0, min(1.0, $utilization));
    }
}
