# dismac-charts — biblioteca de gráficos de DisTrack (VZ-001/002/011)

Biblioteca de charts reutilizable, **CERO CDN**, que envuelve **ECharts self-host** y expone un
**spec normalizado de Dismac** (no el `option` crudo de ECharts). Más KPI tiles y sparklines a mano
en SVG (sin ECharts). Alineada a la skill de proyecto `dataviz` (paleta validada, daltonismo-safe,
claro/oscuro).

## Archivos

| Archivo | Qué es |
|---|---|
| `dismac-chart-theme.js` | Paleta de marca + temas ECharts (claro/oscuro) + tokens de texto/ejes. |
| `dismac-charts.js` | `createChart(el, spec)` + `toCsv(spec)`. Traduce el spec a ECharts. |
| `dismac-kpi.js` | `renderKpiTile(el, {...})` y `renderSparkline(el, points)` en SVG puro. |
| `demo.js` + `../../resources/views/dev/charts-demo.blade.php` | Galería de dev (no registrada). |

## Vendorizado de ECharts (CERO CDN — pendiente del build)

Igual que Three.js (ver `public/vendor/three/README.md`), ECharts se materializa en el build desde el
paquete npm y se copia a `public/vendor/echarts/` con `vite-plugin-static-copy`. **No** se baja de
jsdelivr/unpkg en runtime.

- Paquete: `echarts` (sugerido fijar `5.5.1` en `package.json`).
- Archivo a vendorizar: `node_modules/echarts/dist/echarts.esm.min.js` → `public/vendor/echarts/echarts.esm.min.js`.
  Es la build ESM completa (cubre line/bar/heatmap/gauge y todo lo pedido). ~1 MB min / ~335 KB gzip.
  - Alternativa "mínima" (tree-shaking con `echarts/core` + registro por componente) reduce a
    ~150–200 KB gzip, pero **exige un bundler**; como la lib se sirve como ESM estático sin bundler,
    se usa la build completa.
- Importmap en la vista (antes de cualquier import de módulo):
  ```html
  <script type="importmap">
    { "imports": { "echarts": "{{ asset('vendor/echarts/echarts.esm.min.js') }}" } }
  </script>
  ```
- Añadir el origen al test de cumplimiento CERO CDN (QA-005) y a la CSP (`'self'` ya lo cubre).

## Shape del spec normalizado

```js
{
  type: 'line'|'area'|'bar'|'stackedBar'|'combo'|'heatmap'|'gauge', // requerido
  title, subtitle, ariaLabel,            // texto visible (inglés)
  theme: 'auto'|'light'|'dark',          // default 'auto' (lee el tema del panel DisTrack)

  // line/area/bar/stackedBar/combo:
  categories: ['Jan','Feb',...],
  series: [{ name:'La Paz', data:[1,2,3], kind:'line'|'area'|'bar' /* solo combo */ }],
  percent: true,                         // stackedBar al 100%
  yUnit: '%',                            // sufijo de ticks del eje Y

  // heatmap:
  xLabels, yLabels, cells:[[x,y,value],...], valueLabel,

  // gauge:
  value, min, max, unit, thresholds:[{to:60,tone:'good'},{to:85,tone:'warning'}],

  large: true,                           // fuerza canvas + decimación LTTB (si no, automático >1200 pts)
}
```

## Uso en un dashboard (Blade + @script de Livewire)

```blade
@assets
    <script type="importmap">
      { "imports": { "echarts": "{{ asset('vendor/echarts/echarts.esm.min.js') }}" } }
    </script>
    <script src="{{ asset('js/dismac-live.js') }}"></script>
@endassets

<div wire:ignore id="chart-deliveries" style="height:300px"></div>

@script
<script type="module">
    import { createChart } from '{{ asset('js/charts/dismac-charts.js') }}';

    const live = window.DismacLive.session({ el: $el, component: $wire.__instance });
    const chart = createChart(document.getElementById('chart-deliveries'), @js($this->chartSpec));
    live.onDispose(() => chart.dispose());                  // sin fugas al navegar (SPA)
    live.every(10000, () => live.call(                      // streaming opcional
        () => $wire.chartSpec(),
        (spec) => chart.update(spec),
    ));
</script>
@endscript
```

El servidor inyecta el spec como array (CQRS/read model → forma primitiva, nunca el objeto de dominio).

## Accesibilidad y rendimiento (VZ-011)

- Cada chart añade una **tabla equivalente oculta** (clip) para lectores de pantalla, más `role="img"`
  + `aria-label`. ECharts emite además su propia descripción ARIA.
- Respeta `prefers-reduced-motion` (desactiva animación).
- Series grandes (> 1200 puntos o `large:true`): `large`/`largeThreshold` en barras, muestreo **LTTB**
  en líneas, `progressive` en heatmap.

## Paleta

- Series categóricas: paleta validada de la skill `dataviz` (8 tonos, claro/oscuro), daltonismo-safe.
- Acento de marca DisTrack (rojo #E30613) reservado a UNA sola serie (sparkline/KPI/gauge).
- Estados fijos good/warning/serious/critical (icono + etiqueta acompañan el color, nunca color solo).
- Superficies: claro `#ffffff`, oscuro Noche `#141414`. Validado con `dataviz/scripts/validate_palette.js`.
