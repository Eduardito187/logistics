<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Model;

use Logistics\Shared\Domain\Aggregate\AggregateRoot;
use Logistics\Warehouse\Domain\Event\LocationInventoryAdjusted;
use Logistics\Warehouse\Domain\Event\PickConfirmed;
use Logistics\Warehouse\Domain\Event\PickReservationReleased;
use Logistics\Warehouse\Domain\Event\PickReserved;
use Logistics\Warehouse\Domain\Event\ProductLocated;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\ValueObject\LocationStockId;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

/**
 * Inventario de un SKU en una ubicación: la cantidad vigente de ese producto en ese estante/bin.
 *
 * Nace cuando un producto se *ubica* (`locate`) con su cantidad inicial, y cambia con *ajustes* aditivos
 * (`adjust`, delta positivo o negativo). Invariante dura: la cantidad nunca puede quedar negativa. El
 * historial de cambios lo lleva el ledger (StockMovement); el agregado solo guarda el saldo.
 *
 * Para picking (3.2) lleva además `reserved`: la cantidad comprometida por picks en curso. La cantidad
 * DISPONIBLE para nuevas reservas es `quantity - reserved`. Reservar (`reserve`) no toca la cantidad
 * vigente —la mercadería sigue en el estante— solo sube `reserved`; confirmar (`confirmPick`) baja ambas
 * (la mercadería sale) y liberar (`releaseReservation`) baja solo `reserved` (pick cancelado). Invariantes:
 * ni la cantidad ni lo reservado pueden quedar negativos, y nunca se reserva por encima de lo disponible.
 */
final class LocationStock extends AggregateRoot
{
    private function __construct(
        private readonly LocationStockId $id,
        private readonly WarehouseLocationId $locationId,
        private readonly string $nodeId,
        private readonly string $sku,
        private int $quantity,
        private int $reserved = 0,
    ) {}

    /**
     * Asigna un producto a una ubicación con su cantidad inicial (puede ser 0: ubicación reservada al SKU
     * sin stock todavía). Graba `ProductLocated`.
     */
    public static function locate(
        LocationStockId $id,
        WarehouseLocationId $locationId,
        string $nodeId,
        string $sku,
        int $quantity,
    ): self {
        $nodeId = trim($nodeId);
        if ($nodeId === '') {
            throw WarehouseException::because('El nodo del inventario no puede estar vacío.');
        }
        $sku = trim($sku);
        if ($sku === '') {
            throw WarehouseException::because('El SKU no puede estar vacío.');
        }
        if ($quantity < 0) {
            throw WarehouseException::because("La cantidad inicial no puede ser negativa: {$quantity}.");
        }

        $stock = new self($id, $locationId, $nodeId, $sku, $quantity);
        $stock->recordEvent(new ProductLocated(
            $id->toString(),
            $locationId->toString(),
            $nodeId,
            $sku,
            $quantity,
        ));

        return $stock;
    }

    /**
     * Reconstituye el inventario desde persistencia, sin grabar eventos (ya ocurrieron). `reserved` por
     * defecto 0 por compatibilidad con filas anteriores a la columna de reservas.
     */
    public static function reconstitute(
        LocationStockId $id,
        WarehouseLocationId $locationId,
        string $nodeId,
        string $sku,
        int $quantity,
        int $reserved = 0,
    ): self {
        return new self($id, $locationId, $nodeId, $sku, $quantity, $reserved);
    }

    /**
     * Ajusta la cantidad en `delta` (positivo = ingreso, negativo = salida/merma), con un motivo. No puede
     * dejar la cantidad en negativo ni ser un ajuste nulo.
     */
    public function adjust(int $delta, string $reason): void
    {
        if ($delta === 0) {
            throw WarehouseException::because('El ajuste no puede ser cero.');
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw WarehouseException::because('El ajuste de inventario requiere un motivo.');
        }
        $newQuantity = $this->quantity + $delta;
        if ($newQuantity < 0) {
            throw WarehouseException::because(
                "El ajuste dejaría la cantidad en negativo ({$newQuantity}).",
            );
        }

        $this->quantity = $newQuantity;
        $this->recordEvent(new LocationInventoryAdjusted(
            $this->id->toString(),
            $this->locationId->toString(),
            $this->nodeId,
            $this->sku,
            $delta,
            $this->quantity,
            $reason,
        ));
    }

    /**
     * Reserva `quantity` para un pick en curso: compromete la cantidad (deja de estar disponible) sin
     * sacarla del estante. No puede reservarse más que lo disponible (`quantity - reserved`).
     */
    public function reserve(int $quantity): void
    {
        $this->assertPositiveQuantity($quantity);
        if ($quantity > $this->available()) {
            throw WarehouseException::because(
                "No hay disponible para reservar: se piden {$quantity} y hay {$this->available()}.",
            );
        }

        $this->reserved += $quantity;
        $this->recordEvent(new PickReserved(
            $this->id->toString(),
            $this->locationId->toString(),
            $this->nodeId,
            $this->sku,
            $quantity,
            $this->reserved,
            $this->available(),
        ));
    }

    /**
     * Confirma un pick de `quantity`: la mercadería reservada deja físicamente la ubicación. Baja la
     * reserva y la cantidad vigente. No puede confirmarse más que lo reservado.
     */
    public function confirmPick(int $quantity): void
    {
        $this->assertPositiveQuantity($quantity);
        if ($quantity > $this->reserved) {
            throw WarehouseException::because(
                "No se puede confirmar más de lo reservado: se piden {$quantity} y hay {$this->reserved} reservado.",
            );
        }

        $this->reserved -= $quantity;
        $this->quantity -= $quantity;
        $this->recordEvent(new PickConfirmed(
            $this->id->toString(),
            $this->locationId->toString(),
            $this->nodeId,
            $this->sku,
            $quantity,
            $this->quantity,
            $this->reserved,
        ));
    }

    /**
     * Libera `quantity` de una reserva sin confirmar (pick cancelado): vuelve a estar disponible. No toca
     * la cantidad vigente. No puede liberarse más que lo reservado.
     */
    public function releaseReservation(int $quantity): void
    {
        $this->assertPositiveQuantity($quantity);
        if ($quantity > $this->reserved) {
            throw WarehouseException::because(
                "No se puede liberar más de lo reservado: se piden {$quantity} y hay {$this->reserved} reservado.",
            );
        }

        $this->reserved -= $quantity;
        $this->recordEvent(new PickReservationReleased(
            $this->id->toString(),
            $this->locationId->toString(),
            $this->nodeId,
            $this->sku,
            $quantity,
            $this->reserved,
            $this->available(),
        ));
    }

    /**
     * Cantidad libre para nuevas reservas: la vigente menos la ya comprometida por picks en curso.
     */
    public function available(): int
    {
        return $this->quantity - $this->reserved;
    }

    public function id(): LocationStockId
    {
        return $this->id;
    }

    public function locationId(): WarehouseLocationId
    {
        return $this->locationId;
    }

    public function nodeId(): string
    {
        return $this->nodeId;
    }

    public function sku(): string
    {
        return $this->sku;
    }

    public function quantity(): int
    {
        return $this->quantity;
    }

    public function reserved(): int
    {
        return $this->reserved;
    }

    /**
     * Toda operación de pick mueve una cantidad estrictamente positiva.
     */
    private function assertPositiveQuantity(int $quantity): void
    {
        if ($quantity <= 0) {
            throw WarehouseException::because("La cantidad de pick debe ser positiva: {$quantity}.");
        }
    }
}
