<?php

declare(strict_types=1);

namespace App\Console\Commands\Make;

use Illuminate\Console\Command;

/**
 * Base de los generadores de scaffolding DDD/CQRS (K5): resuelven el package de un bounded context,
 * renderizan los stubs del repo (`stubs/logistics/*.stub`) y escriben archivos de forma IDEMPOTENTE
 * (nunca pisan uno existente: avisan y saltan).
 *
 * No corren docker ni tocan el dominio existente: solo crean archivos nuevos dentro de un package.
 */
abstract class AbstractGeneratorCommand extends Command
{
    /**
     * Resuelve el namespace raíz y el directorio de un bounded context escaneando los `composer.json` de
     * los packages. Soporta `Logistics\<Context>` y `Commerce\<Context>` (el PSR-4 cuya base de dos
     * segmentos mapea a `src/` y cuyo segundo segmento es el contexto pedido). Null si no se encuentra.
     *
     * @return array{namespace: string, dir: string}|null
     */
    protected function resolvePackage(string $context): ?array
    {
        $studly = str_replace(' ', '', ucwords(str_replace(['-', '_'], ' ', $context)));
        $pattern = base_path('packages').DIRECTORY_SEPARATOR.'*'.DIRECTORY_SEPARATOR.'*'.DIRECTORY_SEPARATOR.'composer.json';

        foreach (glob($pattern) ?: [] as $composerPath) {
            $raw = file_get_contents($composerPath);
            if ($raw === false) {
                continue;
            }

            $json = json_decode($raw, true);
            if (!is_array($json)) {
                continue;
            }

            $autoload = $json['autoload'] ?? null;
            $psr4 = is_array($autoload) ? ($autoload['psr-4'] ?? null) : null;
            if (!is_array($psr4)) {
                continue;
            }

            foreach ($psr4 as $namespace => $dir) {
                if (!is_string($namespace) || $dir !== 'src/') {
                    continue;
                }

                $parts = explode('\\', rtrim($namespace, '\\'));
                if (count($parts) === 2 && $parts[1] === $studly) {
                    return [
                        'namespace' => $parts[0].'\\'.$parts[1],
                        'dir' => dirname($composerPath),
                    ];
                }
            }
        }

        return null;
    }

    /**
     * Renderiza un stub reemplazando los marcadores `{{ clave }}` por sus valores.
     *
     * @param array<string, string> $replacements
     */
    protected function renderStub(string $stub, array $replacements): string
    {
        $contents = (string) file_get_contents(base_path('stubs/logistics/'.$stub));

        foreach ($replacements as $key => $value) {
            $contents = str_replace('{{ '.$key.' }}', $value, $contents);
        }

        return $contents;
    }

    /**
     * Escribe el archivo generado SOLO si no existe (idempotente): avisa y salta si ya está.
     * Devuelve true si lo creó.
     */
    protected function writeGenerated(string $path, string $contents): bool
    {
        if (is_file($path)) {
            $this->warn('Ya existe, se omite: '.$this->relative($path));

            return false;
        }

        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        file_put_contents($path, $contents);
        $this->info('Creado: '.$this->relative($path));

        return true;
    }

    /**
     * Ruta relativa a la raíz del proyecto, para mensajes legibles.
     */
    protected function relative(string $path): string
    {
        $base = base_path().DIRECTORY_SEPARATOR;

        return str_starts_with($path, $base) ? substr($path, strlen($base)) : $path;
    }

    /**
     * Pasa un nombre a StudlyCase (acepta kebab/snake/espacios).
     */
    protected function studly(string $value): string
    {
        return str_replace(' ', '', ucwords(str_replace(['-', '_'], ' ', $value)));
    }

    /**
     * Devuelve un argumento de consola como string (vacío si no es escalar): el tipo de `argument()`
     * incluye array, que no se puede castear a string.
     */
    protected function stringArgument(string $key): string
    {
        $value = $this->argument($key);

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * Devuelve una opción de consola como string (vacía si no es escalar), por el mismo motivo que
     * `stringArgument()`.
     */
    protected function stringOption(string $key): string
    {
        $value = $this->option($key);

        return is_scalar($value) ? (string) $value : '';
    }
}
