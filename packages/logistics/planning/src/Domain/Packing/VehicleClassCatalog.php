<?php

declare(strict_types=1);

namespace Logistics\Planning\Domain\Packing;

/**
 * Catálogo de clases de vehículo para la estiba 3D (TR-005): las medidas interiores de referencia de los
 * tipos estándar de unidad de carga que opera la plataforma. Es la fuente de verdad del dominio; la copia
 * en `public/js/truck3d/vehicle-catalog.js` debe mantenerse idéntica (mismas claves y medidas).
 *
 * Todas las medidas en CENTÍMETROS (GOTCHA cm↔m: el visor divide por 100). Los valores son NOMINALES de
 * referencia (interior útil típico del cajón), no la ficha legal de cada unidad concreta: sirven para
 * prellenar y para reconocer la clase de un vehículo por sus medidas, no para un cálculo de pesos por eje.
 *
 * Dato puro, inmutable; sin Laravel ni I/O.
 */
final readonly class VehicleClassCatalog
{
    /**
     * Todas las clases estándar, en orden de menor a mayor capacidad.
     *
     * @return list<VehicleClass>
     */
    public static function all(): array
    {
        return [
            // Moto con baúl: medidas del baúl de reparto; carga útil pequeña.
            new VehicleClass('motorcycle', 'Motorcycle', 45.0, 40.0, 40.0, 30.0),
            // Triciclo de carga: cajón abierto chico.
            new VehicleClass('tricycle', 'Cargo tricycle', 120.0, 90.0, 90.0, 300.0),
            // Furgón (p. ej. utilitario cerrado).
            new VehicleClass('van', 'Van', 300.0, 160.0, 170.0, 1200.0),
            // Camión rígido mediano.
            new VehicleClass('truck', 'Truck', 600.0, 240.0, 240.0, 8000.0),
            // Contenedor marítimo de 20 pies (interior estándar).
            new VehicleClass('container_20', "20' container", 590.0, 235.0, 239.0, 28000.0),
            // Contenedor marítimo de 40 pies (interior estándar).
            new VehicleClass('container_40', "40' container", 1203.0, 235.0, 239.0, 26000.0),
            // Semirremolque / tráiler de caja seca.
            new VehicleClass('trailer', 'Trailer', 1360.0, 248.0, 270.0, 28000.0),
        ];
    }

    /**
     * Clase por su clave estable; null si no existe.
     */
    public static function byKey(string $key): ?VehicleClass
    {
        foreach (self::all() as $class) {
            if ($class->key === $key) {
                return $class;
            }
        }

        return null;
    }

    /**
     * Clase estándar cuyo volumen interior más se parece a las medidas dadas (en cm): para mostrar el nombre
     * de la clase a la que se asemeja un vehículo real. Devuelve null si falta alguna medida o es <= 0.
     */
    public static function nearest(?float $lengthCm, ?float $widthCm, ?float $heightCm): ?VehicleClass
    {
        if ($lengthCm === null || $widthCm === null || $heightCm === null
            || $lengthCm <= 0.0 || $widthCm <= 0.0 || $heightCm <= 0.0) {
            return null;
        }

        $target = $lengthCm * $widthCm * $heightCm;
        $best = null;
        $bestDelta = null;
        foreach (self::all() as $class) {
            $delta = abs($class->interiorVolumeCm3() - $target);
            if ($bestDelta === null || $delta < $bestDelta) {
                $bestDelta = $delta;
                $best = $class;
            }
        }

        return $best;
    }

    /**
     * Forma primitiva del catálogo completo (para el read model / la vista).
     *
     * @return list<array{key: string, label: string, length_cm: float, width_cm: float, height_cm: float, payload_kg: float, volume_m3: float}>
     */
    public static function toArray(): array
    {
        return array_map(static fn (VehicleClass $class): array => $class->toArray(), self::all());
    }
}
