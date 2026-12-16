# Roadmap — Rediseño del admin, Fase 2 (completar y profundizar)

> **ESTADO (2026-12-16): las 7 olas (6–12) están IMPLEMENTADAS e integradas.** Construidas por agentes en
> territorios disjuntos; el coordinador integró los archivos compartidos (`theme.css`, `lang/es.json` → 3311
> claves, `AdminPanelProvider`). Verificación estática del coordinador: archivos nuevos presentes y
> referencias cruzadas consistentes (includes, namespaces, render hooks, sorts de hubs en banda `-14..-11`).
> Los gates completos (Pint, PHPStan nivel 8, Pest) y el `npm run build` del tema/app los corre el dueño; la
> verificación en dispositivo real y la medición (Ola 12) son post-deploy en staging. Resumen de lo construido:
>
> - **Ola 6 — Mobile real:** `visibleFrom('md'|'lg')` en columnas secundarias de 8 recursos de alto tráfico
>   (shipments, tracking, execution, planning, network, fleet×2, carriers); CSS mobile en `theme.css` (barra de
>   acciones pegajosa, afordancia de scroll horizontal, tap targets ≥44px).
> - **Ola 7 — Señal viva:** `app/Filament/Support/PendingWorkCounts.php` (conteos cacheados 60s, int primitivo,
>   tolerante a 0) reusando fuentes existentes; home por rol + urgencia en `SimpleStart`; badges en Dispatch e
>   Inbound. Tests: PendingWorkCountsTest, HomeByRoleTest.
> - **Ola 8 — Un solo sistema:** tokens `--ds-*` únicos en `theme.css`; los `--ck-*` del cockpit remapeados a
>   `var(--ds-*)` SIN cambiar apariencia (198 reglas intactas); página interna Guía de estilo (solo admin).
> - **Ola 9 — Hubs 2.0:** `navigationSort` normalizado (hubs lideran su grupo, banda `-14..-11`), íconos únicos
>   (arregló colisión truck Dispatch↔Fleet); recientes/fijados client-side (localStorage) en la home.
> - **Ola 10 — Buscar + primer uso:** FAB de búsqueda mobile que reusa el ⌘K; palette ampliado con ACCIONES
>   (`PaletteActions`); coach de primer uso descartable (localStorage). 2 render hooks `BODY_END`.
> - **Ola 11 — App de clientes:** kit Vue `resources/js/Components/distrack/` (TaskCard/SectionHub/EmptyState/
>   AppShell) aplicado a Home/Driver.Today/Track.Show (solo presentación, props/rutas intactas); guía de
>   principios para Flutter en `docs/distrack-ease-principles-mobile.md`.
> - **Ola 12 — Medir:** `docs/admin-redesign-measurement.md` (10 métricas antes/después, captura por rol en
>   staging, checklist por ola, registro de iteraciones).


> **De dónde venimos.** La **Fase 1** (`roadmap-admin-facil-mobile-dic15.md`, olas 0–5) está cerrada y verde:
> kit DisTrack (task-card / section-hub / empty-state), navegación **de 70 → 22 ítems** con 11 hubs de sección,
> nodos diferenciados por tipo, barra inferior mobile, estados vacíos, a11y y badges automáticos. Esta Fase 2
> **termina lo que quedó a medias** (mobile real, señal viva real) y **profundiza** la misma mentalidad:
> un solo sistema de diseño, hubs 2.0, buscar en todos lados y, por fin, extender la facilidad a la app de
> clientes. Todo sigue siendo capa de Presentación salvo donde se indique; cero cambios de dominio.
> Entrega por entornos (dev → staging para mirarlo en un teléfono real → producción).

Fecha: 2026-12-16 · Superficie: panel admin DisTrack (Filament) + base para la app de clientes (Vue `/app`).

---

## Diagnóstico de lo que quedó pendiente (medido en el código)

