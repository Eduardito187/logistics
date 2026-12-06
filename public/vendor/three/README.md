# Three.js self-host (visor 3D del almacén — F11.4)

Estos archivos NO se editan a mano y NO se bajan de ningún CDN. Se **generan en el build** a partir del
paquete npm [`three`](https://www.npmjs.com/package/three) (versión fija en `package.json`, hoy `0.160.0`),
que `vite-plugin-static-copy` copia a esta carpeta desde `node_modules/three/` (ver `vite.config.js`).

Política del proyecto: **CERO CDN en runtime**. El admin Filament tiene una CSP cerrada
(`app/Http/Middleware/SecurityHeaders.php`); scripts/fuentes/tiles salen solo de `'self'`. Three.js vive
aquí igual que Leaflet vive en `public/vendor/leaflet/`, y se referencia con `asset('vendor/three/...')`
más un `<script type="importmap">` self-host en la vista de la página.

## Cómo materializarlos

```
npm ci && npm run build
```

## Archivos generados

- `three.module.min.js` — build ESM minificado de three (origen: `three/build/three.module.min.js`).
- `OrbitControls.js` — controles de órbita ESM (origen: `three/examples/jsm/controls/OrbitControls.js`);
  importa `three`, que el importmap de la página resuelve a `three.module.min.js` de esta misma carpeta.

Para subir de versión: cambiar `three` en `package.json` y volver a correr `npm ci && npm run build`.
