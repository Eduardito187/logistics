<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Symfony\Component\Yaml\Yaml;

/*
|--------------------------------------------------------------------------
| Test de "contract drift" OpenAPI vs rutas reales (P1.3)
|--------------------------------------------------------------------------
|
| El contrato con la app Flutter vive en openapi/v1.yaml y debe actualizarse en el MISMO cambio que el
| endpoint. Este test es el candado que lo obliga: compara, path por path, las rutas HTTP realmente
| registradas en Laravel contra los `paths` del spec. Falla si:
|   (a) una ruta de API pública versionada NO está documentada en el spec, o
|   (b) un path del spec ya no corresponde a ninguna ruta registrada (path muerto).
|
| Así el contrato no se desincroniza en silencio: agregar un endpoint sin tocar el spec rompe CI.
|
| ── Cómo se normaliza (para comparar manzanas con manzanas) ─────────────────────────────────────────
|
| 1. Rutas reales: se leen con Route::getRoutes() (stack Laravel completo). Cada `uri()` llega sin slash
|    inicial y CON el prefijo de las puertas, p. ej. `api/v1/app/auth/login`, `api/v1/channels/...`,
|    `api/v1/integrations/...`, `api/v1/health`.
| 2. Filtro: solo se consideran las rutas bajo `api/v1/` — las tres puertas de API públicas más health.
|    Cada ruta restante queda FUERA por el filtro (no por la lista de exclusiones): admin Filament, Livewire,
|    la SPA web (`/app/*` servida por Inertia, SIN prefijo `api/`), broadcasting/Sanctum, assets, y
|    `api/metrics` (vive en `api/metrics`, no bajo `api/v1/`). El spec declara su server en
|    `http://localhost:8110/api/v1`, así que sus paths son relativos a `/api/v1`.
| 3. Se pasa cada ruta real a forma "relativa al server del spec": se le quita el prefijo `api/v1` y queda
|    con slash inicial (`/app/auth/login`, `/health`). Es exactamente la forma de las claves de `paths`.
| 4. Parámetros: Laravel y OpenAPI usan ambos `{param}`, pero el NOMBRE puede diferir entre capas
|    (`/app/shipments/{shipment}` en la ruta vs `/app/shipments/{shipmentId}` en el spec). Para que esa
|    diferencia de naming NO cuente como drift, se canoniza cada segmento `{...}` a un centinela `{}` en
|    AMBOS lados. El test vigila la EXISTENCIA del path, no el nombre del parámetro ni el método HTTP
|    (se comparan conjuntos de paths, ignorando GET/POST/… porque el spec documenta el path, no el verbo).
*/

/**
 * Normaliza un path (real o del spec) a su forma canónica comparable: centinela `{}` en cada parámetro.
 */
if (!function_exists('canonizarPathDeContrato')) {
    function canonizarPathDeContrato(string $path): string
    {
        return (string) preg_replace('/\{[^}]+\}/', '{}', $path);
    }
}

/**
 * Conjunto de paths de API pública (bajo `api/v1/`) realmente registrados, en forma relativa al server
 * del spec y canonizados. Clave = path canónico; valor = un path real de ejemplo (para mensajes claros).
 *
 * @return array<string, string>
 */
if (!function_exists('rutasApiRegistradasCanonizadas')) {
    function rutasApiRegistradasCanonizadas(): array
    {
        $resultado = [];

        foreach (Route::getRoutes() as $ruta) {
            $uri = $ruta->uri(); // p. ej. "api/v1/app/auth/login" (sin slash inicial)

            if (!Str::startsWith($uri, 'api/v1/')) {
                continue;
            }

            // Quitar el prefijo `api/v1` (6 chars) deja el path relativo al server, con slash inicial.
            $relativo = substr($uri, strlen('api/v1'));
            $resultado[canonizarPathDeContrato($relativo)] = $relativo;
        }

        return $resultado;
    }
}

/**
 * Conjunto de paths declarados en openapi/v1.yaml, canonizados igual que las rutas reales.
 *
 * @return array<string, string>
 */
