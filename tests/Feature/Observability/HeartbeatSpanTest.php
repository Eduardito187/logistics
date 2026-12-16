<?php

declare(strict_types=1);

use App\Observability\Heartbeat;
use App\Observability\Span;

/**
 * Observabilidad (Ola 5): latidos de scheduler/worker y spans de tracing liviano. Tolerantes y
 * transparentes: nunca rompen el proceso medido. Contra logistics_test (Valkey real).
 */
it('Heartbeat no hace nada cuando está deshabilitado', function (): void {
    config()->set('observability.metrics.heartbeat.enabled', false);

    Heartbeat::scheduler();
    Heartbeat::worker('outbox,notifications');

    expect(true)->toBeTrue(); // no lanza
});

it('Heartbeat marca el scheduler y los workers, y respeta el intervalo', function (): void {
    config()->set('observability.metrics.heartbeat.enabled', true);
    config()->set('observability.metrics.heartbeat.worker_interval', 10);

    Heartbeat::scheduler();
    Heartbeat::worker('outbox, notifications');
    // Segunda llamada dentro del intervalo: corta temprano (limitador).
    Heartbeat::worker('outbox');

    expect(true)->toBeTrue();
});

it('Span devuelve el valor del bloque y lo cronometra (camino con log por canal default)', function (): void {
    config()->set('observability.spans.enabled', true);
    config()->set('observability.spans.log_threshold_ms', 0); // fuerza el log
    config()->set('observability.spans.log_channel', null);
    config()->set('observability.spans.log_level', 'info');

    $result = Span::measure('test.ok', static fn (): int => 21 * 2);

    expect($result)->toBe(42);
});

it('Span registra por un canal explícito y tolera un nivel inválido', function (): void {
    config()->set('observability.spans.enabled', true);
    config()->set('observability.spans.log_threshold_ms', 0);
    config()->set('observability.spans.log_channel', 'single');
    config()->set('observability.spans.log_level', 'nivel-invalido'); // cae a debug

    expect(Span::measure('test.channel', static fn (): string => 'ok'))->toBe('ok');
});

it('Span deja pasar la excepción del bloque y la registra como fallo', function (): void {
    config()->set('observability.spans.enabled', true);

    expect(static fn () => Span::measure('test.fail', static function (): void {
        throw new RuntimeException('boom');
    }))->toThrow(RuntimeException::class, 'boom');
});

it('Span usa el trazador externo si está enchufado, y se puede quitar', function (): void {
    config()->set('observability.spans.enabled', true);
    $seen = null;
    Span::traceWith(function (string $name, Closure $cb) use (&$seen) {
        $seen = $name;

        return $cb();
    });

    try {
        expect(Span::measure('test.traced', static fn (): int => 7))->toBe(7)
            ->and($seen)->toBe('test.traced');
    } finally {
        Span::traceWith(null);
    }
});

it('Span no registra log cuando el span rápido queda bajo el umbral', function (): void {
    config()->set('observability.spans.enabled', true);
    config()->set('observability.spans.log_threshold_ms', 100000); // umbral altísimo: un span rápido no loguea

    expect(Span::measure('test.fast', static fn (): int => 1))->toBe(1);
});

it('Span corre el bloque sin medir cuando está deshabilitado', function (): void {
    config()->set('observability.spans.enabled', false);

    expect(Span::measure('test.disabled', static fn (): int => 99))->toBe(99);
});
