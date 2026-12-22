<?php

declare(strict_types=1);

use Commerce\Invoicing\Domain\ValueObject\InvoiceId;
use Commerce\Invoicing\Infrastructure\Gateway\SandboxTaxDocumentGateway;
use Logistics\Shared\Domain\Clock\Clock;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Adaptador SANDBOX del sistema tributario: genera número + CUF/CUFD con forma boliviana de manera
 * determinista, sin llamar al SIN. Lógica pura: no se salta.
 */
function invoicingSandboxClock(string $at = '2026-10-29T12:00:00+00:00'): Clock
{
    return new class($at) implements Clock
    {
        public function __construct(private readonly string $at) {}

        public function now(): DateTimeImmutable
        {
            return new DateTimeImmutable($this->at);
        }
    };
}

it('emite un documento con número correlativo, CUF y CUFD con la forma boliviana', function (): void {
    $gateway = new SandboxTaxDocumentGateway(invoicingSandboxClock());

    $document = $gateway->issue(InvoiceId::generate(), Uuid::generate(), 113000, 'BOB');

    expect($document->number)->toStartWith('FAC-20261029-')
        ->and($document->cuf)->not->toBeNull()
        ->and($document->cufd)->not->toBeNull()
        // CUF: 40 hex en mayúsculas; CUFD: 50 hex en mayúsculas.
        ->and($document->cuf)->toMatch('/^[0-9A-F]{40}$/')
        ->and($document->cufd)->toMatch('/^[0-9A-F]{50}$/');
});

it('es determinista: la misma emisión produce el mismo documento', function (): void {
    $gateway = new SandboxTaxDocumentGateway(invoicingSandboxClock());
    $id = InvoiceId::generate();
    $orderId = Uuid::generate();

    $a = $gateway->issue($id, $orderId, 113000, 'BOB');
    $b = $gateway->issue($id, $orderId, 113000, 'BOB');

    expect($a->number)->toBe($b->number)
        ->and($a->cuf)->toBe($b->cuf)
        ->and($a->cufd)->toBe($b->cufd);
});

it('el CUFD depende del día (misma fecha → mismo CUFD base)', function (): void {
    $gateway = new SandboxTaxDocumentGateway(invoicingSandboxClock());

    $a = $gateway->issue(InvoiceId::generate(), Uuid::generate(), 100, 'BOB');
    $b = $gateway->issue(InvoiceId::generate(), Uuid::generate(), 200, 'BOB');

    // Distinto documento (CUF distinto) pero mismo día → mismo CUFD.
    expect($a->cuf)->not->toBe($b->cuf)
        ->and($a->cufd)->toBe($b->cufd);
});
