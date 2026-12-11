<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\Scene;

/**
 * Traduce la métrica elegida (modo de color) de un bin a un BUCKET discreto y a su color hex, para que el
 * cliente pinte el gemelo directamente sin recalcular (RT-002: lo mínimo para la escena). Que el bucket sea
 * discreto y acotado es a propósito: el export glTF (DX-002) genera UN material por bucket, no uno por bin.
 *
 * Paletas secuenciales/categóricas pensadas para ser legibles en claro y oscuro (alineado con la skill
 * `dataviz`): el bucket 0 es SIEMPRE «sin dato» (gris neutro). PHP puro y sin estado (Octane-safe).
 *
 * Modos:
 *  - occupancy: ocupación volumétrica del bin (used/max). Rampa verde→ámbar→rojo en 6 pasos.
 *  - rotation : clase de rotación A/B/C (velocidad de salida 30 días).
 *  - aging    : antigüedad de la entrada más vieja con stock (FEFO/merma), por días.
 */
final readonly class SceneColorizer
{
    public const string MODE_OCCUPANCY = 'occupancy';

    public const string MODE_ROTATION = 'rotation';

    public const string MODE_AGING = 'aging';

    /** Gris neutro del bucket 0 (sin dato) en todos los modos. */
    private const string NO_DATA = '#9ca3af';

    /** Rojo de alerta (tope de las rampas: lleno / clase rápida / muy viejo). */
    private const string HEX_RED = '#dc2626';

    /** Rampa de ocupación (6 pasos, verde→rojo); el índice 0 reservado al «sin dato». */
    private const array OCCUPANCY_RAMP = [
        self::NO_DATA, '#2563eb', '#16a34a', '#84cc16', '#eab308', '#f97316', self::HEX_RED,
    ];

    /** Paleta categórica de rotación: 0 sin dato, luego A (rápida), B, C (lenta). */
    private const array ROTATION_RAMP = [self::NO_DATA, self::HEX_RED, '#f59e0b', '#2563eb'];

    /** Rampa de antigüedad: 0 sin dato, luego fresco→muy viejo. */
    private const array AGING_RAMP = [self::NO_DATA, '#16a34a', '#eab308', '#f97316', self::HEX_RED];

    /** Cortes (días) de la antigüedad: <=7 fresco, <=30, <=90, >90 muy viejo. */
    private const array AGING_DAYS = [7, 30, 90];

    /** ¿Es un modo de color soportado? (para sanear el parámetro del endpoint). */
    public static function isMode(string $mode): bool
    {
        return in_array($mode, [self::MODE_OCCUPANCY, self::MODE_ROTATION, self::MODE_AGING], true);
    }

    public function __construct(
        private string $mode,
    ) {}

    /**
     * Paleta completa del modo vigente (índice = bucket). Base de los materiales del glTF.
     *
     * @return list<string>
     */
    public function palette(): array
    {
        return match ($this->mode) {
            self::MODE_ROTATION => self::ROTATION_RAMP,
            self::MODE_AGING => self::AGING_RAMP,
            default => self::OCCUPANCY_RAMP,
        };
    }

    public function mode(): string
    {
        return self::isMode($this->mode) ? $this->mode : self::MODE_OCCUPANCY;
    }

    /**
     * Bucket del bin para el modo vigente. `occupancy` null cuando no hay dato (sin volúmenes conocidos):
     * cae al bucket 0 salvo que haya unidades, donde se marca como «lleno sin medir» (último paso).
     *
     * @param array{occupancy: ?float, occupied_qty: int, rotation_class: ?string, age_days: ?int} $metric
     */
    public function bucketFor(array $metric): int
    {
        return match ($this->mode) {
            self::MODE_ROTATION => $this->rotationBucket($metric['rotation_class']),
            self::MODE_AGING => $this->agingBucket($metric['age_days']),
            default => $this->occupancyBucket($metric['occupancy'], $metric['occupied_qty']),
        };
    }

    /** Color hex del bucket (el gris «sin dato» si el bucket cae fuera de la paleta, por robustez). */
    public function colorFor(int $bucket): string
    {
        $palette = $this->palette();

        return $palette[$bucket] ?? self::NO_DATA;
    }

    private function occupancyBucket(?float $occupancy, int $occupiedQty): int
    {
        if ($occupancy === null) {
            // Sin volúmenes conocidos: con unidades se pinta como lleno (último paso); vacío al bucket 0.
            return $occupiedQty > 0 ? 6 : 0;
        }

        $clamped = max(0.0, min(1.0, $occupancy));

        // 6 pasos (1..6); 0% exacto y sin unidades se trata como vacío (bucket 1, el más frío).
        return 1 + (int) min(5, floor($clamped * 6.0));
    }

    private function rotationBucket(?string $rotationClass): int
    {
        return match (strtoupper((string) $rotationClass)) {
            'A' => 1,
            'B' => 2,
            'C' => 3,
            default => 0,
        };
    }

    private function agingBucket(?int $ageDays): int
    {
        if ($ageDays === null) {
            return 0;
        }

        foreach (self::AGING_DAYS as $index => $threshold) {
            if ($ageDays <= $threshold) {
                return $index + 1;
            }
        }

        return count(self::AGING_DAYS) + 1;
    }
}
