<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

use Logistics\Warehouse\Domain\Exception\WarehouseException;

/**
 * Envolvente espacial de un nodo (almacén) para el gemelo 3D (OLA VI, F11.1): sus dimensiones exteriores
 * (ancho, fondo, alto) en METROS y, opcional, el punto de salida/muelle (exitX, exitY) en el plano, que el
 * slotting (F11.3) usa como origen para medir la distancia de cada bin a la salida.
 *
 * PHP puro, inmutable (`final readonly`). Un layout por nodo. Dimensiones positivas; el punto de salida es
 * opcional (si falta, el slotting omite la regla de cercanía a la salida).
 */
final readonly class NodeLayout
{
    private function __construct(
        public string $nodeId,
        public float $width,
        public float $depth,
        public float $height,
        public ?float $exitX,
        public ?float $exitY,
    ) {}

    public static function of(
        string $nodeId,
        float $width,
        float $depth,
        float $height,
        ?float $exitX = null,
        ?float $exitY = null,
    ): self {
        $nodeId = trim($nodeId);
        if ($nodeId === '') {
            throw WarehouseException::because('El nodo del layout no puede estar vacío.');
        }

        // El punto de salida es todo-o-nada: no tiene sentido una sola coordenada.
        if (($exitX === null) !== ($exitY === null)) {
            throw WarehouseException::because('El punto de salida requiere ambas coordenadas (x e y) o ninguna.');
        }

        return new self(
            $nodeId,
            self::positive($width, 'ancho'),
            self::positive($depth, 'fondo'),
            self::positive($height, 'alto'),
            self::optionalNonNegative($exitX, 'salida x'),
            self::optionalNonNegative($exitY, 'salida y'),
        );
    }

    /**
     * ¿Tiene punto de salida definido? (Condición para la regla de cercanía a la salida del slotting.)
     */
    public function hasExit(): bool
    {
        return $this->exitX !== null && $this->exitY !== null;
    }

    public function equals(self $other): bool
    {
        return $this->nodeId === $other->nodeId
            && $this->width === $other->width
            && $this->depth === $other->depth
            && $this->height === $other->height
            && $this->exitX === $other->exitX
            && $this->exitY === $other->exitY;
    }

    private static function positive(float $value, string $label): float
    {
        if (!is_finite($value) || $value <= 0.0) {
            throw WarehouseException::because("El {$label} del nodo debe ser mayor a 0.");
        }

        return $value;
    }

    private static function optionalNonNegative(?float $value, string $label): ?float
    {
        if ($value === null) {
            return null;
        }
        if (!is_finite($value) || $value < 0.0) {
            throw WarehouseException::because("La coordenada de {$label} no puede ser negativa.");
        }

        return $value;
    }
}
