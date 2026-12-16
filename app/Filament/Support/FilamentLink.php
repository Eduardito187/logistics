<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Throwable;

/**
 * Resolución TOLERANTE y con gating por permiso de un enlace a una página/recurso de Filament. Devuelve la URL
 * solo si la clase existe y el usuario puede acceder (`canAccess()`); null en cualquier otro caso. Nunca lanza.
 *
 * Es el único punto que decide "¿este destino es visible y a qué URL?", reutilizado por las tarjetas de tarea
 * (home y hubs) y por la barra inferior de navegación mobile, para que el filtrado por rol sea idéntico en todos.
 */
final class FilamentLink
{
    /**
     * URL del destino si el usuario puede acceder; null si no existe, no pasa `canAccess()` o no tiene ruta.
     *
     * @param class-string         $class
     * @param array<string, mixed> $params parámetros de getUrl() (p. ej. activeTab/tableFilters para prefiltrar).
     */
    public static function resolve(string $class, array $params = []): ?string
    {
        try {
            if (!class_exists($class)) {
                return null;
            }
            if (method_exists($class, 'canAccess') && !$class::canAccess()) {
                return null;
            }

            /** @var string $url */
            $url = $params === [] ? $class::getUrl() : $class::getUrl(parameters: $params);

            return $url;
        } catch (Throwable) {
            return null;
        }
    }
}
