<?php

declare(strict_types=1);

namespace Logistics\Planning\Infrastructure\Adapter;

/**
 * Derivación PURA (sin I/O) de la caja representativa de un envío a partir de las medidas de sus líneas.
 *
 * Un envío tiene varias líneas (SKUs). La caja representativa es el MÁXIMO por eje entre todas sus
 * líneas: el mayor largo, el mayor ancho y el mayor alto encontrados, de forma independiente por eje.
 * Es la pieza individual más difícil de encajar en cada dimensión: una señal CONSERVADORA correcta
 * para que el empaque volumétrico detecte una sobre-dimensión (una pieza que no cabe en el cajón).
 *
 * Reglas:
 *  - Una línea sin medida en un eje NO aporta ese eje (null se ignora).
 *  - Una medida no positiva (0 o negativa) se ignora: no es una dimensión válida.
 *  - Si NINGUNA línea aporta un eje, ese eje queda null (el empaque degrada a la heurística kg/m³).
 *
 * Vive en Infrastructure (no en el dominio): es cómo este adaptador traduce el catálogo a la señal del
 * contrato de dominio, sin acoplar el dominio a otros contextos.
 */
final class RepresentativeBox
{
    /**
     * @param  list<array{lengthCm: float|null, widthCm: float|null, heightCm: float|null}> $lines
     * @return array{lengthCm: float|null, widthCm: float|null, heightCm: float|null}
     */
    public static function maxPerAxis(array $lines): array
    {
        $max = ['lengthCm' => null, 'widthCm' => null, 'heightCm' => null];

        foreach ($lines as $line) {
            foreach (['lengthCm', 'widthCm', 'heightCm'] as $axis) {
                $value = $line[$axis] ?? null;
                if ($value !== null && $value > 0.0 && ($max[$axis] === null || $value > $max[$axis])) {
                    $max[$axis] = $value;
                }
            }
        }

        return $max;
    }
}
