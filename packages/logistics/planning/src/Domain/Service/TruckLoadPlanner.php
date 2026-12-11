<?php

declare(strict_types=1);

namespace Logistics\Planning\Domain\Service;

use Logistics\Planning\Domain\Packing\ExtremePoint;
use Logistics\Planning\Domain\ValueObject\LoadItem;
use Logistics\Planning\Domain\ValueObject\PackedBox;
use Logistics\Planning\Domain\ValueObject\TruckLoadPlan;
use Logistics\Planning\Domain\ValueObject\UnfitBox;

/**
 * Planificador de carga 3D (página "Truck 3D load"): dadas las medidas interiores del cajón de carga
 * (L×A×H) y los bultos a cargar, DECIDE DÓNDE va cada caja y devuelve sus COORDENADAS reales dentro del
 * cajón, además de las que no entran y los totales.
 *
 * Empaque Extreme-Point 3D (TR-001) — reemplaza a la vieja heurística de estantería por capas. Mantiene un
 * conjunto de PUNTOS EXTREMOS (esquinas candidatas): parte del origen (0,0,0) y, al colocar una caja,
 * agrega tres puntos nuevos en sus caras lejanas (x+l, y+w, z+h). Para cada pieza evalúa todos los puntos
 * en sus orientaciones válidas y elige la colocación FACTIBLE que deja la carga más baja y al fondo
 * (menor z, luego y, luego x), prefiriendo la orientación sin rotar. Determinista: misma entrada → mismo
 * acomodo. PHP puro, sin I/O. Todas las medidas en CENTÍMETROS (igual que el cajón y el catálogo).
 *
 * Restricciones físicas (TR-002) que verifica cada colocación:
 *  - ALTURA LIBRE: una caja más alta que el cajón es infactible.
 *  - LÍMITES: la caja entera queda dentro del cajón en los tres ejes.
 *  - SIN SOLAPE: no se interpenetra con ninguna caja ya colocada.
 *  - APOYO: una caja sobre el piso (z≈0) se apoya entero; en alto, su base debe quedar soportada en
 *    ≥ 70% de su área por las caras superiores de las cajas de abajo (nada "flota").
 *  - APILABILIDAD: no se apoya sobre una caja FRÁGIL ni sobre una marcada NO apilable; y si la caja de
 *    abajo declara carga máxima encima, el peso de la pieza no la puede superar (aprox. directa).
 *  - ORIENTACIÓN: se permite girar 90° en el plano horizontal (nunca de costado: el alto es fijo) salvo
 *    que la pieza esté marcada como NO rotable.
 *
 * Orden de carga y LIFO por ruta (TR-003): las piezas se cargan primero las de la ÚLTIMA parada en
 * entregarse (mayor `stopSequence`) y después las de las primeras; como el empaque llena desde el fondo
 * (x = 0, cabina) hacia la puerta (x = largo), lo que se entrega primero queda cerca de la puerta y
 * accesible. Dentro de una misma parada, primero lo más pesado y voluminoso (abajo y primero).
 */
