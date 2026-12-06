import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import { copyFileSync, mkdirSync } from 'node:fs';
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
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
