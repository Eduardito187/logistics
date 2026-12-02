<?php

declare(strict_types=1);

namespace Logistics\Execution\Infrastructure\ReadModel;

use Closure;
use Logistics\Execution\Application\Contract\ProductBarcodeResolver;
use Throwable;

/**
 * Resuelve un código de barras de producto a su SKU delegando en una función que el proveedor arma SOLO si el
 * contexto warehouse publicó su consulta `ResolveBarcode` (OLA 3.3). Mientras no exista, la función es null y
 * se devuelve null: el picking por etiqueta de bulto funciona igual; el picking por código de barras recién
 * valida cuando warehouse ubica el mapeo. Así la ejecución consume warehouse por el QueryBus sin dependencia
 * de package y sin romper el build antes de 3.3.
 */
final readonly class ClosureProductBarcodeResolver implements ProductBarcodeResolver
{
    /**
     * @param (Closure(string): ?string)|null $resolver
     */
    public function __construct(
        private ?Closure $resolver = null,
    ) {}

    public function resolve(string $barcode): ?string
    {
        $barcode = trim($barcode);
        if ($barcode === '' || $this->resolver === null) {
            return null;
        }

        try {
            $sku = ($this->resolver)($barcode);
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }

        return $sku !== null && trim($sku) !== '' ? trim($sku) : null;
    }
}
