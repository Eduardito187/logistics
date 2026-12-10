<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Model;

use Logistics\Shared\Domain\Aggregate\AggregateRoot;
use Logistics\Warehouse\Domain\Event\LocationActivated;
use Logistics\Warehouse\Domain\Event\LocationCreated;
use Logistics\Warehouse\Domain\Event\LocationDeactivated;
use Logistics\Warehouse\Domain\Event\LocationGeometryAssigned;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\ValueObject\BinGeometry;
use Logistics\Warehouse\Domain\ValueObject\LocationKind;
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
        private ?BinGeometry $geometry = null,
        private LocationKind $kind = LocationKind::Rack,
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
        ?BinGeometry $geometry = null,
        LocationKind $kind = LocationKind::Rack,
    ): self {
        return new self($id, $nodeId, $code, $path, $status, $geometry, $kind);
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

    /**
     * Asigna (o reasigna) la geometría espacial del bin para el gemelo 3D y el slotting (OLA VI, F11.1).
     * Graba el hecho para el outbox. Idempotente en efecto: reasignar la misma geometría no hace nada.
     */
    public function assignGeometry(BinGeometry $geometry): void
    {
        if ($this->geometry !== null && $this->geometry->equals($geometry)) {
            return;
        }

        $this->geometry = $geometry;
        $this->recordEvent(new LocationGeometryAssigned(
            $this->id->toString(),
            $this->nodeId,
            $this->code,
            $geometry->x,
            $geometry->y,
            $geometry->z,
            $geometry->w,
            $geometry->d,
            $geometry->h,
            $geometry->maxWeightKg,
            $geometry->maxVolumeM3,
        ));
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

    public function geometry(): ?BinGeometry
    {
        return $this->geometry;
    }

    /**
     * Cambia el tipo físico del bin (estantería/estante/armario). Es un atributo presentacional del gemelo
     * 3D: no emite evento de dominio (no afecta inventario, capacidad ni al outbox/SAP). Idempotente en
     * efecto: reasignar el mismo tipo no hace nada.
     */
    public function changeKind(LocationKind $kind): void
    {
        $this->kind = $kind;
    }

    public function kind(): LocationKind
    {
        return $this->kind;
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
