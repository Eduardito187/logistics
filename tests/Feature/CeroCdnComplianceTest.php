<?php

declare(strict_types=1);

// QA-005 (roadmap 3D): cumplimiento de la regla dura CERO CDN. Ningún asset de runtime (scripts, estilos,
// fuentes, tiles, workers, módulos 3D/mapas/charts) puede cargarse desde un CDN externo: todo va self-host
// por asset('vendor/...') o rutas relativas. Este test escanea las vistas Blade y nuestro JScliente (NO
// public/vendor, que son libs copiadas) en busca de orígenes de CDN conocidos referenciados como URL.

/** Hosts de CDN / orígenes externos que NUNCA deben cargar un asset en runtime. */
const CERO_CDN_DENIED_HOSTS = [
    'cdn.jsdelivr.net',
    'unpkg.com',
    'cdnjs.cloudflare.com',
    'ajax.googleapis.com',
    'fonts.googleapis.com',
    'fonts.gstatic.com',
    'code.jquery.com',
    'api.mapbox.com',
    'demotiles.maplibre.org',
    'tile.openstreetmap.org',
    'unpkg.io',
    'esm.sh',
    'skypack.dev',
];

/**
 * Devuelve los archivos a escanear: vistas Blade de la app y los paquetes, más nuestro JS cliente
 * (excluyendo public/vendor, que son librerías self-host copiadas, y node_modules).
 *
 * @return list<string>
 */
function ceroCdnScannableFiles(): array
{
    $root = dirname(__DIR__, 2);
    $patterns = [
        $root.'/resources/views',
        $root.'/packages',
        $root.'/public/js',
    ];

    $files = [];
    foreach ($patterns as $base) {
        if (!is_dir($base)) {
            continue;
        }
        /** @var iterable<SplFileInfo> $iterator */
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
        );
        foreach ($iterator as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if (str_contains($path, '/node_modules/') || str_contains($path, '/public/vendor/')) {
                continue;
            }
            if (str_contains($path, '/vendor/')) {
                continue; // dependencias Composer de los paquetes
            }
            $ext = $file->getExtension();
            if ($ext === 'php' && str_ends_with($path, '.blade.php')) {
                $files[] = $path;
            } elseif ($ext === 'js') {
                $files[] = $path;
            }
        }
    }

    return $files;
}

it('serves every runtime asset self-host (CERO CDN): no external CDN origin is referenced', function (): void {
    $offenders = [];

    foreach (ceroCdnScannableFiles() as $path) {
        $contents = (string) file_get_contents($path);
        foreach (CERO_CDN_DENIED_HOSTS as $host) {
            // Solo cuenta como violación si el host aparece como ORIGEN de una URL (precedido por //),
            // no una mención en prosa. Cubre https://host, http://host y //host (protocol-relative).
            if (preg_match('#//'.preg_quote($host, '#').'#i', $contents) === 1) {
                $offenders[] = str_replace(dirname(__DIR__, 2).'/', '', str_replace('\\', '/', $path)).' → '.$host;
            }
        }
    }

    expect($offenders)->toBe([], 'Assets de CDN externos detectados (deben ir self-host): '.implode('; ', $offenders));
});
