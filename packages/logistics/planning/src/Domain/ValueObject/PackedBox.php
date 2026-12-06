<?php

declare(strict_types=1);

namespace Logistics\Planning\Domain\ValueObject;

/**
 * Una caja YA UBICADA dentro del cajón de carga por el TruckLoadPlanner: su esquina mínima (x, y, z) y sus
 * medidas de colocación (l a lo largo del cajón, w a lo ancho, h en alto), en CENTÍMETROS, más su SKU, su
 * etiqueta legible, su orientación (original o rotada 90° en el plano) y su ORDEN de carga (1 = se carga
 * primero).
 *
 * Ejes del cajón: x avanza a lo largo (largo del cajón), y a lo ancho (ancho del cajón), z en alto (alto
 * del cajón). La Presentation convierte a metros (÷100) y mapea a los ejes de Three.js para el render.
 *
 * Dato puro, inmutable, de salida del planificador de carga.
 */
final readonly class PackedBox
{
    public function __construct(
        public float $x,
        public float $y,
        public float $z,
        public float $l,
        public float $w,
        public float $h,
        public string $sku,
        public string $label,
        public bool $rotated,
        public int $loadOrder,
    ) {}
}