if (!function_exists('pathsDelSpecCanonizados')) {
    function pathsDelSpecCanonizados(): array
    {
        $spec = Yaml::parseFile(base_path('openapi/v1.yaml'));
        $resultado = [];

        foreach (array_keys($spec['paths'] ?? []) as $path) {
            $resultado[canonizarPathDeContrato((string) $path)] = (string) $path;
        }

        return $resultado;
    }
}

/*
| ── Exclusiones documentadas ────────────────────────────────────────────────────────────────────────
|
| Paths de API (ya canonizados, relativos al server del spec) que, estando registrados bajo `api/v1/`, a
| propósito NO viven en openapi/v1.yaml. Cada entrada DEBE llevar el motivo. Si se documenta un endpoint,
| hay que sacarlo de aquí. Esta lista NO es para rutas de Filament/Livewire/SPA/metrics: esas ya quedan
| fuera por el filtro `api/v1/` (ver cabecera), no hace falta listarlas.
|
| Hoy no hay endpoints "internos a propósito" bajo `api/v1/`: el contrato cubre cada ruta pública viva. Si
| un endpoint nuevo no se puede documentar de inmediato, se agrega aquí con un comentario `// DRIFT
| PENDIENTE:` para que el test pase, y se borra la línea al documentarlo en openapi/v1.yaml: el test vuelve
| a vigilarlo. Lista vacía a propósito = sin drift conocido.
*/
const PATHS_REGISTRADOS_FUERA_DEL_SPEC = [
    // INTERNO A PROPÓSITO: entrega archivos de evidencia (fotos/firma de POD) desde un disco privado por
    // URL FIRMADA con vencimiento (la firma es la credencial, sin sesión ni token). No es un endpoint JSON
    // del API público, sino el mecanismo de descarga que emite EvidenceFileUrl; no va en el contrato.
    // Definido en packages/logistics/execution/.../ExecutionServiceProvider.php.
    '/evidence-files/{}/{}',
];

/*
| Paths del spec que a propósito NO tienen ruta registrada. Hoy está vacío: cada path del contrato tiene
| su ruta viva. Si en el futuro un path queda documentado sin ruta (p. ej. endpoint planeado), se agrega
| aquí con su motivo para que el test siga siendo verde a propósito y no por descuido.
*/
const PATHS_DEL_SPEC_SIN_RUTA = [
];

it('no tiene rutas de API públicas (api/v1) fuera de openapi/v1.yaml', function (): void {
    $registradas = rutasApiRegistradasCanonizadas();
    $spec = pathsDelSpecCanonizados();

    // Paths registrados que no están en el spec ni en la lista de exclusiones documentada.
    $fueraDelSpec = array_diff(
        array_keys($registradas),
        array_keys($spec),
        PATHS_REGISTRADOS_FUERA_DEL_SPEC,
    );

    // Mostrar el path de ejemplo real (con los nombres originales de parámetros) para ubicarlo rápido.
    $culpables = array_map(static fn (string $canonico): string => $registradas[$canonico], $fueraDelSpec);
    sort($culpables);

    $this->assertSame(
        [],
        $culpables,
        "Hay rutas de API bajo api/v1/ que NO están en openapi/v1.yaml.\n".
        "Documentá el endpoint en el contrato (mismo cambio) o, si es interno a propósito, agregalo a\n".
        "PATHS_REGISTRADOS_FUERA_DEL_SPEC con su motivo. Culpables:\n- ".implode("\n- ", $culpables),
    );
});

it('no tiene paths en openapi/v1.yaml sin ruta registrada (paths muertos)', function (): void {
    $registradas = rutasApiRegistradasCanonizadas();
    $spec = pathsDelSpecCanonizados();

    // Paths del spec sin ninguna ruta viva ni exclusión documentada.
    $sinRuta = array_diff(
        array_keys($spec),
        array_keys($registradas),
        PATHS_DEL_SPEC_SIN_RUTA,
    );

    $culpables = array_map(static fn (string $canonico): string => $spec[$canonico], $sinRuta);
    sort($culpables);

    $this->assertSame(
        [],
        $culpables,
        "Hay paths en openapi/v1.yaml que ya no corresponden a ninguna ruta registrada.\n".
        "Borralos del contrato o restaurá la ruta. Paths muertos:\n- ".implode("\n- ", $culpables),
    );
});
