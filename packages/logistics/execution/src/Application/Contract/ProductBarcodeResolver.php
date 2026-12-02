<?php

declare(strict_types=1);

namespace Logistics\Execution\Application\Contract;

/**
 * Puerto que resuelve un CÓDIGO DE BARRAS DE PRODUCTO (GTIN/EAN/SKU) a su SKU (OLA 3.3). Lo provee el
 * contexto warehouse; mientras 3.3 no publique su consulta `ResolveBarcode`, la implementación por defecto
 * devuelve null (el picking por etiqueta de bulto funciona igual; el de código de barras recién valida
 * cuando warehouse ubica el mapeo).
 */
interface ProductBarcodeResolver
{
    /**
     * SKU del producto cuyo código de barras es `$barcode`; null si no se reconoce.
     */
    public function resolve(string $barcode): ?string;
}
