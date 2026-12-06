<?php

declare(strict_types=1);

namespace Logistics\Inventory\Application\ReadModel;

/**
 * Proyección de velocidad de un SKU en un rango: salida total (unidades), número de movimientos de salida,
 * clasificación ABC (Pareto) y la cuota porcentual de la salida total. Primitivos: no expone dominio.
 *
 * `abcClass` es 'A' | 'B' | 'C' (Pareto: A ≈ el 80% de la salida, B hasta 95%, C el resto). `sharePct` es
 * la fracción porcentual de la salida de este SKU sobre el total del conjunto consultado (0–100).
 */
final readonly class SkuVelocityView
{
    public function __construct(
        public string $sku,
        public int $outflowQty,
        public int $movements,
        public string $abcClass,
        public float $sharePct,
    ) {}

    /**
     * @param array{sku: string, outflow_qty: int, movements: int, abc_class: string, share_pct: float} $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            $row['sku'],
            $row['outflow_qty'],
            $row['movements'],
            $row['abc_class'],
            $row['share_pct'],
        );
    }

    /**
     * @return array{sku: string, outflow_qty: int, movements: int, abc_class: string, share_pct: float}
     */
    public function toArray(): array
    {
        return [
            'sku' => $this->sku,
            'outflow_qty' => $this->outflowQty,
            'movements' => $this->movements,
            'abc_class' => $this->abcClass,
            'share_pct' => $this->sharePct,
        ];
    }
}
