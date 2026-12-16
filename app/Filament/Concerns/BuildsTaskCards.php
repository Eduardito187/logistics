<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Filament\Support\FilamentLink;

/**
 * Lógica compartida de las pantallas "tarea-primero" (la home `SimpleStart` y los hubs de sección): arma
 * TARJETAS DE TAREA ya filtradas por permiso. Cada candidata apunta a una página/recurso de Filament y solo
 * se incluye si la clase existe y el usuario puede acceder (`canAccess()`), igual que la home original.
 *
 * Así un admin ve muchas tarjetas y un rol de campo ve solo las suyas, sin configurar menús a mano. Es solo
 * presentación: no toca dominio y resuelve las URLs de Filament de forma tolerante (nunca rompe la pantalla).
 */
trait BuildsTaskCards
{
    /**
     * Resuelve una lista de CANDIDATAS a las tarjetas visibles para el usuario actual.
     *
     * Cada candidata es un array asociativo:
     *   - class:       class-string de la página/recurso destino (obligatorio).
     *   - label:       título llano (obligatorio).
     *   - description: una línea de qué hace (opcional).
     *   - icon:        ícono heroicon (opcional).
     *   - tone:        'primary' | 'neutral' (default 'neutral').
     *   - params:      parámetros para getUrl() — p. ej. prefiltrar un recurso por tipo (opcional).
     *   - badge:       señal viva, string, p. ej. "12 listos" (opcional).
     *   - badgeTone:   'primary' | 'warning' | 'danger' | 'neutral' (opcional).
     *
     * @param  list<array<string, mixed>>                                                                                                    $candidates
     * @return list<array{label: string, description: ?string, icon: ?string, url: string, tone: string, badge: ?string, badgeTone: string}>
     */
    protected function resolveTaskCards(array $candidates): array
    {
        $cards = [];
        foreach ($candidates as $candidate) {
            $class = $candidate['class'] ?? null;
            // class_exists() además de narrowear a class-string para PHPStan, salta candidatas a clases ausentes.
            if (!is_string($class) || !class_exists($class)) {
                continue;
            }

            /** @var array<string, mixed> $params */
            $params = is_array($candidate['params'] ?? null) ? $candidate['params'] : [];
            $url = $this->urlIfAllowed($class, $params);
            if ($url === null) {
                continue;
            }

            // Señal viva (Ola 4): si la candidata no trae badge propio, se toma el conteo que el recurso
            // destino ya publica para el menú (getNavigationBadge) — p. ej. "Despachar · 12 listos". Reusa
            // el número correcto del recurso (ahora tucado, su badge ya no se veía en el menú) sin recalcular.
            $badge = isset($candidate['badge']) && $candidate['badge'] !== '' ? (string) $candidate['badge'] : null;
            $badgeTone = (string) ($candidate['badgeTone'] ?? 'neutral');
            if ($badge === null) {
                [$badge, $badgeTone] = self::badgeFromClass($class, $badgeTone);
            }

            $cards[] = [
                'label' => (string) ($candidate['label'] ?? ''),
                'description' => isset($candidate['description']) ? (string) $candidate['description'] : null,
                'icon' => isset($candidate['icon']) ? (string) $candidate['icon'] : null,
                'url' => $url,
                'tone' => (string) ($candidate['tone'] ?? 'neutral'),
                'badge' => $badge,
                'badgeTone' => $badgeTone,
            ];
        }

        return $cards;
    }

    /**
     * URL de una página/recurso de Filament SOLO si el usuario puede acceder; null si la clase no existe, no
     * tiene `canAccess()` que pase, o su ruta no está registrada. Tolerante: nunca rompe la pantalla.
     *
     * @param class-string         $class
     * @param array<string, mixed> $params parámetros de getUrl() (p. ej. tableFilters para prefiltrar).
     */
    protected function urlIfAllowed(string $class, array $params = []): ?string
    {
        return FilamentLink::resolve($class, $params);
    }

    /**
     * Badge de la tarjeta a partir del `getNavigationBadge()` del recurso destino (si lo define). Tolerante:
     * cualquier error de lectura deja la tarjeta sin badge. Devuelve [badge, tono] listos para la vista.
     *
     * @param  class-string                 $class
     * @return array{0: ?string, 1: string}
     */
    private static function badgeFromClass(string $class, string $defaultTone): array
    {
        if (!method_exists($class, 'getNavigationBadge')) {
            return [null, $defaultTone];
        }

        try {
            $badge = $class::getNavigationBadge();
        } catch (\Throwable) {
            return [null, $defaultTone];
        }
        if (!is_string($badge) || $badge === '') {
            return [null, $defaultTone];
        }

        $tone = $defaultTone;
        if (method_exists($class, 'getNavigationBadgeColor')) {
            try {
                $color = $class::getNavigationBadgeColor();
            } catch (\Throwable) {
                $color = null;
            }
            $tone = self::badgeToneFromColor(is_string($color) ? $color : null);
        }

        return [$badge, $tone];
    }

    /** Mapea un color de Filament (danger/warning/success/primary/…) al tono del badge del kit. */
    private static function badgeToneFromColor(?string $color): string
    {
        return match ($color) {
            'danger' => 'danger',
            'warning' => 'warning',
            'primary', 'success' => 'primary',
            default => 'neutral',
        };
    }
}
