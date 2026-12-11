import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import { copyFileSync, mkdirSync, cpSync } from 'node:fs';
import { resolve } from 'node:path';

// CERO CDN: el visor 3D del almacén (F11.4) usa Three.js SELF-HOST. En vez de un plugin externo acoplado
// a la versión de Vite (vite-plugin-static-copy cambió la estructura de salida entre v2 y v4 y rompía el
// pinneo de vite 8), un plugin INLINE mínimo copia el módulo ESM de three y OrbitControls desde el paquete
// npm `three` (pinneado en package.json) a public/vendor/three/, con nombre plano, al cerrar el bundle.
// El runtime los sirve con asset('vendor/three/...') y los resuelve vía <script type="importmap">; jamás
// desde un CDN. Correr `npm ci && npm run build` materializa estos archivos.
function copyThreeSelfHost() {
    return {
        name: 'dismac-copy-three-self-host',
        apply: 'build',
        closeBundle() {
            const dest = resolve(__dirname, 'public/vendor/three');
            mkdirSync(dest, { recursive: true });
            copyFileSync(
                resolve(__dirname, 'node_modules/three/build/three.module.min.js'),
                resolve(dest, 'three.module.min.js'),
            );
            copyFileSync(
                resolve(__dirname, 'node_modules/three/examples/jsm/controls/OrbitControls.js'),
                resolve(dest, 'OrbitControls.js'),
            );
            // XR (ola 3): botones WebXR self-host, planos como OrbitControls (no tienen imports relativos).
            // El gemelo los resuelve por importmap como vendor/three/VRButton.js y vendor/three/ARButton.js.
            copyFileSync(
                resolve(__dirname, 'node_modules/three/examples/jsm/webxr/VRButton.js'),
                resolve(dest, 'VRButton.js'),
            );
            copyFileSync(
                resolve(__dirname, 'node_modules/three/examples/jsm/webxr/ARButton.js'),
                resolve(dest, 'ARButton.js'),
            );

            // GW (ola 3): primera persona (PointerLockControls, plano, sin imports relativos) e import glTF
            // (GLTFLoader). El gemelo los carga por URL con import(asset('vendor/three/...')); su `from 'three'`
            // interno resuelve por el importmap. GLTFLoader hace `import '../utils/BufferGeometryUtils.js'`
            // RELATIVO, por eso van como HERMANOS: loaders/GLTFLoader.js + utils/BufferGeometryUtils.js.
            copyFileSync(
                resolve(__dirname, 'node_modules/three/examples/jsm/controls/PointerLockControls.js'),
                resolve(dest, 'PointerLockControls.js'),
            );
            mkdirSync(resolve(dest, 'loaders'), { recursive: true });
            mkdirSync(resolve(dest, 'utils'), { recursive: true });
            copyFileSync(
                resolve(__dirname, 'node_modules/three/examples/jsm/loaders/GLTFLoader.js'),
                resolve(dest, 'loaders/GLTFLoader.js'),
            );
            copyFileSync(
                resolve(__dirname, 'node_modules/three/examples/jsm/utils/BufferGeometryUtils.js'),
                resolve(dest, 'utils/BufferGeometryUtils.js'),
            );

            // Roadmap 3D (olas E3D/GW/XR): addons de three/examples/jsm que se importan ENTRE SÍ con rutas
            // RELATIVAS (./Pass.js, ../shaders/CopyShader.js). Por eso NO se copian planos como OrbitControls:
            // hay que PRESERVAR la jerarquía de examples/jsm bajo public/vendor/three/addons/ y mapear en el
            // importmap el prefijo con barra final ("three/addons/": asset('vendor/three/addons') + "/").
            // Cubre: postproceso (SSAO/bloom/outline, E3D-010), environment procedural (RoomEnvironment,
            // E3D-009), controles de primera persona (PointerLock) y carga glTF (GW), y los botones WebXR
            // (VR/AR, XR). WebGPU (E3D-008) queda fuera a propósito: arrastra ~238 archivos del TSL
            // experimental de 0.160 y el detector cae a WebGL2 si el addon no está vendorizado.
            const jsm = resolve(__dirname, 'node_modules/three/examples/jsm');
            const addons = resolve(dest, 'addons');
            for (const dir of ['postprocessing', 'shaders', 'math', 'environments']) {
                cpSync(resolve(jsm, dir), resolve(addons, dir), { recursive: true });
            }
        },
    };
}

// CERO CDN (roadmap 3D, Ola 0): MapLibre GL JS (núcleo de mapas `dismac-map-core`) y ECharts (librería de
// gráficos `dismac-charts`) se SELF-HOSTEAN igual que Three.js — se copian del paquete npm (pinneado en
// package.json) a public/vendor/ al cerrar el bundle. El runtime los sirve con asset('vendor/...') y jamás
// desde un CDN. `npm ci && npm run build` materializa estos archivos.
function copyVendorSelfHost() {
    return {
        name: 'dismac-copy-vendor-self-host',
        apply: 'build',
        closeBundle() {
            const copies = [
                // MapLibre GL JS: build UMD (publica window.maplibregl) + su hoja de estilos.
                ['node_modules/maplibre-gl/dist/maplibre-gl.js', 'public/vendor/maplibre/maplibre-gl.js'],
                ['node_modules/maplibre-gl/dist/maplibre-gl.css', 'public/vendor/maplibre/maplibre-gl.css'],
                // ECharts: build ESM completa (cubre todos los tipos; se resuelve por importmap self-host).
                ['node_modules/echarts/dist/echarts.esm.min.js', 'public/vendor/echarts/echarts.esm.min.js'],
            ];
            for (const [from, to] of copies) {
                const target = resolve(__dirname, to);
                mkdirSync(resolve(target, '..'), { recursive: true });
                copyFileSync(resolve(__dirname, from), target);
            }
        },
    };
}

// Único build de assets: el tema del panel admin de Filament. La SPA Vue/Inertia fue eliminada;
// el admin es el único frontend.
//
// CERO CDN (incluido el build): las fuentes del tema (Barlow / Barlow Condensed / IBM Plex Mono) están
// AUTO-HOSPEDADAS en resources/fonts y declaradas con @font-face en theme.css. No se usa el plugin de
// fuentes de bunny.net (traía 'Instrument Sans' de un CDN en build y ni siquiera se usaba en el tema).
export default defineConfig({
    plugins: [
        laravel({
            // Tema del admin Filament + Echo + bundle de la app Vue/Inertia (cliente/campo). Inputs
            // independientes: la SPA no toca el tema del admin.
            input: [
                'resources/css/filament/admin/theme.css',
                'resources/js/echo.js',
                'resources/js/app.js',
            ],
            refresh: true,
        }),
        vue(),
        tailwindcss(),
        copyThreeSelfHost(),
        copyVendorSelfHost(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
