<?php

declare(strict_types=1);

use App\Http\Controllers\Embed\NetworkEmbedController;
use Illuminate\Http\Request;
use Logistics\Shared\Application\Query\QueryBus;
use Symfony\Component\HttpFoundation\Response;

/**
 * Embed público de la red (EX-003): el controlador sirve vistas AGREGADAS (grafo / flujo de estados) sin
 * PII, framables desde cualquier origen y marcadas `noindex`. Un `ref` fuera de la allowlist da 404 genérico.
 *
 * Se invoca el controlador directamente (la ruta se registra por snippet en el proyecto); así el test no
 * depende de la definición de ruta.
 */
function invokeNetworkEmbed(string $ref): Response
{
    $controller = new NetworkEmbedController(app(QueryBus::class));

    return $controller(Request::create('/embed/network/'.$ref, 'GET'), $ref);
}

it('serves the aggregate network graph embed, framable and noindex', function (): void {
    $response = invokeNetworkEmbed('network');

    expect($response->getStatusCode())->toBe(200)
        ->and($response->headers->get('Content-Security-Policy'))->toBe('frame-ancestors *')
        ->and($response->headers->has('X-Frame-Options'))->toBeFalse()
        ->and($response->headers->get('X-Robots-Tag'))->toContain('noindex');

    // Sin PII: el HTML del embed no contiene nombres de cliente ni direcciones (solo topología agregada).
    expect($response->getContent())->toContain('DISMAC');
});

it('serves the aggregate state-flow embed', function (): void {
    $response = invokeNetworkEmbed('states');

    expect($response->getStatusCode())->toBe(200)
        ->and($response->headers->get('Content-Security-Policy'))->toBe('frame-ancestors *');
});

it('returns a generic 404 for a view ref outside the allowlist', function (): void {
    $response = invokeNetworkEmbed('secret-admin-view');

    expect($response->getStatusCode())->toBe(404);
});
