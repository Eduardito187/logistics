# MapLibre GL JS self-host (núcleo de mapas — roadmap 3D, Ola 0)

Estos archivos NO se editan a mano y NO se bajan de ningún CDN. Se **generan en el build** a partir del
paquete npm [`maplibre-gl`](https://www.npmjs.com/package/maplibre-gl) (versión fija en `package.json`, hoy
`5.24.1`), que el plugin inline `copyVendorSelfHost()` de `vite.config.js` copia a esta carpeta desde
`node_modules/maplibre-gl/dist/`.

Política del proyecto: **CERO CDN en runtime**. El admin Filament tiene una CSP cerrada
(`app/Http/Middleware/SecurityHeaders.php`): scripts/estilos/tiles/workers salen solo de `'self'`
(`worker-src 'self' blob:` cubre el worker de MapLibre). Se referencian con `asset('vendor/maplibre/...')`.

## Cómo materializarlos

```
npm ci && npm run build
```

## Archivos generados

- `maplibre-gl.js`  — build UMD (publica `window.maplibregl`), origen `maplibre-gl/dist/maplibre-gl.js`.
- `maplibre-gl.css` — hoja de estilos de los controles, origen `maplibre-gl/dist/maplibre-gl.css`.

El núcleo que los consume está en `public/js/map-core/dismac-map-core.js`. Para subir de versión: cambiar
`maplibre-gl` en `package.json` y volver a correr `npm ci && npm run build`.
