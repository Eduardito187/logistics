# Roadmap — 3D, mapas y gráficos al siguiente nivel

> **Escrito para**: el dueño del proyecto y el equipo de desarrollo (frontend 3D + backend de lectura).
> **Meta**: llevar la visualización 3D (gemelo de almacén, estiba de camión), los mapas geográficos y los
> gráficos/dashboards de Dismac logistics a nivel producto de clase mundial. "El cielo es el límite":
> este documento NO se autocensura por esfuerzo; prioriza para ejecutarse por olas.
> **Fecha**: 2026-12-10.

## 0. Estado actual (línea base real, sin inventar)

- **Motor 3D**: Three.js `0.160.0` **self-host** (CERO CDN) vía `importmap`, con `OrbitControls`. Motor en
  `public/js/dismac-warehouse3d.js`; ciclo de vida SPA (libera la escena al navegar) en `public/js/dismac-live.js`.
- **Gemelo digital del almacén** — `app/Filament/Pages/Warehouse3DTwin.php` (+ `warehouse-3d-twin.blade.php`):
  visor cliente, **time-travel** (slider → `GetWarehouseLayoutAt`), heatmap por SKU (`GetLocationsForSku`),
  editor de geometría de bins, auto-layout, build-from-blueprint, import/export de mapa, plantillas. Todas las
  lecturas por **CQRS** (`QueryBus → GetWarehouseLayout`). Caché de layout en Valkey (W-068, Ola 1).
- **Estiba 3D del camión** — `app/Filament/Pages/Truck3DLoad.php` (+ `truck-3d-load.blade.php`): empaque con
  sugerencias. **Gotcha** de unidades: catálogo/vehículo en **cm**, almacén en **m**.
- **Mapas** — Leaflet + OSRM/OSM **self-host** (`CoverageMap.php`, `NodeMap.php`, `LiveFleetMap`, telemetría GPS
  en vivo, ruteo por calles/reruteo). Geoman para dibujar geocercas. Tiles resilientes.
- **Gráficos** — **sin** librería de charts (no hay apex/echarts/chart.js/d3 en `package.json`); los KPI/dashboards
  son SVG/CSS a mano. Existe la skill de proyecto `dataviz` (sistema de color accesible, specs de marca).
- **Regla dura transversal**: **CERO CDN en runtime** (Three, tiles, fuentes, todo self-host). Admin en inglés
  (es.json EN→ES). Sin UUID visible. Lecturas por CQRS/read models. A escala de millones de registros.

Severidades: **P0** habilitador fundacional (desbloquea el resto) · **P1** alto impacto · **P2** valor claro ·
**P3** "wow"/exploratorio. Cada ítem: *estado → objetivo → cómo*.

---

## MÓDULO A — Motor 3D y rendimiento (código `E3D`)

- **E3D-001 (P0)** *Un solo motor 3D reutilizable*. Hoy la lógica vive en `dismac-warehouse3d.js` acoplada al
  gemelo. → Extraer un **núcleo `dismac-three-core`** (escena, cámara, luces, loop, resize, dispose, picking,
  input) que consuman almacén, camión y futuros visores. Cómo: módulo ESM self-host con API `createViewer(canvas, opts)`.
- **E3D-002 (P0)** *Instancing para racks/bins*. Miles de cajas = miles de draw-calls. → `InstancedMesh` por tipo
  de bin/caja (una llamada por material), colores por atributo de instancia. Objetivo: 100k celdas a 60 fps.
- **E3D-003 (P1)** *LOD (nivel de detalle)*. → Geometrías simplificadas a distancia (caja → quad → punto);
  `THREE.LOD`. Para almacenes enormes vistos de lejos.
- **E3D-004 (P1)** *Frustum + occlusion culling*. → No renderizar lo fuera de cámara ni lo ocluido por racks;
  usar `frustumCulled` y occlusion queries/`BVH`.
