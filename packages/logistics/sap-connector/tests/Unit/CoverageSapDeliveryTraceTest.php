<?php

declare(strict_types=1);

use Logistics\SapConnector\Domain\ValueObject\SapDeliveryTrace;

/**
 * Cobertura pura (sin BD) del value object SapDeliveryTrace: foto de lectura del envío de un aviso a SAP.
 * Sin reglas propias; se verifica el constructor con y sin datos. Fechas con desplazamiento +00:00.
 */
it('construye un rastro de envío vacío por defecto', function (): void {
    $trace = new SapDeliveryTrace;

    expect($trace->lastError)->toBeNull()
        ->and($trace->responseStatus)->toBeNull()
        ->and($trace->responseBody)->toBeNull()
        ->and($trace->sentAt)->toBeNull()
        ->and($trace->nextAttemptAt)->toBeNull();
});

it('construye un rastro de envío con todos los datos', function (): void {
    $sentAt = new DateTimeImmutable('2026-05-10T10:00:00+00:00');
    $nextAttemptAt = new DateTimeImmutable('2026-05-10T10:05:00+00:00');

    $trace = new SapDeliveryTrace(
        lastError: 'connection timeout',
        responseStatus: 502,
        responseBody: '{"error":"bad gateway"}',
        sentAt: $sentAt,
        nextAttemptAt: $nextAttemptAt,
    );

    expect($trace->lastError)->toBe('connection timeout')
        ->and($trace->responseStatus)->toBe(502)
        ->and($trace->responseBody)->toBe('{"error":"bad gateway"}')
        ->and($trace->sentAt)->toBe($sentAt)
        ->and($trace->nextAttemptAt)->toBe($nextAttemptAt);
});
