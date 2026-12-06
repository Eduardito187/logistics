<?php

declare(strict_types=1);

namespace Logistics\Planning\Domain\Service;

use Logistics\Planning\Domain\ValueObject\DeliveryCandidate;
use Logistics\Planning\Domain\ValueObject\PackBox;
use Logistics\Planning\Domain\ValueObject\PackResult;
use Logistics\Planning\Domain\ValueObject\VehicleRouteProfile;

/**
 * Contenedor mutable de empaque: un camión mientras se le acomodan pedidos. Vive solo dentro del
 * DailyPlanComposer (es su cuaderno de trabajo), por eso es mutable y no un value object inmutable.
 *
 * Arranca con la capacidad UTILIZABLE del camión (nominal menos la holgura) y sin departamento ni
 * franja ligados. En cuanto recibe el primer pedido queda LIGADO a ese departamento (y, en modo slots,
 * a esa franja): no vuelve a aceptar pedidos de otro departamento ni de otra franja. Así se garantiza
 * la invariante "un camión entrega a un solo departamento".
 */
final class PackingBin
{
    private ?string $boundDepartmentId = null;

    private bool $bound = false;

    private ?string $boundSlotKey = null;

    private float $usedKg = 0.0;

    private float $usedM3 = 0.0;

    /** @var list<DeliveryCandidate> */
    private array $candidates = [];

    /** Método con que se validó el contenido actual del bin (para reportería): volumetric | heuristic. */
    private string $method = PackResult::METHOD_HEURISTIC;

    private readonly VolumetricPacker $packer;

    public function __construct(
        private readonly string $vehicleId,
        private readonly ?string $vehicleDepartmentId,
        private readonly float $usableKg,
        private readonly float $usableM3,
        private readonly VehicleRouteProfile $profile,
        private readonly VehicleCompatibility $compatibility,
        private readonly ?string $dedicatedCustomerId = null,
        private readonly ?float $cargoLengthCm = null,
        private readonly ?float $cargoWidthCm = null,
        private readonly ?float $cargoHeightCm = null,
        ?VolumetricPacker $packer = null,
    ) {
        $this->packer = $packer ?? new VolumetricPacker;
    }

    /**
     * ¿Puede este bin tomar un pedido del departamento/franja dados sin violar las invariantes?
     *
     * Reglas:
     * - El departamento debe calzar: si ya está ligado, al mismo; si no, un camión flexible (sin
     *   departamento propio) acepta cualquiera, y uno con departamento propio solo el suyo.
     * - En modo slots, la franja debe calzar igual que el departamento (null = sin restricción de franja).
     * - Debe quedar capacidad en kg y m3.
     */
    public function accepts(DeliveryCandidate $candidate, ?string $slotKey): bool
    {
        if (!$this->departmentFits($candidate->departmentId)) {
            return false;
        }
        // Restricción DURA de ruteo (R-04): el camión debe poder servir el envío (tipo de carga, zona,
        // altura y peso por bulto). Sin restricciones/requisitos, siempre pasa (comportamiento previo).
        if (!$this->compatibility->canServe($this->profile, $candidate->requirement)) {
            return false;
        }
        if ($slotKey !== null && $this->bound && $this->boundSlotKey !== $slotKey) {
            return false;
        }
        // Vehículo dedicado (OLA 1.2, D6): un camión dedicado solo acepta envíos de su cliente.
        if (!$this->customerFits($candidate->customerId)) {
            return false;
        }

        $heuristicFits = $this->usedKg + $candidate->weightKg <= $this->usableKg
            && $this->usedM3 + $candidate->volumeM3 <= $this->usableM3;

        // Refinamiento volumétrico (F11.5): solo si el chequeo kg/m3 ya pasó. Si falta geometría (del
        // cajón o de algún bulto), el packer degrada y devuelve el mismo veredicto kg/m3 (sin cambios).
        if (!$heuristicFits) {
            return false;
        }

        return $this->evaluatePacking($candidate)->fits;
    }