- **E3D-005 (P1)** *GPU picking*. Hoy el click probablemente hace raycast CPU. → Picking por color-buffer en GPU
  para selección O(1) con miles de objetos.
- **E3D-006 (P1)** *Offload a Web Worker*. → Mover el cálculo de layout/packing/teselado a un worker + `OffscreenCanvas`
  para no congelar la UI. Degradar si el navegador no soporta OffscreenCanvas.
- **E3D-007 (P2)** *Presupuesto de memoria + dispose estricto*. → Liberar geometrías/texturas/materiales al cambiar
  de nodo; detector de fugas en dev. Ya hay dispose SPA (E3D base), formalizarlo y medirlo.
- **E3D-008 (P2)** *WebGPU con fallback WebGL2*. → Renderer `WebGPURenderer` cuando exista; si no, WebGL2; si no,
  **fallback 2D** (plano SVG del almacén). Detección de capacidades.
- **E3D-009 (P2)** *Pipeline PBR + IBL*. → Materiales físicos (metal de racks, cartón de cajas, piso de concreto)
  con `MeshStandardMaterial` + environment map self-host; sombras suaves (CSM para áreas grandes).
- **E3D-010 (P2)** *Postprocesado opcional*. → SSAO (contacto/profundidad), bloom sutil en alertas, outline del
  objeto seleccionado; togglable y apagado en equipos lentos.
- **E3D-011 (P3)** *Carga progresiva/streaming de escena*. → Teselar el almacén en chunks espaciales y cargarlos
  por cercanía a la cámara (como tiles 3D) para almacenes de cientos de miles de ubicaciones.
- **E3D-012 (P1)** *Rendimiento en tablet/móvil*. → Perfil "ligero" (sin postproceso, menos sombras, LOD agresivo);
  medir fps y bajar calidad automáticamente (dynamic resolution).
- **E3D-013 (P2)** *Benchmark + presupuesto de fps*. → Página/escena de stress (N bins) y un umbral en CI
  (headless) que alerte si una regresión baja el fps.

## MÓDULO B — Gemelo digital del almacén (código `GW`)

- **GW-001 (P1)** *Realismo visual del almacén*. → Piso con marcas de pasillos, racks con postes/vigas reales (no
  cajas planas), señalética, muelles, oficinas, zona de picking/packing, cuarentena, devoluciones. Modelos glTF
  self-host.
- **GW-002 (P1)** *Estado en vivo coloreado*. → Capa de color por métrica: ocupación %, reservas activas, FEFO
  (vence pronto = ámbar/rojo), discrepancia de conteo, bins sobre capacidad (W-005), sin geometría, sin barcode.
  Selector de "modo de color" (como mapas temáticos). Datos del `WarehouseHealthReport` (Ola 1).
- **GW-002b (P1)** *Leyenda + escala de color accesible*. → Aplicar la skill `dataviz` (paletas validadas, dark/light)
  a la leyenda del 3D; daltonismo-safe.
- **GW-003 (P1)** *Multi-piso / mezzanine / altillos*. → Soporte de niveles Z con control de piso (mostrar/ocultar,
  explotar pisos). Hoy el layout es por bin; extender el read model con `level`.
- **GW-004 (P2)** *Tipos de rack*. → Selectivo, drive-in, push-back, cantilever, estantería ligera, bloque (piso).
  Geometría y reglas de capacidad por tipo.
- **GW-005 (P1)** *Cajas reales por bin (contenido)*. Ya existe `contents` por bin (OLA VI). → Mostrar cada SKU como
  caja con etiqueta (nombre + SKU, **nunca "bulto"**), cantidad y volumen ocupado; apilado realista.
- **GW-006 (P2)** *Animaciones de operación*. → Put-away (caja viaja a su bin), pick (caja sale), transferencia
  (W-004 bin→bin), conteo cíclico (resalta el bin). Alimentadas por eventos en vivo (ver RT).
