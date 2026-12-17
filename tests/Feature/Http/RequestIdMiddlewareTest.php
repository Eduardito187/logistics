<?php

declare(strict_types=1);

use App\Http\Middleware\RequestId;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Monolog\Level;
use Monolog\LogRecord;

// M-7 — Correlación de request-id: el middleware respeta un X-Request-Id entrante seguro, genera un
// UUID v4 cuando falta o es inválido, lo deja en el Context y lo devuelve en la respuesta. La misma
// clase actúa como processor de Monolog, inyectando el id en `extra` leyéndolo del Context.

/**
 * Corre el middleware con el header dado y devuelve la respuesta.
 */
function runRequestId(?string $incoming): Response
{
    Context::flush();
    $request = Request::create('/x', 'GET');

    if ($incoming !== null) {
        $request->headers->set('X-Request-Id', $incoming);
    }

    return (new RequestId)->handle($request, static fn (Request $request): Response => new Response('ok', 200));
}

it('conserva un X-Request-Id entrante seguro', function (): void {
    $response = runRequestId('gateway-abc_123.45');

    expect($response->headers->get('X-Request-Id'))->toBe('gateway-abc_123.45')
        ->and(Context::get('request_id'))->toBe('gateway-abc_123.45');
});

it('genera un UUID v4 cuando el header falta', function (): void {
    $response = runRequestId(null);
    $requestId = (string) $response->headers->get('X-Request-Id');

    expect(Str::isUuid($requestId))->toBeTrue()
        // El dígito de versión es el primer carácter del tercer grupo del UUID.
        ->and($requestId[14])->toBe('4')
        ->and(Context::get('request_id'))->toBe($requestId);
});

it('reemplaza un id entrante con caracteres inseguros o excesivo', function (string $incoming): void {
    $response = runRequestId($incoming);
    $requestId = (string) $response->headers->get('X-Request-Id');

    expect($requestId)->not->toBe($incoming)
        ->and(Str::isUuid($requestId))->toBeTrue();
})->with([
    'espacios' => ['abc def'],
    'inyección de log' => ["abc\ninjected"],
    'símbolos' => ['<script>'],
    'vacío tras recortar' => ['   '],
    'demasiado largo' => [str_repeat('a', 129)],
]);

it('acepta un id entrante en el largo máximo', function (): void {
    $incoming = str_repeat('a', 128);

    expect(runRequestId($incoming)->headers->get('X-Request-Id'))->toBe($incoming);
});

it('no pisa un X-Request-Id que la respuesta ya trae', function (): void {
    Context::flush();
    $request = Request::create('/x', 'GET');

    $response = (new RequestId)->handle($request, static function (Request $request): Response {
        $response = new Response('ok', 200);
        $response->headers->set('X-Request-Id', 'ya-presente');

        return $response;
    });

    expect($response->headers->get('X-Request-Id'))->toBe('ya-presente');
});

it('como processor de Monolog inyecta el request_id en extra desde el Context', function (): void {
    Context::flush();
    Context::add('request_id', 'corr-123');

    $record = new LogRecord(new DateTimeImmutable, 'testing', Level::Info, 'mensaje');
    $processed = (new RequestId)($record);

    expect($processed->extra['request_id'])->toBe('corr-123');
});

it('como processor de Monolog no agrega nada si el Context no trae request_id', function (): void {
    Context::flush();

    $record = new LogRecord(new DateTimeImmutable, 'testing', Level::Info, 'mensaje');
    $processed = (new RequestId)($record);

    expect($processed->extra)->not->toHaveKey('request_id');
});