final readonly class TruckLoadPlanner
{
    /** Tolerancia para comparar medidas en coma flotante (cm). */
    private const float EPSILON = 0.01;

    /** Fracción mínima de la base de una caja que debe quedar soportada al apilarla en alto. */
    private const float SUPPORT_RATIO = 0.70;

    /** Tope de puntos extremos vivos, para acotar el costo con cargas muy grandes. */
    private const int MAX_POINTS = 6000;

    /**
     * Arma el plan de carga. Si el cajón no tiene las tres medidas, no hay geometría posible: todo queda
     * sin colocar (sin dimensiones del cajón) y la ocupación geométrica es null.
     *
     * @param list<LoadItem> $items bultos a cargar (con su cantidad)
     */
    public function plan(
        ?float $cargoLengthCm,
        ?float $cargoWidthCm,
        ?float $cargoHeightCm,
        array $items,
    ): TruckLoadPlan {
        $usedKg = 0.0;
        $usedM3 = 0.0;
        foreach ($items as $item) {
            $weight = $item->weightKg ?? 0.0;
            $usedKg += $weight * $item->quantity;
            $usedM3 += ($item->unitVolumeCm3() * $item->quantity) / 1_000_000.0; // cm³ → m³
        }

        // Sin cajón dibujable (falta alguna medida o es <= 0): no se puede ubicar nada; todo cae a "sin
        // dimensiones del cajón". El chequeo explícito por variable permite a PHPStan afinar los null.
        if ($cargoLengthCm === null || $cargoWidthCm === null || $cargoHeightCm === null
            || $cargoLengthCm <= 0.0 || $cargoWidthCm <= 0.0 || $cargoHeightCm <= 0.0) {
            return new TruckLoadPlan([], $this->groupUnfit($items, UnfitBox::REASON_NO_DIMENSIONS), $usedKg, $usedM3, null);
        }

        $pieces = $this->explode($items);

        /** @var list<PackedBox> $placements */
        $placements = [];
        /** @var list<array{x: float, y: float, z: float, l: float, w: float, h: float, weight: float, fragile: bool, stackable: bool, maxStack: float|null}> $placed */
        $placed = [];
        /** @var array<string, array{sku: string, label: string, quantity: int, reason: string}> $unfit */
        $unfit = [];
        $placedVolumeCm3 = 0.0;

        /** @var list<ExtremePoint> $points */
        $points = [new ExtremePoint(0.0, 0.0, 0.0)];
        /** @var array<string, true> $pointKeys */
        $pointKeys = [$points[0]->key() => true];
        $order = 0;

        foreach ($pieces as $piece) {
            // El bulto no tiene medidas: no se ubica (ya se contó su peso/volumen arriba).
            if (!$piece['placeable']) {
                $this->addUnfit($unfit, $piece['sku'], $piece['label'], UnfitBox::REASON_NO_DIMENSIONS);

                continue;
            }

            // El alto es fijo (no se tumba la caja): si no entra en el alto del cajón, es imposible.
            if ($piece['h'] > $cargoHeightCm + self::EPSILON) {
                $this->addUnfit($unfit, $piece['sku'], $piece['label'], UnfitBox::REASON_OVERFLOW);

                continue;
            }

            $placement = $this->bestPlacement($piece, $points, $placed, $cargoLengthCm, $cargoWidthCm, $cargoHeightCm);
            if ($placement === null) {
                $this->addUnfit($unfit, $piece['sku'], $piece['label'], UnfitBox::REASON_OVERFLOW);

                continue;
            }

            $order++;
            $placements[] = new PackedBox(
                x: $placement['x'],
                y: $placement['y'],
                z: $placement['z'],
                l: $placement['fx'],
                w: $placement['fy'],
                h: $piece['h'],
                sku: $piece['sku'],
                label: $piece['label'],
                rotated: $placement['rotated'],
                loadOrder: $order,
                weightKg: $piece['weight'],
                stopSequence: $piece['stopSequence'],
                destinationLabel: $piece['destination'],
                fragile: $piece['fragile'],
            );
            $placedVolumeCm3 += $placement['fx'] * $placement['fy'] * $piece['h'];

            $placed[] = [
                'x' => $placement['x'],
                'y' => $placement['y'],
                'z' => $placement['z'],
                'l' => $placement['fx'],
                'w' => $placement['fy'],
                'h' => $piece['h'],
                'weight' => $piece['weight'],
                'fragile' => $piece['fragile'],
                'stackable' => $piece['stackable'],
                'maxStack' => $piece['maxStack'],
            ];

            $this->spawnPoints(
                $points,
                $pointKeys,
                $placement['x'],
                $placement['y'],
                $placement['z'],
                $placement['fx'],
                $placement['fy'],
                $piece['h'],
            );
        }

        $cargoVolumeCm3 = $cargoLengthCm * $cargoWidthCm * $cargoHeightCm;
        $utilization = $cargoVolumeCm3 > 0.0 ? max(0.0, min(1.0, $placedVolumeCm3 / $cargoVolumeCm3)) : 0.0;

        return new TruckLoadPlan($placements, array_values(array_map(
            static fn (array $g): UnfitBox => new UnfitBox($g['sku'], $g['label'], $g['quantity'], $g['reason']),
            $unfit,
        )), $usedKg, $usedM3, $utilization);
    }

    /**
     * Elige la mejor colocación factible de una pieza: evalúa cada punto extremo en cada orientación válida
     * y devuelve la que deja la carga más baja y al fondo (menor z, luego y, luego x), prefiriendo sin
     * rotar. Devuelve null si ninguna colocación es factible (overflow).
     *
     * @param  array{sku: string, label: string, placeable: bool, l: float, w: float, h: float, weight: float, vol: float, stopSequence: int|null, destination: string, fragile: bool, stackable: bool, rotatable: bool, maxStack: float|null} $piece
     * @param  list<ExtremePoint>                                                                                                                                                                                                              $points
     * @param  list<array{x: float, y: float, z: float, l: float, w: float, h: float, weight: float, fragile: bool, stackable: bool, maxStack: float|null}>                                                                                    $placed
     * @return array{x: float, y: float, z: float, fx: float, fy: float, rotated: bool}|null
     */
    private function bestPlacement(
        array $piece,
        array $points,
        array $placed,
        float $cargoLengthCm,
        float $cargoWidthCm,
        float $cargoHeightCm,
    ): ?array {
        /** @var list<array{0: float, 1: float, 2: bool}> $footprints */
        $footprints = [[$piece['l'], $piece['w'], false]];
        if ($piece['rotatable']) {
            $footprints[] = [$piece['w'], $piece['l'], true];
        }

        /** @var array{x: float, y: float, z: float, fx: float, fy: float, rotated: bool}|null $best */
        $best = null;
        foreach ($points as $point) {
            foreach ($footprints as [$fx, $fy, $rotated]) {
                // La huella debe caber en el cajón desde este punto, en los tres ejes.
                if ($point->x + $fx > $cargoLengthCm + self::EPSILON
                    || $point->y + $fy > $cargoWidthCm + self::EPSILON
                    || $point->z + $piece['h'] > $cargoHeightCm + self::EPSILON) {
                    continue;
                }
                if ($this->overlapsAny($point->x, $point->y, $point->z, $fx, $fy, $piece['h'], $placed)) {
                    continue;
                }
                if (!$this->isSupported($point->x, $point->y, $point->z, $fx, $fy, $piece['weight'], $placed)) {
                    continue;
                }

                if ($best === null
                    || $point->z < $best['z'] - self::EPSILON
                    || (abs($point->z - $best['z']) <= self::EPSILON && $point->y < $best['y'] - self::EPSILON)
                    || (abs($point->z - $best['z']) <= self::EPSILON && abs($point->y - $best['y']) <= self::EPSILON && $point->x < $best['x'] - self::EPSILON)
                    || (abs($point->z - $best['z']) <= self::EPSILON && abs($point->y - $best['y']) <= self::EPSILON && abs($point->x - $best['x']) <= self::EPSILON && !$rotated && $best['rotated'])) {
                    $best = ['x' => $point->x, 'y' => $point->y, 'z' => $point->z, 'fx' => $fx, 'fy' => $fy, 'rotated' => $rotated];
                }
            }
        }

        return $best;
    }

    /**
     * ¿La caja candidata se interpenetra con alguna ya colocada? (solape > epsilon en los tres ejes).
     *
     * @param list<array{x: float, y: float, z: float, l: float, w: float, h: float, weight: float, fragile: bool, stackable: bool, maxStack: float|null}> $placed
     */
    private function overlapsAny(float $x, float $y, float $z, float $fx, float $fy, float $h, array $placed): bool
    {
        foreach ($placed as $b) {
            $ox = min($x + $fx, $b['x'] + $b['l']) - max($x, $b['x']);
            $oy = min($y + $fy, $b['y'] + $b['w']) - max($y, $b['y']);
            $oz = min($z + $h, $b['z'] + $b['h']) - max($z, $b['z']);
            if ($ox > self::EPSILON && $oy > self::EPSILON && $oz > self::EPSILON) {
                return true;
            }
        }

        return false;
    }

    /**
     * ¿La base de la caja candidata queda soportada? En el piso (z≈0) siempre; en alto, su base debe estar
     * cubierta en ≥ SUPPORT_RATIO por las caras superiores de las cajas de abajo, y esas cajas no pueden ser
     * frágiles ni no-apilables, ni admitir menos peso que el de la pieza.
     *
     * @param list<array{x: float, y: float, z: float, l: float, w: float, h: float, weight: float, fragile: bool, stackable: bool, maxStack: float|null}> $placed
     */
    private function isSupported(float $x, float $y, float $z, float $fx, float $fy, float $weight, array $placed): bool
    {
        if ($z <= self::EPSILON) {
            return true; // apoyada en el piso del cajón.
        }

        $baseArea = $fx * $fy;
        if ($baseArea <= 0.0) {
            return false;
        }

        $covered = 0.0;
        foreach ($placed as $b) {
            if (abs(($b['z'] + $b['h']) - $z) > self::EPSILON) {
                continue; // su cara superior no está a la altura de la base de la pieza.
            }
            $ox = min($x + $fx, $b['x'] + $b['l']) - max($x, $b['x']);
            $oy = min($y + $fy, $b['y'] + $b['w']) - max($y, $b['y']);
            if ($ox <= self::EPSILON || $oy <= self::EPSILON) {
                continue; // no hay solape de planta con esta caja de abajo.
            }
            // Restricción de apilado: no apoyar sobre caja frágil o no apilable, ni superar su carga máxima.
            if ($b['fragile'] || !$b['stackable']) {
                return false;
            }
            if ($b['maxStack'] !== null && $weight > $b['maxStack'] + self::EPSILON) {
                return false;
            }
            $covered += $ox * $oy;
        }

        return $covered >= $baseArea * self::SUPPORT_RATIO - self::EPSILON;
    }

    /**
     * Genera los tres puntos extremos nuevos tras colocar una caja (caras lejanas en x, y, z) y los agrega
     * deduplicados al conjunto vivo, respetando el tope MAX_POINTS.
     *
     * @param list<ExtremePoint>  $points
     * @param array<string, true> $pointKeys
     */
    private function spawnPoints(array &$points, array &$pointKeys, float $x, float $y, float $z, float $fx, float $fy, float $h): void
    {
        $candidates = [
            new ExtremePoint($x + $fx, $y, $z),
            new ExtremePoint($x, $y + $fy, $z),
            new ExtremePoint($x, $y, $z + $h),
        ];
        foreach ($candidates as $candidate) {
            if (count($points) >= self::MAX_POINTS) {
                return;
            }
            $key = $candidate->key();
            if (isset($pointKeys[$key])) {
                continue;
            }
            $pointKeys[$key] = true;
            $points[] = $candidate;
        }
    }

    /**
     * Expande cada ítem en una pieza por unidad y las ordena para una carga LIFO por ruta y, dentro de cada
     * parada, lo más pesado/voluminoso primero (abajo y primero). Las piezas sin medidas (no ubicables) van
     * al final para no entorpecer el acomodo de las que sí entran.
     *
     * Clave de orden (todas descendentes salvo el desempate por SKU): parada de entrega (mayor secuencia
     * primero → LIFO), peso, volumen, alto, largo, ancho y SKU. Las piezas sin parada (secuencia null) se
     * tratan como secuencia 0, de modo que una carga sin rutear conserva el comportamiento histórico
     * (primero lo más pesado).
     *
     * @param  list<LoadItem>                                                                                                                                                                                                                        $items
     * @return list<array{sku: string, label: string, placeable: bool, l: float, w: float, h: float, weight: float, vol: float, stopSequence: int|null, destination: string, fragile: bool, stackable: bool, rotatable: bool, maxStack: float|null}>
     */
    private function explode(array $items): array
    {
        /** @var list<array{sku: string, label: string, placeable: bool, l: float, w: float, h: float, weight: float, vol: float, stopSequence: int|null, destination: string, fragile: bool, stackable: bool, rotatable: bool, maxStack: float|null}> $pieces */
        $pieces = [];
        foreach ($items as $item) {
            $placeable = $item->hasDimensions();
            $unitWeight = ($item->weightKg ?? 0.0);
            // Peso POR UNIDAD para ordenar (weightKg del ítem es por unidad).
            for ($i = 0; $i < $item->quantity; $i++) {
                $pieces[] = [
                    'sku' => $item->sku,
                    'label' => $item->label,
                    'placeable' => $placeable,
                    'l' => (float) ($item->lengthCm ?? 0.0),
                    'w' => (float) ($item->widthCm ?? 0.0),
                    'h' => (float) ($item->heightCm ?? 0.0),
                    'weight' => $unitWeight,
                    'vol' => $item->unitVolumeCm3(),
                    'stopSequence' => $item->stopSequence,
                    'destination' => $item->destinationLabel,
                    'fragile' => $item->fragile,
                    'stackable' => $item->stackable,
                    'rotatable' => $item->rotatable,
                    'maxStack' => $item->maxStackWeightKg,
                ];
            }
        }

        usort($pieces, static function (array $a, array $b): int {
            // Las ubicables primero; luego parada desc (LIFO), peso desc, volumen desc, alto desc y medidas.
            return [$b['placeable'] ? 1 : 0, $b['stopSequence'] ?? 0, $b['weight'], $b['vol'], $b['h'], $b['l'], $b['w'], $a['sku']]
                <=> [$a['placeable'] ? 1 : 0, $a['stopSequence'] ?? 0, $a['weight'], $a['vol'], $a['h'], $a['l'], $a['w'], $b['sku']];
        });

        return $pieces;
    }

    /**
     * Agrupa TODOS los ítems como no colocados por un motivo (para el caso sin medidas del cajón).
     *
     * @param  list<LoadItem> $items
     * @return list<UnfitBox>
     */
    private function groupUnfit(array $items, string $reason): array
    {
        /** @var array<string, array{sku: string, label: string, quantity: int, reason: string}> $unfit */
        $unfit = [];
        foreach ($items as $item) {
            for ($i = 0; $i < $item->quantity; $i++) {
                $this->addUnfit($unfit, $item->sku, $item->label, $reason);
            }
        }

        return array_values(array_map(
            static fn (array $g): UnfitBox => new UnfitBox($g['sku'], $g['label'], $g['quantity'], $g['reason']),
            $unfit,
        ));
    }

    /**
     * Suma una unidad no colocada al grupo (sku + etiqueta + motivo), creándolo si hace falta.
     *
     * @param array<string, array{sku: string, label: string, quantity: int, reason: string}> $unfit
     */
    private function addUnfit(array &$unfit, string $sku, string $label, string $reason): void
    {
        $key = $reason.'|'.$sku.'|'.$label;
        if (!isset($unfit[$key])) {
            $unfit[$key] = ['sku' => $sku, 'label' => $label, 'quantity' => 0, 'reason' => $reason];
        }
        $unfit[$key]['quantity']++;
    }
}