    /**
     * Acomoda el pedido y, si es el primero, liga el bin a su departamento y franja.
     */
    public function place(DeliveryCandidate $candidate, ?string $slotKey): void
    {
        if (!$this->bound) {
            $this->bound = true;
            $this->boundDepartmentId = $candidate->departmentId;
            $this->boundSlotKey = $slotKey;
        }

        $this->usedKg += $candidate->weightKg;
        $this->usedM3 += $candidate->volumeM3;
        $this->candidates[] = $candidate;

        // El método del bin lo marca su contenido ya colocado: volumétrico solo si hay geometría completa.
        $this->method = $this->evaluatePackingOf($this->candidates)->method;
    }

    public function isEmpty(): bool
    {
        return $this->candidates === [];
    }

    public function vehicleId(): string
    {
        return $this->vehicleId;
    }

    public function departmentId(): ?string
    {
        return $this->boundDepartmentId;
    }

    public function usedKg(): float
    {
        return $this->usedKg;
    }

    public function usedM3(): float
    {
        return $this->usedM3;
    }

    /**
     * @return list<DeliveryCandidate>
     */
    public function candidates(): array
    {
        return $this->candidates;
    }

    /**
     * Método con que quedó validado el contenido del bin: 'volumetric' si se usó geometría real, o
     * 'heuristic' si se decidió por kg/m3 (faltaban dimensiones). Para reportería del empaque.
     */
    public function method(): string
    {
        return $this->method;
    }

    /**
     * Evalúa el empaque de los candidatos ya colocados MÁS uno nuevo (para decidir si aceptarlo).
     */
    private function evaluatePacking(DeliveryCandidate $incoming): PackResult
    {
        $candidates = $this->candidates;
        $candidates[] = $incoming;

        return $this->evaluatePackingOf($candidates);
    }

    /**
     * Corre el empaque volumétrico sobre un conjunto de candidatos. Degrada a la heurística kg/m3 (ya
     * chequeada aguas arriba, de ahí fits=true) cuando falta geometría del cajón o de algún bulto.
     *
     * @param list<DeliveryCandidate> $candidates
     */
    private function evaluatePackingOf(array $candidates): PackResult
    {
        $utilization = $this->usableM3 > 0.0 ? $this->usedM3 / $this->usableM3 : 0.0;

        return $this->packer->pack(
            $this->cargoLengthCm,
            $this->cargoWidthCm,
            $this->cargoHeightCm,
            array_values(array_map(
                static fn (DeliveryCandidate $c): PackBox => PackBox::of(
                    $c->lengthCm,
                    $c->widthCm,
                    $c->heightCm,
                ),
                $candidates,
            )),
            // El chequeo kg/m3 ya pasó antes de llegar aquí: la rama heurística conserva ese veredicto.
            true,
            $utilization,
        );
    }

    /**
     * El departamento del pedido calza con el estado del bin.
     */
    /**
     * Restricción de dedicación a cliente: un camión dedicado solo acepta envíos de ese cliente; un
     * camión sin dedicación acepta cualquier envío (incluidos los sin customerId).
     */
    private function customerFits(?string $candidateCustomerId): bool
    {
        if ($this->dedicatedCustomerId === null) {
            return true;
        }

        return $this->dedicatedCustomerId === $candidateCustomerId;
    }

    private function departmentFits(?string $candidateDepartmentId): bool
    {
        if ($this->bound) {
            return $this->boundDepartmentId === $candidateDepartmentId;
        }

        // Aún libre: un camión flexible (sin departamento) acepta cualquiera; uno con departamento
        // propio, solo pedidos de su mismo departamento (y nunca pedidos sin departamento resuelto).
        if ($this->vehicleDepartmentId === null) {
            return true;
        }

        return $this->vehicleDepartmentId === $candidateDepartmentId;
    }
}
