<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Model;

use Logistics\Shared\Domain\Aggregate\AggregateRoot;
use Logistics\Warehouse\Domain\Event\ProductBarcodeReassigned;
use Logistics\Warehouse\Domain\Event\ProductBarcodeRegistered;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\ValueObject\ProductBarcodeId;

/**
 * Mapeo de un código de barras de producto (GTIN/EAN o el propio SKU impreso) a un SKU del catálogo.
 *
 * Es lo que permite que picking/recepción (3.3) validen por el código de barras *del producto* además de
 * por la etiqueta de bulto. El `barcode` es ÚNICO (su clave natural); un mismo SKU puede tener varios
 * códigos (EAN de caja, EAN de unidad, SKU interno), por eso la unicidad es por código, no por SKU. El
 * `nodeId` es opcional: un mapeo puede ser global (todo el catálogo) o específico de un nodo.
 */
final class ProductBarcode extends AggregateRoot
{
    private function __construct(
        private readonly ProductBarcodeId $id,
        private readonly string $barcode,
        private string $sku,
        private readonly ?string $nodeId,
    ) {}

    /**
     * Registra un código de barras nuevo apuntando a un SKU. Normaliza el código (la unicidad real la
     * garantiza el índice único del repositorio). Graba `ProductBarcodeRegistered`.
     */
    public static function register(
        ProductBarcodeId $id,
        string $barcode,
        string $sku,
        ?string $nodeId = null,
    ): self {
        $barcode = self::normalizeBarcode($barcode);
        $sku = self::normalizeSku($sku);
        $nodeId = self::normalizeNode($nodeId);

        $mapping = new self($id, $barcode, $sku, $nodeId);
        $mapping->recordEvent(new ProductBarcodeRegistered(
            $id->toString(),
            $barcode,
            $sku,
            $nodeId,
        ));

        return $mapping;
    }

    /**
     * Reconstituye el mapeo desde persistencia, sin grabar eventos (ya ocurrieron).
     */
    public static function reconstitute(
        ProductBarcodeId $id,
        string $barcode,
        string $sku,
        ?string $nodeId,
    ): self {
        return new self($id, $barcode, $sku, $nodeId);
    }

    /**
     * Reapunta el código a otro SKU (corrige un mapeo mal cargado). Rechaza reasignar al mismo SKU
     * (operación sin efecto). Graba `ProductBarcodeReassigned`.
     */
    public function reassignTo(string $sku): void
    {
        $sku = self::normalizeSku($sku);
        if ($sku === $this->sku) {
            throw WarehouseException::because("El código {$this->barcode} ya apunta al SKU {$sku}.");
        }

        $previousSku = $this->sku;
        $this->sku = $sku;
        $this->recordEvent(new ProductBarcodeReassigned(
            $this->id->toString(),
            $this->barcode,
            $previousSku,
            $sku,
            $this->nodeId,
        ));
    }

    public function id(): ProductBarcodeId
    {
        return $this->id;
    }

    public function barcode(): string
    {
        return $this->barcode;
    }

    public function sku(): string
    {
        return $this->sku;
    }

    public function nodeId(): ?string
    {
        return $this->nodeId;
    }

    /**
     * Normaliza el código leído: trim + mayúsculas. Los EAN/GTIN son numéricos (mayúscula no los altera) y
     * un SKU impreso queda canónico, de modo que la resolución no dependa de la caja de lo escaneado.
     */
    public static function normalizeBarcode(string $barcode): string
    {
        $barcode = strtoupper(trim($barcode));
        if ($barcode === '') {
            throw WarehouseException::because('El código de barras no puede estar vacío.');
        }

        return $barcode;
    }

    /**
     * Normaliza el SKU destino: trim, no vacío (igual criterio que el inventario por ubicación).
     */
    private static function normalizeSku(string $sku): string
    {
        $sku = trim($sku);
        if ($sku === '') {
            throw WarehouseException::because('El SKU del código de barras no puede estar vacío.');
        }

        return $sku;
    }

    /**
     * Normaliza el nodo opcional: un string vacío se guarda como null (mapeo global).
     */
    private static function normalizeNode(?string $nodeId): ?string
    {
        if ($nodeId === null) {
            return null;
        }
        $nodeId = trim($nodeId);

        return $nodeId !== '' ? $nodeId : null;
    }
}
