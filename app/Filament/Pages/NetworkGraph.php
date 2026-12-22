<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Concerns\TuckedUnderHub;
use Filament\Pages\Page;
use Logistics\Network\Application\Query\GetNetworkGraph\GetNetworkGraph;
use Logistics\Network\Application\ReadModel\NetworkGraphView;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;
use Logistics\Tracking\Application\Query\GetTrackingStateFlow\GetTrackingStateFlow;
use Logistics\Tracking\Application\ReadModel\TrackingStateFlowView;

/**
 * «Network graph» (NET-001 + NET-003): la red logística como grafo force-directed (nodos = CD/tiendas/hubs,
 * aristas = tramos; grosor = volumen, color = SLA) junto al diagrama de flujo de estados del seguimiento con
 * conteos vivos (dónde se atasca el flujo).
 *
 * Toda la lectura entra por el QueryBus (CQRS) en forma primitiva; el dibujo lo hacen los núcleos self-host
 * en canvas (CERO CDN). Sin UUID visible: los nodos se referencian por su código legible. Accesible: cada
 * visor tiene una tabla/lista equivalente para lectores de pantalla.
 */
final class NetworkGraph extends Page
{
    use TuckedUnderHub;
    // Herramienta de red/operaciones: solo oficina (administrador/supervisor).
    use OfficeOnly;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-share';

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.pages.network-graph';

    // Tucado: se alcanza desde el hub de sección DispatchHub, no desde el menú global.
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getNavigationGroup(): string
    {
        return __('Move goods');
    }

    public static function getNavigationLabel(): string
    {
        return __('Network graph');
    }

    public function getTitle(): string
    {
        return __('Network graph');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'graph' => $this->graph(),
            'flow' => $this->flow(),
            // Etiquetas de estado EN INGLÉS (es.json EN→ES): el diagrama las muestra sin filtrar el copy
            // en español del dominio al admin.
            'stateLabels' => self::stateLabels(),
        ];
    }

    /**
     * Grafo de la red (nodos + aristas con volumen y SLA). Forma primitiva lista para el canvas.
     *
     * @return array{nodes: list<array<string, mixed>>, edges: list<array<string, mixed>>, generated_at: string}
     */
    private function graph(): array
    {
        $view = app(QueryBus::class)->ask(new GetNetworkGraph);

        return $view instanceof NetworkGraphView
            ? $view->toArray()
            : ['nodes' => [], 'edges' => [], 'generated_at' => ''];
    }

    /**
     * Flujo de estados del seguimiento (estados + transiciones + conteos vivos).
     *
     * @return array{states: list<array<string, mixed>>, transitions: list<array<string, mixed>>, generated_at: string}
     */
    private function flow(): array
    {
        $view = app(QueryBus::class)->ask(new GetTrackingStateFlow);

        return $view instanceof TrackingStateFlowView
            ? $view->toArray()
            : ['states' => [], 'transitions' => [], 'generated_at' => ''];
    }

    /**
     * Mapa código de estado → etiqueta visible en inglés (traducida por es.json). Debe cubrir todos los
     * casos de VisibleStatus; si apareciera uno nuevo, el canvas cae a una versión "humanizada" del código.
     *
     * @return array<string, string>
     */
    public static function stateLabels(): array
    {
        return [
            'PENDING' => __('Pending payment'),
            'PROCESSING' => __('Processing'),
            'IN_PROGRESS' => __('In preparation'),
            'LOADED' => __('Loaded'),
            'ON_THE_WAY' => __('On the way'),
            'HANDED_TO_CARRIER' => __('Handed to carrier'),
            'AT_DESTINATION_COORDINATING' => __('At destination'),
            'PARTIALLY_DELIVERED' => __('Partially delivered'),
            'DELIVERED' => __('Delivered'),
            'FAILED' => __('Failed delivery'),
            'CANCELLED' => __('Cancelled'),
            'RESCHEDULED' => __('Rescheduled'),
            'RETURNED' => __('Returned'),
        ];
    }
}
