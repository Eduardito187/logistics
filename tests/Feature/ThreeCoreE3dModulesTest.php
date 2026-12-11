<?php

declare(strict_types=1);

// E3D (roadmap 3D, olas P2/P3): verifica que los submódulos nuevos del núcleo 3D existan, sean self-host (CERO
// CDN) y expongan su API pública. Es una prueba de ESTRUCTURA (sin navegador): no ejecuta Three.js, solo
// asegura que los archivos estén, no referencien un CDN y declaren las exportaciones esperadas. La validación
// fina de orígenes la hace CeroCdnComplianceTest sobre public/js completo.

/** Submódulos E3D esperados bajo public/js/three-core y sus exportaciones clave. */
const E3D_MODULES = [
    'memory.js' => ['installMemoryBudget', 'ResourceTracker', 'MemoryBudget', 'disposeObject3D', 'clearGroup'],
    'webgpu.js' => ['detectRenderCapability', 'probeRenderCapability', 'createBestRenderer', 'tryCreateWebGPURenderer'],
    'materials.js' => ['createEnvironment', 'createWarehouseMaterials'],
    'postfx.js' => ['createPostFX'],
    'streaming.js' => ['createSceneStreamer'],
    'benchmark.js' => ['runBenchmark', 'FpsMeter', 'BENCH_RESULT_KEY'],
    'benchmark-demo.js' => [],
];

/** Patrones de origen de CDN prohibidos como URL en runtime. */
const E3D_DENIED_CDN = ['cdn.jsdelivr.net', 'unpkg.com', 'cdnjs.cloudflare.com', 'esm.sh', 'skypack.dev', 'esm.run'];

function e3dThreeCorePath(string $file): string
{
    return dirname(__DIR__, 2).'/public/js/three-core/'.$file;
}

it('ships every E3D submodule under public/js/three-core', function (): void {
    foreach (array_keys(E3D_MODULES) as $file) {
        expect(is_file(e3dThreeCorePath($file)))->toBeTrue("Falta el submódulo E3D: {$file}");
    }
});

it('exposes the expected public API in each E3D submodule', function (): void {
    foreach (E3D_MODULES as $file => $exports) {
        $source = (string) file_get_contents(e3dThreeCorePath($file));
        foreach ($exports as $symbol) {
            // Nota: toContain() de Pest es VARIÁDICO (cada argumento es un needle); por eso NO se le pasa un
            // mensaje como 2º argumento (se buscaría como texto a encontrar). El nombre del test ya ubica el fallo.
            expect($source)->toContain($symbol);
        }
    }
});

it('keeps every E3D submodule self-host (no CDN origin, bare three specifiers only)', function (): void {
    foreach (array_keys(E3D_MODULES) as $file) {
        $source = (string) file_get_contents(e3dThreeCorePath($file));

        foreach (E3D_DENIED_CDN as $host) {
            expect(preg_match('#//'.preg_quote($host, '#').'#i', $source))
                ->toBe(0, "El submódulo {$file} referencia un CDN: {$host}");
        }

        // Los imports de three deben ser especificadores NUDOS ('three' o 'three/addons/...'), resueltos por el
        // importmap self-host; nunca una URL http(s) ni una ruta a node_modules.
        if (preg_match_all('#from\s+[\'"]([^\'"]+)[\'"]#', $source, $matches) > 0) {
            foreach ($matches[1] as $specifier) {
                $isCdn = (bool) preg_match('#^https?://#i', $specifier);
                $isNodeModules = str_contains($specifier, 'node_modules');
                expect($isCdn || $isNodeModules)
                    ->toBeFalse("El submódulo {$file} importa desde un origen no self-host: {$specifier}");
            }
        }
    }
});

it('registers the benchmark dev view with a self-host importmap', function (): void {
    $blade = dirname(__DIR__, 2).'/resources/views/dev/three-benchmark-demo.blade.php';
    expect(is_file($blade))->toBeTrue('Falta la vista dev del benchmark 3D');

    $source = (string) file_get_contents($blade);
    expect($source)->toContain('type="importmap"')
        ->and($source)->toContain("asset('vendor/three/three.module.min.js')")
        ->and($source)->toContain("asset('js/three-core/benchmark-demo.js')");

    foreach (E3D_DENIED_CDN as $host) {
        expect(preg_match('#//'.preg_quote($host, '#').'#i', $source))
            ->toBe(0, "La vista del benchmark referencia un CDN: {$host}");
    }
});
