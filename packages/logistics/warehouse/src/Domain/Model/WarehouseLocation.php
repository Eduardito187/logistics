<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Model;

use Logistics\Shared\Domain\Aggregate\AggregateRoot;
use Logistics\Warehouse\Domain\Event\LocationActivated;
use Logistics\Warehouse\Domain\Event\LocationCreated;
use Logistics\Warehouse\Domain\Event\LocationDeactivated;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\ValueObject\LocationPath;
use Logistics\Warehouse\Domain\ValueObject\LocationStatus;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

/**
 * Ubicación física de almacén: la unidad del maestro del WMS propio (OLA 3.1).
 *
 * Pertenece a un nodo (CD/tienda de network), lleva una ruta `zona/pasillo/estante/bin` y un `code`
 * legible ÚNICO por nodo (la unicidad la garantiza el repositorio/índice: el agregado solo conserva el
 * código ya normalizado). Puede activarse y desactivarse; una ubicación inactiva no opera.
 */
final class WarehouseLocation extends AggregateRoot
{
    private function __construct(
        private readonly WarehouseLocationId $id,
        private readonly string $nodeId,
        private readonly string $code,
        private readonly LocationPath $path,
        private LocationStatus $status,
    ) {}

    /**
     * Da de alta una ubicación nueva, activa, y graba el hecho para el outbox.
     */
    public static function create(
        WarehouseLocationId $id,
        string $nodeId,
        string $code,
        LocationPath $path,
    ): self {
        $nodeId = trim($nodeId);
        if ($nodeId === '') {
            throw WarehouseException::because('El nodo de la ubicación no puede estar vacío.');
        }
        $code = self::normalizeCode($code);

        $location = new self($id, $nodeId, $code, $path, LocationStatus::Active);
        $location->recordEvent(new LocationCreated(
            $id->toString(),
            $nodeId,
            $code,
            $path->zone,
            $path->aisle,
            $path->rack,
            $path->bin,
        ));

        return $location;
    }

    /**
     * Reconstituye la ubicación desde persistencia, sin grabar eventos (ya ocurrieron).
     */
    public static function reconstitute(
        WarehouseLocationId $id,
        string $nodeId,
        string $code,
        LocationPath $path,
        LocationStatus $status,
    ): self {
        return new self($id, $nodeId, $code, $path, $status);
    }

    /**
     * Reactiva una ubicación fuera de uso. Rechaza reactivar una que ya está activa (operación sin efecto).
     */
    public function activate(): void
    {
        if ($this->status->isActive()) {
            throw WarehouseException::because("La ubicación {$this->code} ya está activa.");
        }

        $this->status = LocationStatus::Active;
        $this->recordEvent(new LocationActivated($this->id->toString(), $this->nodeId, $this->code));
    }

    /**
     * Pone la ubicación fuera de uso. Rechaza desactivar una que ya está inactiva.
     */
    public function deactivate(): void
    {
        if (!$this->status->isActive()) {
            throw WarehouseException::because("La ubicación {$this->code} ya está inactiva.");
        }

        $this->status = LocationStatus::Inactive;
        $this->recordEvent(new LocationDeactivated($this->id->toString(), $this->nodeId, $this->code));
    }

    public function id(): WarehouseLocationId
    {
        return $this->id;
    }

    public function nodeId(): string
    {
        return $this->nodeId;
    }

    public function code(): string
    {
        return $this->code;
    }

    public function path(): LocationPath
    {
        return $this->path;
    }

    public function status(): LocationStatus
    {
        return $this->status;
    }

    public function isActive(): bool
    {
        return $this->status->isActive();
    }

    /**
     * Normaliza el código legible: trim + mayúsculas, no vacío.
     */
    private static function normalizeCode(string $code): string
    {
        $code = strtoupper(trim($code));
        if ($code === '') {
            throw WarehouseException::because('El código de la ubicación no puede estar vacío.');
        }

        return $code;
    }
}
