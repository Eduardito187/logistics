---
name: admin-3d-viewer
description: >-
  Construir o tocar un visor 3D/Canvas del admin Filament (gemelo del almacén, carga 3D del camión, o un
  visor nuevo sobre Three.js): núcleo self-host por importmap (CERO CDN), ciclo SPA con DismacLive, lecturas
  por QueryBus, y la REGLA DURA de que el visor NUNCA bloquea (degrada a un plano 2D en Canvas, nunca null).
  Usar cuando el dueño pida "ver en 3D", "no me carga el 3D", "que funcione en todos los navegadores/Firefox
  viejo", "no soporta WebGL", o al agregar una página con Three.js/escena/canvas.
---

# Visor 3D / Canvas del admin (Dismac logistics)

Patrón verificado en el gemelo 3D del almacén (`dismac-warehouse3d.js` + `warehouse-3d-twin.blade.php`) y la
carga 3D del camión (`dismac-truck3d.js` + `truck-3d-load.blade.php`). Memorias:
[[warehouse-truck-3d-visualization]], [[roadmap-3d-ola3-built]], [[distrack-rebrand-no-cdn]], [[admin-ui-maps]].

## 1. Regla dura: un visor opcional NUNCA bloquea la vista de datos

Un visor 3D/mapa/canvas es una capa **rica pero opcional**. Si falta (sin WebGL, GPU en blocklist, módulo que
no cargó, navegador viejo), la página **sigue plenamente usable** con los paneles de datos y una vista 2D.

- `mount()` **nunca devuelve `null`** mientras exista el contenedor. Único `return null`: contenedor ausente.
  Sin WebGL o sin núcleo 3D → devolver un **fallback 2D en Canvas** (plano cenital), no un aviso de texto.
- El fallback expone **la MISMA API pública** que el visor 3D: los métodos que dibujan se implementan en 2D,
  el resto quedan como **no-op**. Así el blade llama `viewer.setX(...)` sin romperse nunca.
- El blade igual **guarda cada llamada**: `if (viewer && typeof viewer.setLabels === 'function') { ... }`.
  Es el cinturón además del tirante: si algún día un método falta, la vista de datos no se cae.
- Los paneles de datos (unplaced, empty-state, editor, métricas, paneles del camión) corren **SIEMPRE**,
  con o sin visor.
- Degradación VISIBLE, no muda: banner ámbar ("3D no disponible; mostrando un plano 2D") + `console.warn`
  con prefijo `[dismac][<vista>]`. Nunca un canvas negro ni un `null` crudo.
- Sub-fallback: si no hay ni Canvas 2D (navegador prehistórico), lista de texto legible.

### Causa del bug clásico `Cannot read properties of null (reading 'setLabels')`
`mount()` devolvía `null` sin WebGL y el blade llamaba `viewer.setLabels(...)` sin guardar. Fix = las dos
patas: mount nunca-null + blade guardado.

### Esqueleto del fallback 2D (Canvas cenital)
- `getContext('2d')`; si no hay, caer a lista de texto.
- `worldBounds`: de la envolvente/vehículo (en **metros**, ver §4) o del bounding-box de los ítems.
- `draw()`: `devicePixelRatio`, escala-a-encajar con padding, `setTransform(dpr,...)`, pintar piso + ítems
  (color por ocupación / SKU / destino, mismos umbrales que el 3D) + marca de salida/puerta.
- Click → hit-test mundo→canvas → `opts.onBinClick`/`opts.onBoxClick`.
- `ResizeObserver` (fallback a `window.resize`) para re-pintar.
- `dispose()` quita listeners, desconecta el observer y saca el nodo del contenedor.

## 2. Núcleo self-host, CERO CDN

- Three.js **vendorizado** en `public/vendor/three/**`; el navegador lo resuelve por **importmap**
  (`"three"`, addons como `OrbitControls`). El blade hace `import(coreUrl)` dinámico del núcleo ESM
  (`dismac-three-core.js`, exporta `createViewer`/`InstancedBoxes`/`supportsWebGL`).
- Los `public/js/dismac-*.js` se sirven **directo** (NO por Vite) → tocarlos NO necesita `npm run build`.
- Lo que SÍ necesita `npm run build`: repoblar `public/vendor/three/**`. El plugin `copyThreeSelfHost()` de
  `vite.config.js` copia en `closeBundle`: planos (`three.module.min.js`, `OrbitControls`, `VRButton`,
  `ARButton`, `PointerLockControls`), `loaders/GLTFLoader.js` + `utils/BufferGeometryUtils.js` (hermanos),
  y `addons/{postprocessing,shaders,math,environments}` recursivo. WebGPU NO se vendoriza.
