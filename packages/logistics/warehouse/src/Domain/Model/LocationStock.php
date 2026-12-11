<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Model;

use DateTimeImmutable;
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
 *
 * Dimensión LOTE / SERIE / VENCIMIENTO (W-003/W-087): opcional y retrocompatible. El stock sin seguimiento de
 * lote lleva `lot`/`serial`/`expiresAt` en null (es la fila "por defecto" del par ubicación+SKU); el stock
 * trazado por lote convive en el mismo bin como filas distintas, una por `(lote, serie)`. El vencimiento
 * alimenta el FEFO del plan de picking. Estos atributos son parte de la IDENTIDAD de la fila, por eso no
 * mutan una vez ubicado el producto (un ajuste/pick/transferencia opera sobre una fila de lote concreta).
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
        private readonly ?string $lot = null,
        private readonly ?string $serial = null,
        private readonly ?DateTimeImmutable $expiresAt = null,
    ) {}

    /**
     * Asigna un producto a una ubicación con su cantidad inicial (puede ser 0: ubicación reservada al SKU
     * sin stock todavía). Graba `ProductLocated`. El lote/serie/vencimiento son opcionales (null = stock sin
     * seguimiento de lote); el payload del evento no cambia por retrocompatibilidad (el lote vive en el ledger).
     */
    public static function locate(
        LocationStockId $id,
        WarehouseLocationId $locationId,
        string $nodeId,
        string $sku,
        int $quantity,
        ?string $lot = null,
        ?string $serial = null,
        ?DateTimeImmutable $expiresAt = null,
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

        $stock = new self($id, $locationId, $nodeId, $sku, $quantity, 0, self::normalizeLot($lot), self::normalizeLot($serial), $expiresAt);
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
     * defecto 0 por compatibilidad con filas anteriores a la columna de reservas; lote/serie/vencimiento en
     * null por compatibilidad con filas anteriores a la dimensión de lote.
     */
    public static function reconstitute(
        LocationStockId $id,
        WarehouseLocationId $locationId,
        string $nodeId,
        string $sku,
        int $quantity,
        int $reserved = 0,
        ?string $lot = null,
        ?string $serial = null,
        ?DateTimeImmutable $expiresAt = null,
    ): self {
        return new self($id, $locationId, $nodeId, $sku, $quantity, $reserved, $lot, $serial, $expiresAt);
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
     * Salida por transferencia (W-004/W-089): la mercadería deja físicamente esta ubicación hacia otra. Baja
     * la cantidad vigente SIN tocar lo reservado y nunca puede mover stock comprometido por picks en curso
     * (se exige contra el DISPONIBLE, no contra la cantidad total). Reusa el evento de ajuste con motivo
     * `transfer_out` para no cambiar el contrato de eventos.
     */
    public function transferOut(int $quantity): void
    {
        $this->assertPositiveQuantity($quantity);
        if ($quantity > $this->available()) {
            throw WarehouseException::because(
                "No hay disponible para transferir: se piden {$quantity} y hay {$this->available()} libre (sin contar reservas).",
            );
        }

        $this->quantity -= $quantity;
        $this->recordEvent(new LocationInventoryAdjusted(
            $this->id->toString(),
            $this->locationId->toString(),
            $this->nodeId,
            $this->sku,
            -$quantity,
            $this->quantity,
            'transfer_out',
        ));
    }

    /**
     * Entrada por transferencia (W-004/W-089): la mercadería llega a esta ubicación desde otra. Sube la
     * cantidad vigente. Reusa el evento de ajuste con motivo `transfer_in`.
     */
    public function transferIn(int $quantity): void
    {
        $this->assertPositiveQuantity($quantity);

        $this->quantity += $quantity;
        $this->recordEvent(new LocationInventoryAdjusted(
            $this->id->toString(),
            $this->locationId->toString(),
            $this->nodeId,
            $this->sku,
            $quantity,
            $this->quantity,
            'transfer_in',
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

    public function lot(): ?string
    {
        return $this->lot;
    }

    public function serial(): ?string
    {
        return $this->serial;
    }

    public function expiresAt(): ?DateTimeImmutable
    {
        return $this->expiresAt;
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

    /**
     * Normaliza un lote/serie: recorta espacios y trata la cadena vacía como "sin lote" (null), para que el
     * stock sin seguimiento sea siempre una única fila canónica.
     */
    private static function normalizeLot(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
