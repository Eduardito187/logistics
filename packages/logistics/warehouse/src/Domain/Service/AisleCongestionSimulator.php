<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Service;

use Logistics\Warehouse\Domain\ValueObject\AisleCongestionEstimate;

/**
 * Simulador de congestión de pasillos (AI-003, gemelo predictivo): estima, por REGLA simple y determinista
 * (NO ML), cuánta presión de picking soporta cada pasillo en una ventana horaria dada. Se etiqueta siempre
 * como ESTIMACIÓN: no es un pronóstico, es la demanda relativa que ya se ve en los datos proyectada por un
 * multiplicador por ventana.
 *
 * Cómo se calcula, por pasillo:
 *   - `pickLoad` = Σ por bin con stock de (peso de rotación × unidades), con peso A=3, B=2, C/sin-clase=1:
 *     los pasillos con mercadería caliente y mucha unidad concentran más picks;
 *   - `capacity` = cantidad de frentes de picking (bins con stock) del pasillo: a más frentes, más se reparte;
 *   - por cada ventana: `congestionIndex` = pickLoad × multiplicador / (capacity × throughput por frente);
 *   - `level` clasifica ese índice en bandas fijas (low/moderate/high/critical).
 *
 * PHP puro y DETERMINISTA: no consulta nada; recibe los bins (primitivos del layout) y el perfil de demanda.
 */
final class AisleCongestionSimulator
{
    /** Picks que un frente (bin) despacha por ventana sin congestionarse: normaliza el índice. */
    private const float THROUGHPUT_PER_FACE = 8.0;

    /** Pesos de rotación: la clase A concentra más picks que la C. */
    private const array ROTATION_WEIGHT = ['A' => 3.0, 'B' => 2.0, 'C' => 1.0];

    /** Peso por defecto para un bin sin clase de rotación. */
    private const float DEFAULT_WEIGHT = 1.0;

    /** Bandas del índice de congestión (límite superior EXCLUSIVO de cada nivel salvo el crítico). */
    private const float MODERATE_AT = 0.75;

    private const float HIGH_AT = 1.0;

    private const float CRITICAL_AT = 1.5;

    /**
     * Perfil de demanda por defecto: una jornada con pico de media mañana (relativo a 1.0 = demanda base).
     *
     * @var list<array{window: string, multiplier: float}>
     */
    private const array DEFAULT_PROFILE = [
        ['window' => 'morning', 'multiplier' => 1.0],
        ['window' => 'midday_peak', 'multiplier' => 1.6],
        ['window' => 'afternoon', 'multiplier' => 1.2],
    ];

    /**
     * Estima la congestión de cada pasillo para cada ventana del perfil.
     *
     * @param  list<array{aisle: ?string, occupied_qty: int, rotation_class: ?string}> $bins
     * @param  list<array{window: string, multiplier: float}>                          $profile ventanas; vacío = {@see self::DEFAULT_PROFILE}
     * @return list<AisleCongestionEstimate>                                           ordenadas por índice desc, luego pasillo y ventana
     */
    public function simulate(array $bins, array $profile = []): array
    {
        $windows = $profile === [] ? self::DEFAULT_PROFILE : $profile;

        /** @var array<string, array{load: float, faces: int}> $byAisle */
        $byAisle = [];
        foreach ($bins as $bin) {
            if ($bin['occupied_qty'] <= 0) {
                continue;
            }
            $aisle = $bin['aisle'] !== null && trim($bin['aisle']) !== '' ? trim($bin['aisle']) : 'unassigned';
            if (!isset($byAisle[$aisle])) {
                $byAisle[$aisle] = ['load' => 0.0, 'faces' => 0];
            }
            $weight = self::ROTATION_WEIGHT[$bin['rotation_class']] ?? self::DEFAULT_WEIGHT;
            $byAisle[$aisle]['load'] += $weight * $bin['occupied_qty'];
            $byAisle[$aisle]['faces']++;
        }

        $estimates = [];
        foreach ($byAisle as $aisleKey => $data) {
            // Un código de pasillo numérico («1») se vuelve clave int del array: se normaliza a string.
            $aisle = (string) $aisleKey;
            foreach ($windows as $window) {
                $estimates[] = $this->estimate($aisle, $window['window'], $data['load'], $data['faces'], $window['multiplier']);
            }
        }

        usort($estimates, static function (AisleCongestionEstimate $a, AisleCongestionEstimate $b): int {
            // Más congestionado primero; empate: pasillo y luego ventana, para un orden estable.
            return $b->congestionIndex <=> $a->congestionIndex
                ?: strcmp($a->aisle, $b->aisle)
                ?: strcmp($a->window, $b->window);
        });

        return $estimates;
    }

    /**
     * Estima el cuello de botella del MUELLE (AI-003): toda la carga de picks del nodo compite por las
     * puertas de salida. `pickLoad` es la carga total del nodo, `capacity` el número de puertas (`$dockDoors`,
     * mínimo 1), y el índice se calcula igual que un pasillo pero contra la capacidad del muelle. Una entrada
     * por ventana del perfil, ordenadas por índice desc.
     *
     * @param  list<array{aisle: ?string, occupied_qty: int, rotation_class: ?string}> $bins
     * @param  list<array{window: string, multiplier: float}>                          $profile ventanas; vacío = {@see self::DEFAULT_PROFILE}
     * @return list<AisleCongestionEstimate>
     */
    public function dockBottleneck(array $bins, int $dockDoors = 2, array $profile = []): array
    {
        $windows = $profile === [] ? self::DEFAULT_PROFILE : $profile;

        $load = 0.0;
        foreach ($bins as $bin) {
            if ($bin['occupied_qty'] <= 0) {
                continue;
            }
            $weight = self::ROTATION_WEIGHT[$bin['rotation_class']] ?? self::DEFAULT_WEIGHT;
            $load += $weight * $bin['occupied_qty'];
        }

        $doors = max(1, $dockDoors);
        $estimates = [];
        foreach ($windows as $window) {
            $estimates[] = $this->estimate('dock', $window['window'], $load, $doors, $window['multiplier']);
        }

        usort($estimates, static fn (AisleCongestionEstimate $a, AisleCongestionEstimate $b): int => $b->congestionIndex <=> $a->congestionIndex ?: strcmp($a->window, $b->window));

        return $estimates;
    }

    /**
     * Índice de un pasillo en una ventana y su banda de nivel.
     */
    private function estimate(string $aisle, string $window, float $load, int $faces, float $multiplier): AisleCongestionEstimate
    {
        $capacity = max(1, $faces);
        $index = round(($load * max(0.0, $multiplier)) / ($capacity * self::THROUGHPUT_PER_FACE), 3);

        return new AisleCongestionEstimate(
            $aisle,
            $window,
            round($load, 2),
            $faces,
            $index,
            $this->level($index),
        );
    }

    /**
     * Banda del nivel de congestión a partir del índice.
     */
    private function level(float $index): string
    {
        if ($index >= self::CRITICAL_AT) {
            return AisleCongestionEstimate::LEVEL_CRITICAL;
        }
        if ($index >= self::HIGH_AT) {
            return AisleCongestionEstimate::LEVEL_HIGH;
        }
        if ($index >= self::MODERATE_AT) {
            return AisleCongestionEstimate::LEVEL_MODERATE;
        }

        return AisleCongestionEstimate::LEVEL_LOW;
    }
}