- GOTCHA (vendorizado): algunos imports de Three apuntan a `addons/` y otros a la raíz; si un archivo falta,
  el módulo lanza y el 3D "no carga". Síntoma: error opaco → el blade debe mostrar el **motivo real**
  (`e.message` + `console.error`), no un genérico.
- El Service Worker `sw-map-tiles.js` cachea solo prefijos de mapas/vendor, **no** el JS del 3D.
- **CACHE-BUSTING OBLIGATORIO (gotcha que costó un "no carga nada"):** `asset('js/x.js')` **NO versiona** →
  el navegador sirve el JS VIEJO cacheado y los cambios nunca llegan (el usuario tiene que limpiar caché a
  mano). Regla: a TODO `<script src>` / `coreUrl` / specifier del importmap de un archivo self-host, agregarle
  `?v=<filemtime>`. Patrón en el `@assets`: `@php($assetV = fn (string $p): string => asset($p).'?v='.(@filemtime(public_path($p)) ?: 0))`
  y usar `{{ $assetV('js/...') }}`. Para `coreUrl` fuera del `@assets`: inline
  `@js(asset('js/...').'?v='.(@filemtime(public_path('js/...')) ?: 0))`. Sigue CERO CDN (mismo origen, solo query).

## 3. Página admin: contrato

- Clase en `app/Filament/Pages/*`, auto-descubierta (`discoverPages`); gating `OfficeOnly` (o el concern de
  rol que corresponda). Texto visible en **inglés** vía `es.json` (NO spanglish); `Select::make(...)->native(false)`.
- Métodos Livewire vía `$wire`/`DismacLive` (NO REST para el admin). Lecturas por **QueryBus**; `DB::table`
  directo SOLO para selectores cross-context (nombres/placas), tolerante.
- Ciclo SPA: `window.DismacLive.session` + `live.onDispose(() => viewer?.dispose())`. Remontar debe respetar
  el estado de los toggles (p. ej. re-aplicar "color por destino" si estaba activo).
- `live.call(invoke, onResult, onError)`: SIEMPRE pasar `onError` para re-habilitar botones (un botón
  `disabled` que no se re-habilita en el error = "se cuelga").

## 3b. Cámara y encuadre (gotchas que regresaron)

- **El clamp de cámara lo pone CADA visor, no el núcleo.** `createViewer` (núcleo) NO fija
  `maxPolarAngle`/`minPolarAngle`; solo `screenSpacePanning`. Tras `createViewer`, cada visor debe hacer
  `viewer.controls.maxPolarAngle = Math.PI*0.495` (no mirar desde abajo del piso) y `minPolarAngle = 0.05`.
  Si falta, "se puede ver por debajo del gráfico" (bug que el dueño pidió evitar; regresó al perderse en el
  almacén). Verificar en AMBOS visores al tocar cámara.
- **Encuadre y envolvente = UNIÓN (dato guardado ∪ extensión real), nunca solo el dato.** Calcular la
  extensión ocupada (`ext = max(pos + dim)` por eje) y dibujar la envolvente + `frameBox/frameSphere` con
  `max(envelope, ext)`. Si no, cuando los bins/cajas exceden el envelope guardado (build aditivo, dims
  mayores) "se salen del gráfico" (quedan fuera del wireframe y del encuadre).

## 4. GOTCHA de unidades (dura)

Catálogo de producto y vehículo guardan en **CENTÍMETROS** (`length_cm`, `cargo_l_cm`…); la geometría del
almacén (`pos_*`, `dim_*`, envolvente) está en **METROS**. Los renderers convierten cm→m (`/100`,
`toMeters()`). No mezclar: una caja a escala 100× tapa toda la escena.

## 5. Verificación (sin commitear salvo pedido)

- `node --check public/js/<archivo>.js` en cada JS tocado.
- Enumerar las llamadas del blade y confirmar que el fallback las cubre:
  `grep -oE "viewer\.[a-zA-Z]+" <blade> | sort -u` ⊆ API del fallback.
- Test de render de la página Filament (p. ej. `Warehouse3DTwinTest`) — usa `withoutVite`, no necesita
  manifest. Correrlo en Docker (`docker compose exec -T app ./vendor/bin/pest <test>`) si está autorizado.
- Cambios de blade que solo tocan el `<script>` inline son server-safe (no rompen el render).
