<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Filament\Pages\DispatchGuide;
use App\Filament\Pages\OrderPipeline;
use App\Filament\Pages\ReceiveGuide;
use App\Filament\Pages\SimpleStart;
use App\Filament\Pages\WarehouseHub;
use Logistics\Telemetry\Presentation\Filament\Pages\LiveFleetMap;

/**
 * Ítems de la BARRA INFERIOR de navegación mobile: las pocas tareas núcleo, al alcance del pulgar, en vez del
 * cajón hamburguesa con decenas de ítems. Cada ítem se filtra por permiso (igual que las tarjetas de tarea),
 * así cada rol ve solo los suyos. Se muestran como máximo 5 (lo que entra cómodo en una barra de teléfono).
 *
 * "Inicio" siempre está (lleva a la home de tareas, que es la salida a todo lo demás). El resto aparece si el
 * usuario puede acceder; si un destino no está disponible, simplemente no ocupa lugar.
 */
final class MobileNavItems
{
    /**
     * Ítems visibles para el usuario actual, ya resueltos a {label, icon, url, active}.
     * `active` marca el ítem correspondiente a la pantalla actual (para resaltarlo).
     *
     * @return list<array{label: string, icon: string, url: string, active: bool}>
     */
    public static function visible(): array
    {
        // [clase, label, ícono]. Orden del flujo del día; Inicio primero como ancla.
        $candidates = [
            [SimpleStart::class, __('Home'), 'heroicon-o-home'],
            [DispatchGuide::class, __('Dispatch'), 'heroicon-o-truck'],
            [ReceiveGuide::class, __('Receive'), 'heroicon-o-inbox-arrow-down'],
            [LiveFleetMap::class, __('Map'), 'heroicon-o-map'],
            [OrderPipeline::class, __('Orders'), 'heroicon-o-shopping-bag'],
            // Almacén: para roles de campo (preparador/almacén) que no ven las tareas de oficina de arriba,
            // su hub aparece al alcance del pulgar; con la barra llena (5) no desplaza a nadie.
            [WarehouseHub::class, __('Warehouse'), 'heroicon-o-building-office-2'],
        ];

        $current = request()->url();
        $items = [];
        foreach ($candidates as [$class, $label, $icon]) {
            $url = FilamentLink::resolve($class);
            if ($url === null) {
                continue;
            }
            $items[] = [
                'label' => $label,
                'icon' => $icon,
                'url' => $url,
                'active' => str_starts_with($current, (string) strtok($url, '?')),
            ];
            if (count($items) >= 5) {
                break;
            }
        }

        return $items;
    }
}
