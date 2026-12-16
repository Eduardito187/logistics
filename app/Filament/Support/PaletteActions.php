<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Filament\Pages\ControlTower;
use App\Filament\Pages\DispatchGuide;
use App\Filament\Pages\ReceiveGuide;
use Commerce\Orders\Presentation\Filament\Resources\OrderResource;
use Logistics\Settings\Presentation\Filament\Pages\Configuration;
use Logistics\Shipments\Presentation\Filament\Resources\ShipmentResource;
use Logistics\Telemetry\Presentation\Filament\Pages\LiveFleetMap;
use Throwable;

/**
 * Acciones de SALTO RÁPIDO del command palette (⌘K): además de buscar entidades, ofrecer verbos
 * ("abrir despacho", "ir a recibir", "mapa en vivo", "configuración"). Cada acción se resuelve con el
 * MISMO gating por permiso que el resto del admin (canAccess), así el usuario solo ve lo que puede abrir;
 * las que no resuelven (ruta inexistente, sin permiso) simplemente no aparecen. Nunca lanza.
 *
 * Se consume server-side desde el palette (palette-mount lo pasa al Alpine), para no reimplementar el
 * filtrado por rol en el cliente. Las etiquetas van en inglés (se traducen vía es.json como el resto).
 */
final class PaletteActions
{
    /**
     * Acciones visibles para el usuario actual, ya resueltas a {label, icon, url, keywords}.
     * `keywords` ayuda al emparejado en el cliente (sinónimos que el label no incluye).
     *
     * @return list<array{label: string, icon: string, url: string, keywords: string}>
     */
    public static function visible(): array
    {
        // [clase, página, label, ícono, palabras clave]. La página 'create' resuelve el alta del recurso
        // (si existe); cualquier otra cadena o un Page se resuelven como destino directo (índice/página).
        $candidates = [
            [OrderResource::class, 'create', __('New order'), '🧾', 'order new create sale'],
            [ShipmentResource::class, 'create', __('New shipment'), '📦', 'shipment new create parcel'],
            [DispatchGuide::class, 'page', __('Open dispatch'), '🚚', 'dispatch deliver route send'],
            [ReceiveGuide::class, 'page', __('Go to Receive'), '📥', 'receive inbound receiving goods'],
            [LiveFleetMap::class, 'page', __('Live map'), '🗺️', 'map fleet live gps tracking'],
            [ControlTower::class, 'page', __('Control tower'), '📡', 'control tower dashboard operations'],
            [Configuration::class, 'page', __('Settings'), '⚙️', 'settings configuration setup'],
        ];

        $actions = [];
        foreach ($candidates as [$class, $page, $label, $icon, $keywords]) {
            $url = $page === 'create'
                ? self::createUrl($class)
                : FilamentLink::resolve($class);

            if ($url === null) {
                continue;
            }

            $actions[] = [
                'label' => $label,
                'icon' => $icon,
                'url' => $url,
                'keywords' => $keywords,
            ];
        }

        return $actions;
    }

    /**
     * URL del alta ('create') de un Resource si existe y el usuario puede acceder; null en cualquier otro
     * caso (sin página de alta, sin permiso o error). Tolerante: nunca lanza.
     *
     * @param class-string $resource
     */
    private static function createUrl(string $resource): ?string
    {
        try {
            if (!class_exists($resource)) {
                return null;
            }
            if (method_exists($resource, 'canAccess') && !$resource::canAccess()) {
                return null;
            }

            /** @var string $url */
            $url = $resource::getUrl('create');

            return $url;
        } catch (Throwable) {
            return null;
        }
    }
}
