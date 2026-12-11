<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Service;

use Logistics\Warehouse\Domain\ValueObject\SlottingMove;

/**
 * Asesor de auto-slotting visualizado (AI-001): sugiere mover mercadería de ALTA rotación (clase A/B) que
 * hoy está LEJOS del muelle hacia bins más CERCA de la salida que están libres o guardan rotación baja. Es
 * el "antes/después" que el gemelo 3D pinta. Heurística determinista por regla (sin ML):
 *
 *   1. se calcula la distancia de cada bin colocado a la salida (√((x-ex)²+(y-ey)²));
 *   2. los bins "calientes" con producto (rotación A, y B si se incluye) son los CANDIDATOS a adelantar;
 *   3. los bins "destino" son los que están MÁS CERCA de la salida y están vacíos o guardan rotación baja
 *      (clase C o sin clase);
 *   4. por cercanía, a cada caliente se le asigna el destino libre más cercano que lo mejore (greedy); cada
 *      destino se usa UNA sola vez; solo se sugiere si de verdad acerca (ganancia > 0).
 *
 * PHP puro y DETERMINISTA: no consulta nada; necesita las coordenadas de la salida (si no hay, no puede
 * rankear por cercanía y devuelve vacío). Nunca muestra UUIDs ni "bulto": usa code y «Nombre (SKU)».
 */
final class SlottingAdvisor
{
    /** Clases de rotación que se consideran "calientes" (vale la pena adelantarlas al frente de picking). */
    private const array HOT_CLASSES = ['A', 'B'];

    /** Clases de rotación aceptables como DESTINO (bin que se puede "ceder" porque rota poco). */
    private const array COLD_CLASSES = ['C'];

    /**
     * @param  list<array{location_id: string, code: string, path_label: string, zone: string, aisle: ?string, pos_x: ?float, pos_y: ?float, occupied_qty: int, rotation_class: ?string, contents: list<array{sku: string, name: string, qty: int}>}> $bins
     * @param  int                                                                                                                                                                                                                                    $limit tope de sugerencias devueltas (las de mayor ganancia primero)
     * @return list<SlottingMove>
     */
    public function suggest(array $bins, ?float $exitX, ?float $exitY, int $limit = 10): array
    {
        if ($exitX === null || $exitY === null || $limit <= 0) {
            return [];
        }

        $hot = [];
        $targets = [];
        foreach ($bins as $bin) {
            if ($bin['pos_x'] === null || $bin['pos_y'] === null) {
                continue;
            }
            $distance = $this->distance($bin['pos_x'], $bin['pos_y'], $exitX, $exitY);
            $rotation = $bin['rotation_class'];

            if (in_array($rotation, self::HOT_CLASSES, true) && $bin['contents'] !== []) {
                // El `!== []` narrowea a non-empty-list: el [0] es seguro y se extrae ya el producto principal.
                $top = $bin['contents'][0];
                $hot[] = ['bin' => $bin, 'distance' => $distance, 'rotation' => (string) $rotation, 'top' => $top];
            } elseif ($bin['occupied_qty'] === 0 || in_array($rotation, self::COLD_CLASSES, true)) {
                $targets[] = ['bin' => $bin, 'distance' => $distance];
            }
        }

        // Candidatos calientes: el MÁS LEJOS primero (el que más gana al adelantarse); empate por código.
        usort($hot, $this->fartherFirst(...));
        // Destinos: el MÁS CERCA primero; empate por código.
        usort($targets, $this->closerFirst(...));

        return $this->match($hot, $targets, $limit);
    }

    /**
     * Comparador: mayor distancia a la salida primero; empate por código del bin (asc, determinista).
     *
     * @param array{bin: array{code: string}, distance: float} $a
     * @param array{bin: array{code: string}, distance: float} $b
     */
    private function fartherFirst(array $a, array $b): int
    {
        return $b['distance'] <=> $a['distance'] ?: strcmp($a['bin']['code'], $b['bin']['code']);
    }

    /**
     * Comparador: menor distancia a la salida primero; empate por código del bin (asc, determinista).
     *
     * @param array{bin: array{code: string}, distance: float} $a
     * @param array{bin: array{code: string}, distance: float} $b
     */
    private function closerFirst(array $a, array $b): int
    {
        return $a['distance'] <=> $b['distance'] ?: strcmp($a['bin']['code'], $b['bin']['code']);
    }

    /**
     * Empareja cada caliente con el destino libre más cercano que lo mejore (greedy, determinista).
     *
     * @param  list<array{bin: array{location_id: string, code: string, path_label: string}, distance: float, rotation: string, top: array{sku: string, name: string, qty: int}}> $hot
     * @param  list<array{bin: array{location_id: string, code: string, path_label: string}, distance: float}>                                                                    $targets
     * @return list<SlottingMove>
     */
    private function match(array $hot, array $targets, int $limit): array
    {
        /** @var array<int, true> $used índices de destino ya asignados */
        $used = [];
        $moves = [];

        foreach ($hot as $candidate) {
            foreach ($targets as $index => $target) {
                if (isset($used[$index]) || $target['distance'] >= $candidate['distance']) {
                    continue;
                }
                // El destino más cercano disponible que mejora: tómalo (los targets ya van por cercanía asc).
                $used[$index] = true;
                $moves[] = $this->move($candidate, $target);

                break;
            }
        }

        // Mayor ganancia primero; empate por código de origen (determinista). Luego se acota al tope.
        usort($moves, static fn (SlottingMove $a, SlottingMove $b): int => $b->gainScore <=> $a->gainScore ?: strcmp($a->fromCode, $b->fromCode));

        return array_slice($moves, 0, $limit);
    }

    /**
     * Arma la sugerencia de movimiento con su "antes/después" y la razón legible (en inglés).
     *
     * @param array{bin: array{location_id: string, code: string, path_label: string}, distance: float, rotation: string, top: array{sku: string, name: string, qty: int}} $candidate
     * @param array{bin: array{location_id: string, code: string, path_label: string}, distance: float}                                                                    $target
     */
    private function move(array $candidate, array $target): SlottingMove
    {
        $top = $candidate['top'];
        $label = $this->productLabel($top['name'], $top['sku']);
        $gain = round($candidate['distance'] - $target['distance'], 2);
        $beforeM = round($candidate['distance'], 1);
        $afterM = round($target['distance'], 1);

        return new SlottingMove(
            $top['sku'],
            $label,
            $candidate['rotation'],
            $candidate['bin']['location_id'],
            $candidate['bin']['code'],
            $candidate['bin']['path_label'],
            $candidate['distance'],
            $target['bin']['location_id'],
            $target['bin']['code'],
            $target['bin']['path_label'],
            $target['distance'],
            $gain,
            "Class {$candidate['rotation']} SKU sits {$beforeM}m from dispatch; closer bin {$target['bin']['code']} is {$afterM}m away.",
        );
    }

    /**
     * Distancia euclídea en planta (metros) del bin a la salida.
     */
    private function distance(float $x, float $y, float $exitX, float $exitY): float
    {
        return sqrt(($x - $exitX) ** 2 + ($y - $exitY) ** 2);
    }

    /**
     * Etiqueta «Nombre (SKU)» del producto a mover; nunca "bulto" ni vacío (regla de etiquetado).
     */
    private function productLabel(string $name, string $sku): string
    {
        $name = trim($name);
        $sku = trim($sku);
        if ($name === '') {
            return $sku === '' ? 'Unknown product' : $sku;
        }

        return $sku === '' ? $name : $name.' ('.$sku.')';
    }
}