| Hueco | Evidencia | Ola que lo cierra |
|---|---|---|
| Tablas densas se desbordan en mobile | **0 recursos** con tratamiento de tarjeta/responsive (`contentGrid`); Filament hace scroll horizontal por defecto | Ola 6 |
| Los badges "en vivo" solo aparecen donde el recurso ya traía `getNavigationBadge` (pocos) | La home y la mayoría de hubs no muestran conteos de trabajo pendiente | Ola 7 |
| Conviven **dos sistemas de estilo** | `distrack/*` (Tailwind) + `ck-*` (198 usos, scoped a `.distrack-cockpit`) | Ola 8 |
| Orden/íconos de hubs inconsistentes en el menú | Sorts dispares entre hubs (2/6/7 vs −10 vs 10) | Ola 9 |
| No hay "recientes/fijados" ni búsqueda en mobile | ⌘K es solo desktop/oficina; sin onboarding de primer uso | Ola 10 |
| La facilidad vive solo en el admin | La app de clientes (Vue `/app`) y la Flutter no tienen el kit ni la IA por tarea | Ola 11 |
| No hay medición del antes/después | El roadmap 1 definió métricas que nunca se tomaron | Ola 12 |

---

## Ola 6 — Mobile de verdad (tablas que se leen en el teléfono)

Terminar la Ola 2: la barra inferior ya está; falta que el **contenido** sea usable en 390px.

- **Tablas → tarjetas apiladas en `< md`**: en los listados más usados (envíos, pedidos, última milla,
  directorios, los hubs con tabla), en mobile cada fila se vuelve una tarjeta con sus 3–4 datos clave + la
  acción primaria, en vez de una tabla con scroll horizontal. Patrón reusable (un layout de columna mobile de
  Filament o un wrapper del kit) aplicado por lotes.
- **Barras de acción pegajosas** abajo en formularios/vistas largas (guardar/entregar siempre al alcance del pulgar).
- **3D y mapas**: `Warehouse3DTwin` / `Truck3DLoad` / `LiveFleetMap` muestran en mobile una vista simplificada o
  "mejor en pantalla grande" con el dato esencial, sin romper (regla: el visor nunca bloquea).
- **Verificación en dispositivo real** tras desplegar a staging: recorrido de las 10 pantallas más usadas en un
  teléfono, captura antes/después.

**Aceptación:** en viewport 390px, las 10 pantallas núcleo sin scroll horizontal, objetivos ≥44px, acción
primaria siempre alcanzable. (La compilación del tema ocurre en el deploy, como siempre en este repo.)

## Ola 7 — Señal viva real (que la home te diga dónde hay trabajo)

Terminar la Ola 4 con conteos reales, baratos y correctos.

- **Conteos de pendientes por tarea**, calculados con lecturas cacheadas (Valkey, TTL corto, forma primitiva —
  nunca el objeto de dominio): "Despachar · 12 listos", "Recibir · 3 llegando", "Requiere atención · 2".
  Fuente: ReadModels/scopes existentes de cada frente; un `PendingWorkCounts` por área que la task-card consume
  vía el badge que ya soporta el kit.
- **Orden por urgencia** opcional en la home (lo que exige acción hoy primero, en vez del orden fijo del flujo).
- **Home por rol**: el supervisor de tienda entra viendo "Recibir / Mostrador"; el de flota, "Mapa / Checklist";
  el admin, todo. Sale del rol, sin configurar nada (preset de tarjetas por rol sobre el gating que ya existe).

**Aceptación:** los badges coinciden con el estado real (contrastar contra los cockpits) y no pesan en la carga
(lecturas cacheadas); cada rol ve una home ordenada por lo suyo.

## Ola 8 — Un solo sistema de diseño (consolidar `ck-*` + `distrack`)

Hoy el kit nuevo (Tailwind) y el viejo del cockpit (`ck-*`, 198 usos) coexisten. Unificar para que todo el admin
se vea como un sistema.

- **Tokens compartidos**: color, radios, sombras, tipografía y espaciados como variables CSS únicas que ambos
  consuman (ya hay `--ck-*`; exponerlas al kit `distrack` o migrar el kit a ellas).
- **Componentes canónicos**: una sola tarjeta, un solo encabezado, un solo estado vacío (deprecar el duplicado).
- **Claro/oscuro consistente**: revisar que el kit nuevo (hoy con utilidades `dark:`) y el cockpit (tema Noche)
  den el mismo resultado en ambos modos.
- **Guía de estilo viva**: una página interna (solo admin) que muestre los componentes y tokens, como referencia.

**Aceptación:** una sola fuente de tokens; ningún componente duplicado entre `ck-*` y `distrack`; claro/oscuro
coherentes en hubs, cockpits y formularios.

## Ola 9 — Hubs 2.0 (que el menú se vea impecable)

