<?php

declare(strict_types=1);

namespace Logistics\Tracking\Presentation\Http\Controller;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Tracking\Application\Query\GetPublicTrackingByReference\GetPublicTrackingByReference;
use Logistics\Tracking\Application\ReadModel\PublicLinkState;
use Logistics\Tracking\Application\ReadModel\PublicTrackingSnapshot;
use Logistics\Tracking\Presentation\Http\PublicCacheHeaders;

/**
 * Página EMBEBIBLE de rastreo por REFERENCIA de pedido: la pensada para meter en un `<iframe>` dentro de la
 * web o la app del cliente. Recibe el id del pedido (o el UUID del pedido/envío) y pinta mapa en vivo,
 * paradas restantes, ETA y estado, refrescándose sola por polling. Copy en español (cliente), sin PII.
 *
 * Es autónoma y liviana (blade `tracking::embed`, NO la SPA): un solo HTML con Leaflet auto-hospedado. Es
 * anónima y de solo lectura; va FUERA de la pila "web" (sin sesión ni cookies), así que la respuesta sale
 * con `Cache-Control: public` + `ETag` y la puede guardar el borde.
 *
 * El FRAMING está permitido a propósito: `Content-Security-Policy: frame-ancestors *` y SIN
 * `X-Frame-Options`, para que cualquier sitio del cliente pueda embeberla. La respuesta no lleva PII, así
 * que exponerla en un iframe de terceros es seguro.
 *
 * Un `reference` que no resuelve responde el 404 genérico (sin revelar si existe); un enlace vencido, 410.
 */
final class EmbedTrackingPageController
{
    use PublicCacheHeaders;

    public function __construct(
        private readonly QueryBus $queryBus,
    ) {}

    public function __invoke(Request $request, string $reference): Response
    {
        $snapshot = $this->queryBus->ask(new GetPublicTrackingByReference($reference));
        $view = $snapshot instanceof PublicTrackingSnapshot ? $snapshot->view : null;

        if (!$snapshot instanceof PublicTrackingSnapshot || $view === null) {
            if ($snapshot instanceof PublicTrackingSnapshot && $snapshot->state === PublicLinkState::Expired) {
                return $this->framed(new Response(view('tracking::expired')->render(), 410));
            }

            return $this->framed(new Response(view('tracking::not-found')->render(), 404));
        }

        $response = new Response(view('tracking::embed', [
            'tracking' => $view->toArray(),
            // La referencia de la URL es con la que el iframe pollea el estado. No es PII: es la misma
            // credencial por la que se llegó a la página.
            'reference' => $reference,
        ])->render());

        return $this->framed($this->withPublicCache($request, $response, hash('sha256', (string) $response->getContent())));
    }

    /**
     * Permite el framing desde cualquier origen (solo para el embed): fija `frame-ancestors *` y no emite
     * `X-Frame-Options`. El contenido es público y sin PII.
     */
    private function framed(Response $response): Response
    {
        $response->headers->set('Content-Security-Policy', 'frame-ancestors *');
        $response->headers->remove('X-Frame-Options');

        return $response;
    }
}
