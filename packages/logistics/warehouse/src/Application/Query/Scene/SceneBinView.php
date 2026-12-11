<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\Scene;

/**
 * Un bin de la ESCENA del gemelo 3D, reducido a lo mínimo para pintarlo (RT-002): posición y tamaño en
 * metros, color ya resuelto por el modo elegido (bucket + hex), ocupación normalizada y una etiqueta corta
 * (código del bin y, si hay, el producto principal como «Nombre (SKU)», nunca "bulto"). Su chunk espacial
 * (col, row) permite al cliente filtrar por región (DX-001).
 *
 * Claves CORTAS a propósito (presupuesto de payload, DX-003b): la escena de un almacén grande son decenas de
 * miles de bins; cada carácter de clave se multiplica. Primitivo puro: no expone dominio.
 */
final readonly class SceneBinView
{
    public function __construct(
        public string $id,
        public string $label,
        public ?string $top,
        public float $x,
        public float $y,
        public float $z,
        public float $w,
        public float $d,
        public float $h,
        public string $color,
        public int $bucket,
        public ?float $occupancy,
        public int $chunkCol,
        public int $chunkRow,
    ) {}

    /**
     * @return array{i: string, lbl: string, top: ?string, x: float, y: float, z: float, w: float, d: float, h: float, c: string, b: int, o: ?float, cx: int, cy: int}
     */
    public function toArray(): array
    {
        return [
            'i' => $this->id,
            'lbl' => $this->label,
            'top' => $this->top,
            'x' => $this->x,
            'y' => $this->y,
            'z' => $this->z,
            'w' => $this->w,
            'd' => $this->d,
            'h' => $this->h,
            'c' => $this->color,
            'b' => $this->bucket,
            'o' => $this->occupancy,
            'cx' => $this->chunkCol,
            'cy' => $this->chunkRow,
        ];
    }
}
