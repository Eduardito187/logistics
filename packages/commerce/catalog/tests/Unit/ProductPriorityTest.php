<?php

declare(strict_types=1);

use Commerce\Catalog\Domain\ValueObject\ProductPriority;

it('ProductPriority tiene valores estables, etiqueta y default normal', function (): void {
    expect(ProductPriority::Hot->value)->toBe('hot')
        ->and(ProductPriority::Normal->value)->toBe('normal')
        ->and(ProductPriority::Hot->label())->toBe('Hot')
        ->and(ProductPriority::Normal->label())->toBe('Normal')
        ->and(ProductPriority::default())->toBe(ProductPriority::Normal);
});

it('ProductPriority resuelve el valor ignorando la caja', function (): void {
    expect(ProductPriority::fromLoose('HOT'))->toBe(ProductPriority::Hot)
        ->and(ProductPriority::tryFromLoose('  Normal '))->toBe(ProductPriority::Normal)
        ->and(ProductPriority::tryFromLoose('otra'))->toBeNull();
});
