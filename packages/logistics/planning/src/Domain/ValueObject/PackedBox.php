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
 * Lleva además el PESO de la pieza en kilos (para el centro de gravedad y el reparto por eje), la PARADA
 * de entrega a la que pertenece (`stopSequence` 1-based, null si no está planificada; `destinationLabel`
 * legible) para colorear por destino y validar la estiba LIFO, y la bandera `fragile` para señalarla.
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
        public float $weightKg = 0.0,
        public ?int $stopSequence = null,
        public string $destinationLabel = '',
        public bool $fragile = false,
    ) {}

    /** Centro geométrico de la caja (cm) en el eje longitudinal del cajón (x = largo). */
    public function centerX(): float
    {
        return $this->x + $this->l / 2.0;
    }

    /** Centro geométrico de la caja (cm) en el eje transversal del cajón (y = ancho). */
    public function centerY(): float
    {
        return $this->y + $this->w / 2.0;
    }

    /** Centro geométrico de la caja (cm) en el eje vertical del cajón (z = alto). */
    public function centerZ(): float
    {
        return $this->z + $this->h / 2.0;
    }
}