- **Orden normalizado**: cada grupo del menú lista primero su(s) hub(s), luego los cockpits top. Sorts coherentes.
- **Iconografía consistente** por hub (del catálogo semántico; un ícono por concepto).
- **Badge de hub**: el ícono del hub en el menú suma el trabajo pendiente de sus tarjetas (reusa la Ola 7).
- **Recientes y fijados** arriba del sidebar y en la home: cada quien arma su acceso rápido.
- **Subtítulo/estado por hub**: una línea que resuma "qué pasa acá hoy" (ej. "3 rutas en curso").

**Aceptación:** menú con hubs liderando cada grupo, íconos consistentes, y accesos "recientes/fijados" por usuario.

## Ola 10 — Buscar en todos lados + primer uso

- **Búsqueda en mobile**: equivalente al ⌘K (que hoy es desktop/oficina) con un botón de búsqueda en el header
  mobile, para saltar a cualquier entidad sin el menú.
- **⌘K ampliado**: además de entidades, que ofrezca **acciones** ("nuevo envío", "abrir caja", "ir a Recibir").
- **Onboarding de primer uso**: la primera vez, un coach breve sobre la home, la barra inferior y ⌘K; descartable
  y no intrusivo.

**Aceptación:** desde el teléfono se llega a cualquier entidad en ≤2 toques; el primer login muestra la guía una vez.

## Ola 11 — Extender la facilidad a la app de clientes (Vue `/app`)

La mentalidad "¿qué querés hacer?" hoy vive solo en el admin. Llevarla a la **app web de clientes** (Vue + Inertia).

- **Kit equivalente en Vue**: task-card / section-hub / empty-state como componentes Vue, con los mismos tokens
  (Ola 8), para que admin y app se sientan la misma marca.
- **Home por tarea** del cliente/operador en `/app` (seguir pedido, agendar, ver entregas), no un menú plano.
- **Mobile-first nativo** en `/app` (la app ya es responsiva; aplicar barra inferior y tarjetas).
- **Guía para la app Flutter**: documento de principios (los 8 del roadmap 1) + tokens, para que el equipo móvil
  los adopte. (La Flutter es un track aparte; acá solo la guía, no el código.)

**Aceptación:** `/app` usa el kit y la IA por tarea; un documento de principios + tokens listo para Flutter.

## Ola 12 — Desplegar, medir e iterar

Cerrar el loop con datos, no impresiones.

- **Desplegar** Fase 1 + cada ola de Fase 2 por entornos y mirar en staging en un teléfono real.
- **Tomar las métricas** que definió el roadmap 1: ítems visibles por rol, clics a las 5 tareas top, pantallas
  sin scroll horizontal en 390px, cobertura de encabezado humano + estado vacío, pasada de accesibilidad AA.
- **Iterar** sobre lo que los números (y el uso real) muestren: reordenar hubs, ajustar badges, pulir mobile.

**Aceptación:** tablero/registro con el antes/después de cada métrica y una lista corta de ajustes priorizados.

---

## Secuencia sugerida

```
Ola 6 (mobile real) ─┐
Ola 7 (señal viva) ──┼─▶ Ola 9 (hubs 2.0) ─▶ Ola 10 (buscar + onboarding) ─▶ Ola 11 (app clientes) ─▶ Ola 12 (medir)
Ola 8 (un sistema) ──┘
```

- **Olas 6, 7 y 8 son independientes** entre sí y de alto impacto visible: se pueden paralelizar (territorios
  disjuntos, como en Fase 1 — un agente por área, el coordinador integra `AdminPanelProvider`/`es.json`/`theme`).
- **Ola 9** se apoya en 7 (badges) y 8 (tokens/íconos); va después.
- **Olas 10–12** son el pulido final y la medición; incrementales.
- Cada ola se despliega sola; nada se corta de una.

## Qué NO cambia (para bajar el riesgo)

- **Cero dominio** salvo la Ola 7, que **lee** conteos existentes (sin comandos/eventos/migraciones nuevos).
- **Marca y CERO CDN intactos**; tokens y fuentes self-host.
- **Permisos** siguen saliendo de `canAccess()`; la home por rol es solo presentación.
- **La suite completa** la corre el dueño; el coordinador entrega gates acotados verdes (pint/phpstan + tests del
  feature) por ola.