- **GW-007 (P2)** *Avatares de operarios y montacargas*. → Posición de preparadores/montacargas en el piso (si hay
  telemetría indoor) o simulados por la cola de tareas; mapa de calor de tránsito/congestión de pasillos.
- **GW-008 (P2)** *Cámaras guardadas + tour*. → Vistas predefinidas (planta, isométrica, muelle, pasillo X) y un
  "tour" animado para presentaciones; deep-link a una vista.
- **GW-009 (P2)** *Recorrido en primera persona*. → Modo "caminar" (WASD/joystick táctil) por los pasillos; útil
  para onboarding y para ubicar un SKU físicamente.
- **GW-010 (P2)** *Mediciones y cortes*. → Regla (distancia entre bins), plano de corte (ver interior de un rack),
  cota de alturas; export de medidas.
- **GW-011 (P2)** *Anotaciones y tareas en la escena*. → Pin 3D en un bin con una nota/tarea (p. ej. "revisar
  discrepancia"); se sincroniza con la bandeja interna.
- **GW-012 (P1)** *Buscar y volar a*. Hoy hay locate-SKU por heatmap. → Buscador global (SKU, bin, lote, serie)
  que **vuela la cámara** al objeto y lo resalta; FEFO: resalta el lote que vence primero (W-003).
- **GW-013 (P2)** *Comparar en el tiempo (diff)*. → Dos instantes lado a lado o superpuestos (entró/salió) usando
  los snapshots (W-030). Complementa el time-travel ya existente.
- **GW-014 (P3)** *Simulación/"what-if"*. → Previsualizar un re-slotting o un nuevo layout antes de aplicarlo
  (usa `BuildWarehouseFromBlueprint`); medir recorrido de picking estimado.
- **GW-015 (P2)** *Editor de layout de nivel pro*. Hoy hay editor de geometría. → Snapping a grilla, duplicar
  rack/pasillo, alinear/distribuir, undo/redo, multi-selección, copiar-pegar zonas, plantillas por tipo de nodo.
- **GW-016 (P3)** *Import CAD/BIM*. → Ingestar planos IFC/DWG/glTF del almacén real para calzar el gemelo a la
  nave física.
- **GW-017 (P2)** *Minimapa + brújula + escala*. → Minimapa 2D del piso con la posición de cámara; brújula; barra
  de escala en metros (respetando el gotcha cm↔m).

## MÓDULO C — Estiba 3D del camión y empaque (código `TR`)

- **TR-001 (P1)** *Bin-packing 3D real*. → Algoritmo de empaque (Extreme Point / guillotine / skyline 3D) server o
  worker; hoy hay "sugerencias", formalizar con restricciones.
- **TR-002 (P1)** *Restricciones físicas*. → Peso total y por eje, centro de gravedad, apilabilidad (frágil arriba),
  orientación permitida, no-apilar, carga máxima por caja, altura libre.
- **TR-003 (P1)** *LIFO por secuencia de ruta*. → Cargar de modo que lo que se entrega primero quede accesible
  último adentro; integrar con el plan del día (paradas en orden).
- **TR-004 (P1)** *Multi-pedido / multi-destino*. → Colorear la carga por pedido/parada; validar que cada destino
  salga completo. Enlaza con multishipping.
- **TR-005 (P2)** *Catálogo de vehículos*. → Furgón, camión, tráiler, contenedor 20/40', moto, triciclo; dimensiones
  reales por tipo (del contexto fleet) y validación de volumen/peso **legal**.
- **TR-006 (P2)** *Guía de carga/descarga paso a paso*. → Animación numerada (pieza 1, 2, 3…) para el preparador;
  checklist que se tilda al escanear (loading scan).
- **TR-007 (P2)** *Paletizado*. → Agrupar cajas en pallets, pallets en el camión; mezcla de suelto y paletizado.
- **TR-008 (P2)** *Indicadores de la estiba*. → % de volumen usado, % de peso, piezas fuera, advertencias (CG
  desbalanceado). Gráfico junto al 3D (ver VIZ).
- **TR-009 (P3)** *Comparar planes de carga*. → Dos estrategias lado a lado (más volumen vs. mejor LIFO) y elegir.
- **TR-010 (P2)** *Export de hoja de estiba*. → PDF/imagen con el orden de carga por pieza para imprimir.

## MÓDULO D — Mapas geográficos 2D/vector (código `MP`)

- **MP-001 (P0)** *Migrar a MapLibre GL (vector tiles)*. Hoy Leaflet (raster). → **MapLibre GL JS** self-host con
  tiles vectoriales propios (pitch/bearing, zoom fluido, etiquetas nítidas, estilos dark/light). Mantener fallback
  Leaflet si WebGL no está.
- **MP-002 (P1)** *Edificios 3D (fill-extrusion)*. → Extruir edificios/nodos; nodos Dismac como volúmenes con color
  por estado (cobertura, carga).
- **MP-003 (P1)** *Flota en vivo con interpolación*. Hoy LiveFleetMap ancla al día de la última posición. →
  Movimiento suave (interpolar entre pings), rumbo del ícono, estela, cluster al alejar; replay histórico (scrubber).
- **MP-004 (P1)** *Rutas por calle animadas*. Ya hay OSRM. → Dibujar la geometría de ruta y animar el avance del
  vehículo; resaltar paradas, off-route (memoria offroute), reruteo en vivo.
- **MP-005 (P1)** *Capas temáticas conmutables*. → Densidad de pedidos (heatmap geográfico), zonas de cobertura,
  geocercas, tráfico, clima, SLA en riesgo; control de capas estilo GIS.
- **MP-006 (P2)** *Clustering + supercluster*. → Agrupar miles de pedidos/paradas por zoom sin matar el fps.
- **MP-007 (P2)** *Isócronas / áreas de servicio*. → "Qué llega en 30/60 min" desde un nodo (OSRM table/isochrone);
  pintar el polígono.
- **MP-008 (P2)** *Dibujo y edición de geocercas 3D*. → Extruir geocercas como prismas; editar vértices (ya hay
  Geoman en 2D), validar solape.
- **MP-009 (P2)** *Time-lapse del día*. → Reproducir la jornada (salidas, entregas, incidentes) como animación
  temporal.
- **MP-010 (P2)** *Mapa offline / caché de tiles*. → Service worker que cachee tiles para el admin y para zonas sin
  conexión (respetando CERO CDN: tiles propios).
- **MP-011 (P3)** *Densidad como extrusión (data-driven)*. → Columnas 3D por zona (pedidos, ingresos, fallidas);
  "ciudad de datos".

## MÓDULO E — Mapas 3D / ciudad / globo (código `CT`)

- **CT-001 (P2)** *deck.gl self-host sobre MapLibre*. → Capas de alto volumen (ScatterplotLayer, ArcLayer,
  HexagonLayer, TripsLayer) para millones de puntos con rendimiento GPU.
- **CT-002 (P2)** *Arcos origen→destino*. → Flujo de envíos entre ciudades/nodos como arcos animados (ArcLayer/TripsLayer).
- **CT-003 (P3)** *Terreno 3D + edificios reales*. → MapLibre terrain (DEM self-host) + 3D tiles; vista "dron" de la
  ruta sobre la ciudad real.
- **CT-004 (P3)** *Globo de operaciones*. → Globo (deck.gl GlobeView) con la red nacional/continental para la Torre
  de Control; útil si hay expansión multi-país.
- **CT-005 (P3)** *Vuelo cinematográfico de ruta*. → Cámara que sigue al vehículo en 3D sobre el mapa (modo
  presentación/kiosco).

## MÓDULO F — Gráficos y dashboards (dataviz) (código `VZ`)

- **VZ-001 (P0)** *Biblioteca de charts propia, self-host, accesible*. Hoy a mano. → Componente de charts (Vue/JS)
  **CERO CDN** construido con la skill `dataviz` (paleta validada, dark/light, foco teclado, ARIA, tooltips). Base
  para todos los dashboards. Alternativa: envolver una lib self-host (ECharts/uPlot) sin CDN.
- **VZ-002 (P1)** *Tipos núcleo*. → Línea, área, barra, barra apilada/100%, combinado, dona/pie (con moderación),
  sparkline, KPI tile con delta ▲/▼ (ya hay snapshots de KPI).
- **VZ-003 (P1)** *Tipos avanzados*. → Heatmap (hora×día de entregas), treemap (mix de SKU), funnel (pipeline de
  pedidos), waterfall (landed cost: FOB→CIF→tributos→landed, ¡enlaza con Importaciones!), gauge (ocupación),
  radar (desempeño de chofer), boxplot (tiempos de entrega), sankey (flujo de la red).
- **VZ-004 (P1)** *Interacción*. → Drill-down (click en barra → detalle), cross-filter entre charts del dashboard,
  brush/zoom temporal, leyenda interactiva (aislar serie), hover sincronizado.
- **VZ-005 (P1)** *Streaming en vivo*. → Charts que se actualizan por WebSocket (outbox/Soketi): backlog del outbox,
  colas, entregas del día, GPS agregada.
- **VZ-006 (P2)** *Export*. → PNG/SVG/CSV por chart; "copiar datos"; incrustar en reportes PDF (OLA V reports).
- **VZ-007 (P2)** *Mapas de calor temporales y cohortes*. → Retención/recurrencia de clientes, calendario-heatmap
  (GitHub-style) de actividad por día.
- **VZ-008 (P2)** *Small multiples*. → Rejilla de mini-charts por nodo/ciudad/chofer para comparar de un vistazo.
- **VZ-009 (P3)** *Gráficos 3D analíticos*. → Dispersión 3D (volumen×peso×margen), superficie (demanda por hora×zona);
  usar el motor E3D, no una lib aparte.
- **VZ-010 (P2)** *Dashboards componibles*. → El usuario arma su tablero (arrastrar widgets), guarda layouts por rol;
  "KPI pinning". Respeta gating por rol.
- **VZ-011 (P1)** *Accesibilidad y performance de datos*. → Series grandes con decimation/canvas; tabla accesible
  equivalente a cada chart (lectores de pantalla); respeta `prefers-reduced-motion`.

## MÓDULO G — Red logística como grafo (código `NET`)

- **NET-001 (P2)** *Grafo de la red*. → Nodos (CD, tiendas, hubs de carrier) y aristas (rutas/traspasos) como grafo
  interactivo (force-directed, self-host); grosor = volumen, color = SLA.
- **NET-002 (P3)** *Grafo 3D navegable*. → El mismo grafo en 3D (E3D) para redes grandes; filtros por corredor.
- **NET-003 (P2)** *Diagrama de flujo de estados*. → Visualizar la máquina de estados del tracking y de aduanas
  (Ola 2) con conteos vivos por estado (dónde se atasca el flujo).

## MÓDULO H — Tiempo real y datos para 3D (código `RT`/`DX`)

- **RT-001 (P1)** *Push de estado al 3D*. → Soketi (ya en uso) empuja cambios de bin/stock/picking/GPS; el gemelo y
  los mapas se actualizan sin recargar (animaciones GW-006, flota MP-003). Canales por dimensión (memoria
  realtime-sockets-architecture).
- **RT-002 (P1)** *Read models espaciales optimizados*. → Endpoint de "escena" que ya entrega lo mínimo (posición,
  color, label) paginado/teselado; evita N+1 (usar el caché de layout W-068 y snapshots W-030).
- **DX-001 (P2)** *Teselado espacial server-side*. → Dividir la escena por región y servir por chunk (habilita
  E3D-011 streaming).
- **DX-002 (P2)** *Export glTF del gemelo*. → Generar un glTF del estado actual para compartir/offline/VR.
- **DX-003 (P2)** *Contrato OpenAPI de las escenas*. → Documentar los endpoints de layout/escena/packing en
  `openapi/v1.yaml` (hoy los read models 3D NO están en el spec a propósito; revisar si conviene exponerlos como
  contrato estable).
- **DX-003b (P2)** *Presupuesto de payload*. → Medir y acotar el tamaño del JSON de escena; comprimir (gzip/br) y
  usar formatos binarios (typed arrays) para posiciones/colores.

## MÓDULO I — Inmersión: AR / VR / WebXR (código `XR`)

- **XR-001 (P3)** *Walk-through VR del almacén*. → WebXR (`navigator.xr`) para recorrer el gemelo con headset;
  reusa E3D. Fallback a FPS en pantalla (GW-009).
- **XR-002 (P3)** *AR en tablet*. → Apuntar la cámara a un rack y superponer datos (ocupación, SKU, tareas); útil en
  piso. WebXR AR / model-viewer self-host.
- **XR-003 (P3)** *Picking guiado AR*. → Flechas AR hacia el bin del próximo pick; integra con la worklist.
- **XR-004 (P3)** *Smart glasses*. → Explorar manos-libres para preparadores (fase lejana).

## MÓDULO J — IA / generativo aplicado a la visual (código `AI`)

- **AI-001 (P3)** *Auto-slotting visualizado*. → Sugerir ubicación óptima por rotación/ABC y mostrar el "antes/después"
  en 3D; aplicar con un clic (BuildWarehouseFromBlueprint).
- **AI-002 (P3)** *Detección de anomalías resaltada*. → Resaltar en el 3D/mapa lo inusual (bin con merma, zona con
  fallidas altas, desvío de ruta) con explicación en lenguaje natural.
- **AI-003 (P3)** *Gemelo predictivo / simulación*. → Simular congestión de pasillos, cuellos de botella de muelle,
  tiempos de picking ante un pico de demanda.
- **AI-004 (P3)** *Narración/tour automático*. → "Explicá este almacén/este día": la IA genera un recorrido guiado
  con los puntos de atención.

## MÓDULO K — Exportación, compartir y embed (código `EX`)

- **EX-001 (P2)** *Captura e impresión*. → Screenshot del 3D/mapa a PNG; incluirlo en reportes PDF (OLA V).
- **EX-002 (P3)** *Grabación de video/GIF*. → Grabar un tour o un time-lapse para presentaciones.
- **EX-003 (P2)** *Embed público seguro*. → Iframe del gemelo/mapa sin PII (como `/track/embed/{ref}` del tracking),
  para compartir una vista con un cliente/seller.
- **EX-004 (P2)** *Deep-links a vistas*. → URL que reproduce nodo + cámara + capa + instante (comparte un estado
  exacto).

## MÓDULO L — Calidad, accesibilidad y fallback (código `QA`)

- **QA-001 (P1)** *Fallback sin WebGL*. → Si no hay WebGL/baja gama: plano 2D SVG del almacén y tabla; nunca pantalla
  en blanco.
- **QA-002 (P1)** *Accesibilidad*. → Navegación por teclado del 3D (tab entre bins, enter = seleccionar), lectores de
  pantalla con descripción textual de la escena, `prefers-reduced-motion`, foco visible.
- **QA-003 (P2)** *Tests de render headless*. → Smoke de que la página 3D monta y pinta (ya hay `*RenderTest` de
  Filament); añadir snapshot del canvas en CI (WebGL headless / mock).
- **QA-004 (P2)** *Regresión visual*. → Comparar screenshots clave entre versiones (percy-like self-host).
- **QA-005 (P1)** *Cumplimiento CERO CDN*. → Test que falla si un asset 3D/mapa/chart apunta fuera de `asset()`
  (Three, tiles, fuentes, workers, DEM). Extiende la regla ya existente.
- **QA-006 (P2)** *i18n de toda etiqueta visible*. → Toda string de los visores por `__()` (EN→ES es.json), incluidas
  leyendas y tooltips.
- **QA-007 (P2)** *Telemetría de uso/perf*. → Medir fps real, tiempos de carga de escena y errores WebGL en campo
  (sin PII) para priorizar.

---

## Plan por olas (sugerido)

- **Ola 0 — Fundaciones (P0)**: E3D-001 (núcleo reutilizable), E3D-002 (instancing), MP-001 (MapLibre),
  VZ-001 (lib de charts). Desbloquean todo lo demás.
- **Ola 1 — Alto impacto operativo (P1)**: GW-002/002b/012 (estado vivo + buscar y volar), TR-001/002/003/004
  (packing real + restricciones + LIFO + multi-destino), MP-002/003/004/005 (edificios, flota suave, rutas, capas),
  VZ-002/003/004/005/011 (charts núcleo+avanzados+interacción+vivo+accesible), RT-001/002, QA-001/002/005,
  E3D-003/004/005/012.
- **Ola 2 — Profundidad (P2)**: GW-001/003/004/005/006/008/010/011/013/015/017, TR-005/006/007/008/010,
  MP-006/007/008/009/010, CT-001/002, VZ-006/007/008/010, NET-001/003, DX-001/002/003/003b, EX-001/003/004,
  QA-003/004/006/007, E3D-006/007/008/009/010/013.
- **Ola 3 — "Wow"/exploratorio (P3)**: GW-002 avanzadas, GW-007/009/014/016, TR-009, MP-011, CT-003/004/005,
  VZ-009, NET-002, XR-001..004, AI-001..004, EX-002, E3D-011.

## Decisiones a confirmar con el dueño

1. **MapLibre GL vs seguir en Leaflet**: MapLibre habilita 3D/vector pero exige servir tiles vectoriales propios
   (pipeline de tiles self-host). ¿Montamos ese pipeline (CERO CDN) o quedamos en raster por ahora?
2. **Librería de charts**: construir propia (máximo control, CERO CDN, alineada a la skill `dataviz`) vs envolver
   una self-host (ECharts/uPlot). Recomiendo **envolver uPlot/ECharts self-host** para series grandes y construir
   los KPI tiles/sparklines a mano.
3. **deck.gl / WebGPU / WebXR**: son saltos grandes; confirmar apetito antes de Ola 3.
4. **Exponer los read models 3D en OpenAPI** (DX-003): hoy quedan fuera a propósito; definir si se vuelven contrato.
5. **Alcance de datos indoor** (GW-007 avatares/congestión): requiere telemetría de piso o inferencia de la cola de
   tareas; confirmar fuente.

## Notas de implementación (no negociables del repo)

- **CERO CDN**: todo asset (Three, OrbitControls, tiles, DEM, fuentes, workers, charts) servido por `asset()`
  self-host; hay regla y debe cubrir lo nuevo (QA-005).
- **CQRS**: toda lectura 3D/mapa/chart por `QueryBus`/read models; cachear la **forma primitiva** (array), nunca el
  objeto de dominio (ya se hace en W-068).
- **Admin en inglés** vía `__()` (es.json EN→ES); **sin UUID visible**; productos **nombre + SKU**, nunca "bulto".
- **Unidades**: respetar cm (catálogo/vehículo) ↔ m (almacén) en toda conversión (gotcha conocido).
- **Octane-safe**: sin estáticas que fuguen entre requests en el backend de escenas.
- **A escala**: teselado, instancing, LOD y streaming pensados para millones de registros y almacenes enormes.
