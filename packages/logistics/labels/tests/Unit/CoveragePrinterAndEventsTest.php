<?php

declare(strict_types=1);

use Logistics\Labels\Domain\Event\LabelsEmitted;
use Logistics\Labels\Domain\Exception\InvalidPrinterException;
use Logistics\Labels\Domain\ValueObject\PrinterDetails;
use Logistics\Labels\Domain\ValueObject\PrinterEndpoint;
use Logistics\Labels\Domain\ValueObject\PrinterId;
use Logistics\Labels\Domain\ValueObject\PrinterLanguage;

/**
 * Cobertura pura (sin BD) de etiquetas: evento LabelsEmitted, value object PrinterDetails
 * (normalización + nombre obligatorio), enum PrinterLanguage y el id tipado PrinterId.
 */
it('serializa la emisión de etiquetas de un pedido', function (): void {
    $event = new LabelsEmitted('ORD-1001', 7, ['l1', 'l2', 'l3'], true, 1_700_000_000);

    expect($event->eventName())->toBe('labels.labels_emitted')
        ->and($event->aggregateId())->toBe('ORD-1001')
        ->and($event->payload())->toBe([
            'order_number' => 'ORD-1001',
            'key_id' => 7,
            'label_ids' => ['l1', 'l2', 'l3'],
            'label_count' => 3,
            'pre_emitted' => true,
            'emitted_at' => 1_700_000_000,
        ]);
});

it('normaliza los datos de una impresora y exige nombre', function (): void {
    $details = new PrinterDetails(
        name: '  Dock Printer  ',
        model: '  ',
        endpoint: PrinterEndpoint::of('192.168.1.50'),
        language: PrinterLanguage::Zpl,
        nodeId: '  node-9  ',
        location: '',
    );

    expect($details->name)->toBe('Dock Printer')
        ->and($details->model)->toBeNull()
        ->and($details->nodeId)->toBe('node-9')
        ->and($details->location)->toBeNull()
        ->and($details->endpoint->port)->toBe(PrinterEndpoint::DEFAULT_PORT);
});

it('rechaza una impresora sin nombre', function (): void {
    expect(fn () => new PrinterDetails('   ', null, PrinterEndpoint::of('zebra.local'), PrinterLanguage::Other))
        ->toThrow(InvalidPrinterException::class);
});

it('etiqueta cada lenguaje de impresión', function (): void {
    expect(PrinterLanguage::Zpl->label())->toBe('ZPL (Zebra)')
        ->and(PrinterLanguage::Other->label())->toBe('Other')
        ->and(PrinterLanguage::from('zpl'))->toBe(PrinterLanguage::Zpl)
        ->and(array_map(fn (PrinterLanguage $l): string => $l->value, PrinterLanguage::cases()))
        ->toBe(['zpl', 'other']);
});

it('genera y reconstruye el id tipado de una impresora', function (): void {
    $id = PrinterId::generate();

    expect(PrinterId::fromString($id->toString())->equals($id))->toBeTrue();
});
