<?php

declare(strict_types=1);

namespace Logistics\Planning\Domain\Packing;

/**
 * Un "punto extremo" candidato donde apoyar la esquina mínima de una caja dentro del cajón, en el algoritmo
 * de empaque Extreme-Point 3D (TR-001). Coordenadas en CENTÍMETROS en los ejes del cajón: x = largo,
 * y = ancho, z = alto. La esquina inferior-trasera-izquierda del cajón es el origen (0,0,0).
 *
 * Cada vez que se coloca una caja se generan tres puntos extremos nuevos a partir de sus caras lejanas
 * (al frente en x, al costado en y y encima en z); el empacador elige, de entre los puntos válidos, el que
 * deja la carga más baja y pegada al fondo. Dato puro, inmutable.
 */
final readonly class ExtremePoint
{
    public function __construct(
        public float $x,
        public float $y,
        public float $z,
    ) {}

    /** Clave estable para deduplicar puntos coincidentes (redondea a 0,1 mm). */
    public function key(): string
    {
        return round($this->x, 2).'|'.round($this->y, 2).'|'.round($this->z, 2);
    }
}
