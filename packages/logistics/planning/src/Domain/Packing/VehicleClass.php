<?php

declare(strict_types=1);

namespace Logistics\Planning\Domain\Packing;

/**
 * Clase de vehículo del CATÁLOGO de estiba (TR-005): un tipo estándar de unidad de carga (furgón, camión,
 * tráiler, contenedor 20'/40', moto, triciclo) con las medidas INTERIORES de referencia de su cajón y su
 * carga útil nominal.
 *
 * GOTCHA de unidades: todas las medidas van en CENTÍMETROS, igual que el cajón del vehículo real
 * (`fleet_vehicles.cargo_*_cm`) y que el catálogo de productos. El visor 3D divide por 100 para pasar a
 * metros; aquí NO se convierte nada. El peso útil (`payloadKg`) va en kilos.
 *
 * Sirve para dos cosas: (a) ofrecer medidas de referencia cuando un vehículo real aún no tiene cargadas las
 * suyas, y (b) identificar a qué clase estándar se parece un vehículo dado, para mostrar su nombre legible.
 * Dato puro, inmutable; sin Laravel ni I/O.
 */
final readonly class VehicleClass
{
    public function __construct(
        /** Clave estable en inglés (p. ej. "van", "truck", "container_40"); nunca se traduce. */
        public string $key,
        /** Etiqueta legible en inglés (se traduce en Presentation con es.json). */
        public string $label,
        /** Medidas interiores del cajón, en CENTÍMETROS. */
        public float $interiorLengthCm,
        public float $interiorWidthCm,
        public float $interiorHeightCm,
        /** Carga útil nominal, en kilos. */
        public float $payloadKg,
    ) {}

    /** Volumen interior del cajón en cm³. */
    public function interiorVolumeCm3(): float
    {
        return $this->interiorLengthCm * $this->interiorWidthCm * $this->interiorHeightCm;
    }

    /** Volumen interior del cajón en m³ (cm³ ÷ 1.000.000). */
    public function interiorVolumeM3(): float
    {
        return $this->interiorVolumeCm3() / 1_000_000.0;
    }

    /**
     * Forma primitiva para el read model / la vista (medidas en cm, volumen en m³ ya calculado).
     *
     * @return array{key: string, label: string, length_cm: float, width_cm: float, height_cm: float, payload_kg: float, volume_m3: float}
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'length_cm' => $this->interiorLengthCm,
            'width_cm' => $this->interiorWidthCm,
            'height_cm' => $this->interiorHeightCm,
            'payload_kg' => $this->payloadKg,
            'volume_m3' => round($this->interiorVolumeM3(), 3),
        ];
    }
}
