<?php

declare(strict_types=1);

namespace Logistics\Capacity\Domain;

use Logistics\Capacity\Domain\Event\CapacityWindowActivated;
use Logistics\Capacity\Domain\ValueObject\ActiveHorizonId;
use Logistics\Capacity\Domain\ValueObject\SlotDate;
use Logistics\Shared\Domain\Aggregate\AggregateRoot;

/**
 * Horizonte activo de cupos de un alcance: hasta qué fecha hay cupos activados ("cupos activos hasta
 * <fecha>") para un municipio, para una zona (eje alternativo) o global (ambos null). Es la raíz de
 * agregado que registra el avance del horizonte y lo que consulta el enforcement del consumo.
 *
 * El alcance es EXACTAMENTE uno: municipio y zona nunca van juntos (coherente con la invariante de
 * BucketScope). El horizonte solo avanza: extendTo nunca lo retrocede (reactivar un rango que termina
 * antes no acorta lo ya ofrecido). Cada avance graba CapacityWindowActivated.
 */
final class ActiveHorizon extends AggregateRoot
{
    private function __construct(
        private readonly ActiveHorizonId $id,
        private readonly ?string $municipalityId,
        private SlotDate $activeUntil,
        private readonly ?string $zoneId = null,
    ) {}

    /**
     * Inicia el horizonte de un municipio (o global, con municipio null) hasta una fecha: graba
     * CapacityWindowActivated.
     */
    public static function start(ActiveHorizonId $id, ?string $municipalityId, SlotDate $activeUntil): self
    {
        $municipalityId = self::normalizeScope($municipalityId);
        $horizon = new self($id, $municipalityId, $activeUntil);
        $horizon->recordEvent(new CapacityWindowActivated($id->toString(), $municipalityId, $activeUntil->toString()));

        return $horizon;
    }

    /**
     * Inicia el horizonte de una ZONA (eje alternativo al municipio) hasta una fecha: graba
     * CapacityWindowActivated con la zona.
     */
    public static function startForZone(ActiveHorizonId $id, string $zoneId, SlotDate $activeUntil): self
    {
        $zoneId = self::normalizeScope($zoneId);
        $horizon = new self($id, null, $activeUntil, $zoneId);
        $horizon->recordEvent(new CapacityWindowActivated($id->toString(), null, $activeUntil->toString(), $zoneId));

        return $horizon;
    }

    /**
     * Rehidrata desde el estado persistido. No graba eventos. El alcance es municipio (o global) y, como
     * eje alternativo, zona: nunca ambos.
     */
    public static function fromState(ActiveHorizonId $id, ?string $municipalityId, SlotDate $activeUntil, ?string $zoneId = null): self
    {
        return new self($id, self::normalizeScope($municipalityId), $activeUntil, self::normalizeScope($zoneId));
    }

    /**
     * Mueve el horizonte hacia adelante hasta la fecha dada si es posterior a la actual. Si no avanza,
     * devuelve false y no graba evento (idempotente ante reactivaciones de rangos ya cubiertos).
     */
    public function extendTo(SlotDate $until): bool
    {
        if (!$until->isAfter($this->activeUntil)) {
            return false;
        }

        $this->activeUntil = $until;
        $this->recordEvent(new CapacityWindowActivated($this->id->toString(), $this->municipalityId, $until->toString(), $this->zoneId));

        return true;
    }

    /**
     * ¿La fecha cae dentro del horizonte activo (es anterior o igual a active_until)?
     */
    public function covers(SlotDate $date): bool
    {
        return $date->isOnOrBefore($this->activeUntil);
    }

    public function id(): ActiveHorizonId
    {
        return $this->id;
    }

    public function municipalityId(): ?string
    {
        return $this->municipalityId;
    }

    public function zoneId(): ?string
    {
        return $this->zoneId;
    }

    public function activeUntil(): SlotDate
    {
        return $this->activeUntil;
    }

    private static function normalizeScope(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
