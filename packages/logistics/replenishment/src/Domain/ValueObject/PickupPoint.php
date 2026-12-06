<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Domain\ValueObject;

use Logistics\Replenishment\Domain\Exception\ReplenishmentException;

/**
 * Punto de recojo de una orden de recojo multi-origen: el nodo de origen y, opcionalmente, sus
 * coordenadas y dirección legible (para armar la ruta cuando el nodo no tiene geo propia). Value object
 * inmutable que vive DENTRO del agregado CollectionOrder (se persiste como JSONB, no en tabla aparte).
 *
 * El nodo de origen es obligatorio; lat/lng/address son opcionales (null si no se conocen). Nunca se
 * guardan 0,0 como coordenadas válidas.
 */
final readonly class PickupPoint
{
    private function __construct(
        public string $nodeId,
        public ?float $lat,
        public ?float $lng,
        public ?string $address,
    ) {}

    public static function of(
        string $nodeId,
        ?float $lat = null,
        ?float $lng = null,
        ?string $address = null,
    ): self {
        $nodeId = trim($nodeId);
        if ($nodeId === '') {
            throw ReplenishmentException::because('El nodo de origen del punto de recojo es obligatorio.');
        }
        $address = $address !== null && trim($address) !== '' ? trim($address) : null;

        // Coordenadas válidas solo si vienen ambas y no son el (0,0) espurio.
        if ($lat === null || $lng === null || ($lat === 0.0 && $lng === 0.0)) {
            $lat = null;
            $lng = null;
        }

        return new self($nodeId, $lat, $lng, $address);
    }

    /**
     * Reconstituye un punto desde su forma primitiva (columna JSONB).
     *
     * @param array{node_id: string, lat?: float|int|string|null, lng?: float|int|string|null, address?: ?string} $data
     */
    public static function fromArray(array $data): self
    {
        $lat = $data['lat'] ?? null;
        $lng = $data['lng'] ?? null;
        $address = $data['address'] ?? null;

        return self::of(
            (string) $data['node_id'],
            is_numeric($lat) ? (float) $lat : null,
            is_numeric($lng) ? (float) $lng : null,
            is_string($address) ? $address : null,
        );
    }

    /**
     * @return array{node_id: string, lat: ?float, lng: ?float, address: ?string}
     */
    public function toArray(): array
    {
        return [
            'node_id' => $this->nodeId,
            'lat' => $this->lat,
            'lng' => $this->lng,
            'address' => $this->address,
        ];
    }
}
