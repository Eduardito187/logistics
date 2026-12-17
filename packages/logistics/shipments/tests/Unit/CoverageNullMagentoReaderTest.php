<?php

declare(strict_types=1);

use Logistics\Shipments\Application\Contract\MagentoOrderReader;
use Logistics\Shipments\Infrastructure\Magento\NullMagentoOrderReader;

/**
 * Cobertura del null-object del lector de Magento: binding por defecto cuando no hay tienda configurada.
 * No hace I/O; devuelve siempre una lista vacía de pedidos pendientes.
 */
it('implementa el contrato del lector de Magento', function (): void {
    expect(new NullMagentoOrderReader)->toBeInstanceOf(MagentoOrderReader::class);
});

it('no trae pedidos pendientes (null-object, sin I/O)', function (): void {
    expect((new NullMagentoOrderReader)->fetchPendingOrders())->toBe([]);
});
