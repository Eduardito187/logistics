# Apache ECharts self-host (librería de gráficos — roadmap 3D, Ola 0)

Estos archivos NO se editan a mano y NO se bajan de ningún CDN. Se **generan en el build** a partir del
paquete npm [`echarts`](https://www.npmjs.com/package/echarts) (versión fija en `package.json`, hoy `5.6.0`),
que el plugin inline `copyVendorSelfHost()` de `vite.config.js` copia a esta carpeta desde
`node_modules/echarts/dist/`.

Política del proyecto: **CERO CDN en runtime**. Se sirve la build ESM completa y se resuelve con un
`<script type="importmap">` self-host (specifier `"echarts"`); la CSP `script-src 'self'` la cubre. Se
referencia con `asset('vendor/echarts/echarts.esm.min.js')`.

> Nota de seguridad: hay un advisory XSS (GHSA-fgmj-fm8m-jvvx) para echarts < 6.1.0, severidad **moderate**.
> El CI corre `npm audit --audit-level=high`, así que no bloquea. Sólo aplica con HTML no confiable en
> formatters/tooltips; la plataforma renderiza datos propios vía el spec normalizado de `dismac-charts`
> (no inyecta HTML de usuario). Subir a echarts 6.x requiere revalidar el wrapper; queda como follow-up.

## Cómo materializarlos

```
npm ci && npm run build
```

## Archivos generados

- `echarts.esm.min.js` — build ESM completa (cubre todos los tipos), origen `echarts/dist/echarts.esm.min.js`.

La librería que lo consume está en `public/js/charts/dismac-charts.js`. Para subir de versión: cambiar
`echarts` en `package.json` y volver a correr `npm ci && npm run build`.
