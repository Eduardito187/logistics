<?php

declare(strict_types=1);

namespace App\Http\Controllers\Embed;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Logistics\Network\Application\Query\GetNetworkGraph\GetNetworkGraph;
use Logistics\Network\Application\ReadModel\NetworkGraphView;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Tracking\Application\Query\GetTrackingStateFlow\GetTrackingStateFlow;
use Logistics\Tracking\Application\ReadModel\TrackingStateFlowView;
use Logistics\Tracking\Domain\ValueObject\VisibleStatus;

/**
 * EMBED PÚBLICO y SEGURO de la red (EX-003): una vista AGREGADA del grafo de la red o del flujo de estados,
 * pensada para insertarse como `<iframe>` en la web de un cliente/seller. Mismo patrón que el embed de
 * tracking (`/track/embed/{ref}`): anónima, de solo lectura, framable desde cualquier origen, `noindex`.
 *
 * SIN PII por diseño: solo expone TOPOLOGÍA (códigos de nodo legibles, nunca UUID; tipos; corredores) y
 * MÉTRICAS AGREGADAS (volumen, semáforo SLA, conteos por estado). No hay nombres de cliente, direcciones,
 * ni identificadores crudos: no existe dato personal que filtrar. El `ref` de la URL es el TIPO de vista
 * (allowlist), no un secreto; no habilita enumeración porque todo lo servido es público y agregado.
 *
 * Un `ref` fuera de la allowlist responde 404 genérico.
 */
final class NetworkEmbedController
{
    /**
     * Vistas embebibles permitidas → (blade, título).
     *
     * @var array<string, array{view: string, title: string}>
     */
    private const array VIEWS = [
        'network' => ['view' => 'embed.network-graph', 'title' => 'Network graph'],
        'states' => ['view' => 'embed.state-flow', 'title' => 'Order flow'],
    ];

    public function __construct(
        private readonly QueryBus $queryBus,
    ) {}

    public function __invoke(Request $request, string $ref): Response
    {
        $config = self::VIEWS[$ref] ?? null;
        if ($config === null) {
            // 404 genérico y framable: no revela nada.
            return $this->framed(new Response('Not found', 404));
        }

        $payload = $ref === 'states' ? $this->flowPayload() : $this->graphPayload();

        $response = new Response(view($config['view'], [
            'title' => $config['title'],
            'payload' => $payload,
        ])->render());

        return $this->framed($this->cached($request, $response));
    }

    /**
     * Grafo de la red en forma primitiva (sin nombres de facilidad para minimizar la superficie del embed:
     * solo código, tipo y métricas). Ante cualquier fallo, grafo vacío.
     *
     * @return array{nodes: list<array<string, mixed>>, edges: list<array<string, mixed>>}
     */
    private function graphPayload(): array
    {
        $view = $this->queryBus->ask(new GetNetworkGraph());
        if (!$view instanceof NetworkGraphView) {
            return ['nodes' => [], 'edges' => []];
        }

        $graph = $view->toArray();

        // Despojar el nombre de facilidad: el embed público solo necesita el código legible y las métricas.
        $nodes = array_map(static fn (array $n): array => [
            'key' => $n['key'],
            'label' => $n['label'],
            'type' => $n['type'],
            'status' => $n['status'],
            'volume' => $n['volume'],
            'sla' => $n['sla'],
        ], $graph['nodes']);

        return ['nodes' => $nodes, 'edges' => $graph['edges']];
    }

    /**
     * Flujo de estados en forma primitiva (estados + transiciones + conteos vivos). Ante fallo, vacío.
     *
     * @return array{states: list<array<string, mixed>>, transitions: list<array<string, mixed>>, labels: array<string, string>}
     */
    private function flowPayload(): array
    {
        $view = $this->queryBus->ask(new GetTrackingStateFlow());
        if (!$view instanceof TrackingStateFlowView) {
            return ['states' => [], 'transitions' => [], 'labels' => []];
        }

        $flow = $view->toArray();

        // El embed es de cara al cliente/seller: usamos el copy en español del dominio (VisibleStatus::label).
        $labels = [];
        foreach (VisibleStatus::cases() as $status) {
            $labels[$status->value] = $status->label();
        }

        return ['states' => $flow['states'], 'transitions' => $flow['transitions'], 'labels' => $labels];
    }

    /**
     * Permite el framing desde cualquier origen (solo el embed): `frame-ancestors *` y sin `X-Frame-Options`.
     * El contenido es público y sin PII, así que exponerlo en un iframe de terceros es seguro.
     */
    private function framed(Response $response): Response
    {
        $response->headers->set('Content-Security-Policy', 'frame-ancestors *');
        $response->headers->remove('X-Frame-Options');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    /**
     * Cabeceras de caché público + ETag: el embed no lleva PII y sale de un read model cacheable, así que
     * lo puede guardar el borde y responder 304 cuando nada cambió.
     */
    private function cached(Request $request, Response $response): Response
    {
        $etag = '"'.hash('sha256', (string) $response->getContent()).'"';
        $response->headers->set('Cache-Control', 'public, max-age=60, s-maxage=60');
        $response->setEtag(trim($etag, '"'));

        if (in_array($etag, $request->getETags(), true)) {
            $response->setNotModified();
        }

        return $response;
    }
}
