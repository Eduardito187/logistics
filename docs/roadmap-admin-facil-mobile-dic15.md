# Roadmap — "Facilidad y sencillez" en todo el admin (navegación + mobile)

> **Objetivo del dueño:** llevar la mentalidad de la home «¿Qué querés hacer hoy?» (tarjetas de tarea,
> lenguaje llano, pocos objetivos grandes, filtrado por rol) a **todo el panel**. El menú de navegación hoy
> se siente denso y poco intuitivo, y en mobile se ve mal. Este roadmap lo corrige por olas, cada una
> desplegable por sí sola (dev → staging → producción), sin rehacer el dominio: es 100% capa de Presentación.

Fecha: 2026-12-15 · Superficie: **panel admin DisTrack** (Filament). La app de clientes (Vue/Inertia `/app`)
y la app Flutter son superficies aparte — ver §8 "Extensión".

---

## 1. Diagnóstico (por qué el menú se siente mal)

Medido sobre el código real (`AdminPanelProvider`, `app/Filament`, `packages/*/Presentation/Filament`):

| Síntoma | Causa concreta | Dónde |
|---|---|---|
| Pared de enlaces | **123 candidatos** de menú (83 Resources + 40 Pages); 49 ocultos ⇒ **~74 visibles** en 5 grupos | `AdminPanelProvider::navigationGroups()` |
| "No sé dónde está X" | 4 de los 5 grupos arrancan colapsados ⇒ hay que adivinar y abrir para buscar | `->collapsed()` |
| Mismo muro para todos | El admin ve los 74; un rol de campo ve menos, pero la **estructura** es la misma lista plana | discovery plano |
| La home es una isla | `SimpleStart` es tarea-primero, pero al segundo clic caés en CRUD denso | `SimpleStart.php` vs. Resources |
| Mobile "del asco" | El sidebar colapsa a un cajón con 74 ítems; tablas y cockpits densos se desbordan; 3D/mapas no son táctiles | tema + vistas de cockpit |
| Inconsistencia | 3 pantallas son asistentes guiados (Dispatch/Plan/Receive); las otras ~70 son CRUD crudo | `*Guide` vs. Resources |

**Idea rectora:** el menú no debería ser *la lista de todo lo que existe*, sino *las pocas cosas que querés
hacer ahora*. La jerarquía pasa a 3 niveles: **Tarea → Flujo/Sección → Entidad**, nunca 5 grupos de 74.

---

## 2. Principios de diseño (la "mentalidad", hecha regla)

1. **Tarea antes que entidad.** El primer nivel es un verbo ("Despachar", "Recibir", "Planificar"), no una
   tabla. La entidad aparece recién cuando hace falta.
2. **Pocas opciones por pantalla.** Máx. ~8 destinos a la vista; el resto, "tucado" en su sección (hub).
3. **Lenguaje llano, cero jerga.** "¿Cómo vamos?" en vez de "KPI Dashboard". Catálogo de términos revisado.
4. **Un camino principal por pantalla.** Una acción primaria clara (acentuada en rojo de marca); lo avanzado,
   detrás de "Opciones avanzadas".
5. **Se filtra solo por rol.** Cada destino se muestra solo si `canAccess()` pasa (ya probado en `SimpleStart`).
   Nunca configurar menús a mano por rol.
6. **Mobile es ciudadano de primera.** Nada que requiera un cajón con 74 ítems; en el teléfono manda una barra
   inferior de tareas y tarjetas apiladas, no tablas desbordadas.
7. **Nunca una pantalla muerta.** Todo estado vacío trae su próximo paso. Todo callejón, su salida (⌘K/menú).
8. **Marca y CERO CDN se respetan.** Barlow self-host, rojo `#E30613`, tema Noche; nada de assets externos.

Cada ola valida contra estos 8 principios como checklist de aceptación.

---

> **Estado (2026-12-15): las 6 olas (0–5) implementadas y verdes en estático** (Pint PASS 93 archivos +
> PHPStan 8 [OK] sobre 88 de producción; es.json 3243 claves). La navegación bajó de **70 a 22 ítems visibles**
> (11 hubs de sección + ~50 recursos tucados sin huérfanos). Ola 4: las task-cards de los hubs muestran
> automáticamente el badge de pendientes que el recurso destino ya publica (`getNavigationBadge`).
> **Verificado: 23 tests del feature + 137 del package network = 160 verdes (681 aserciones).** La suite
> completa la corre el dueño; el build del tema se compila en el deploy. Detalle en memoria
> `admin-ease-mobile-roadmap-dic15`.

## Ola 0 — Kit de diseño de navegación (fundaciones) ✅ IMPLEMENTADA

Sin esto, cada ola reinventa botones. Primero se extrae el patrón bueno a componentes reusables.

- **`<x-distrack.task-card>`**: la tarjeta de tarea de `simple-start.blade.php` convertida en componente Blade
  (label, descripción, ícono, tono, url, badge opcional). Un solo lugar define el look (radios, foco, touch).
- **`<x-distrack.section-hub>`**: layout de "landing de sección" = saludo corto + grilla de task-cards. Es la
  home, generalizada para cualquier sección.
- **`<x-distrack.empty-state>`**: vacío con ícono + frase llana + botón de acción primaria.
- **Catálogo de lenguaje llano**: barrido de TODOS los labels de nav y títulos de Resource/Page a verbos
  claros; se asienta en `lang/es.json` (EN→ES, add-only). Entregable: tabla "técnico → llano".
- **Tokens táctiles**: tamaños mínimos de objetivo (44×44), tipografías y espaciados responsive fijados en
  `theme.css` para que todo el panel los herede.

**Aceptación:** los 3 asistentes y la home se re-expresan con los componentes nuevos sin cambio visual (prueba
de que el kit cubre el caso real). Gates: Pint + PHPStan 8 + render tests de las páginas tocadas.

---

## Ola 1 — El menú, reinventado (de 74 ítems a ~8 secciones)

El corazón del pedido. Se reemplaza la lista plana por un modelo de **dos niveles**:

- **Nivel 1 — Sidebar corto:** las **~8 áreas de tarea** (las mismas de la home): Despachar · Planificar ·
  Recibir · Mapa en vivo · Pedidos · Clientes · Almacén · Números · Configuración. Cada una es un grupo con
  **una lista corta curada** (los 5-7 destinos más usados), no su catálogo entero.
- **Nivel 2 — Hub de sección:** cada área abre un **landing** (`<x-distrack.section-hub>`) con task-cards hacia
  todo lo de esa área. La cola larga (los 49 ya ocultos + el resto de CRUD) vive acá, no en el menú global.
- **Atajos vivos:** "Recientes" y "Fijados" arriba del sidebar, para que cada quien arme su acceso rápido.
- **Regla de oro:** si un Resource no es una de las 5-7 tareas top de su área, `shouldRegisterNavigation()`
  = false y se alcanza por su hub o por ⌘K. El menú deja de crecer con cada tabla nueva.

**Entregable paralelizable por área** (un agente por sección, territorios disjuntos; el coordinador integra
`AdminPanelProvider`, `es.json` y los hubs). **Aceptación:** el sidebar nunca pasa de ~8 grupos ni de ~40
ítems totales visibles para un admin; cada área tiene su hub; cero destinos huérfanos (todo llega por menu,
hub o ⌘K). Validar con un test que recorra el nav y cuente ítems por rol.

---

### Caso guía — Nodos diferenciados por tipo (no "todo junto")

Ejemplo concreto del pedido del dueño y de toda la mentalidad: hoy la red muestra **todos los nodos en una
lista plana**, mezclando centros de distribución, tiendas y puntos de recojo (entre otros), con el badge de
tipo del **mismo color** → no se distinguen de un vistazo. **El dato ya está bien**: el dominio distingue 8
tipos en `NodeType` (`distribution_center`, `store`, `pickup_point`, `central_warehouse`, `carrier_hub`,
`bonded_warehouse`, `regional_warehouse`, `agency`) y `NodeResource` ya trae badge + `SelectFilter` por tipo.
El problema es **solo de presentación**: no hay diferenciador visual ni accesos separados. Arreglo (sin tocar
dominio ni migraciones):

1. **Color + ícono por tipo de nodo** en el badge (CD, tienda, punto de recojo… cada uno su color y su ícono
   semántico), para distinguirlos de un vistazo en cualquier lista. Un solo mapa `tipo → color/ícono` reusado
   en tabla, infolist y mapas. *(Ola 3 — claridad por pantalla.)*
2. **Directorio segmentado por tipo**: pestañas/filtros arriba de la tabla — "Todos · Centros de distribución ·
   Tiendas · Puntos de recojo · Almacenes · Hubs" — para no ver 8 tipos revueltos. Agrupación por `type`
   opcional dentro de "Todos". *(Ola 1/3.)*
3. **En la navegación por tarea**, la sección "La red" ofrece los tipos como **task-cards separadas** (entrás
   directo a "Tiendas" o "Centros de distribución", no a un cajón genérico "Nodos"). Cada una es el mismo
   `NodeResource` prefiltrado por tipo. *(Ola 1 — hub de sección.)*

**Aceptación:** en cualquier pantalla donde aparezca un nodo, su tipo se lee de un vistazo (color + ícono); el
directorio arranca separable por tipo; desde la home/menú se llega directo a "Tiendas", "Centros de
distribución" y "Puntos de recojo" sin filtrar a mano. Mismo criterio reutilizable para los demás tipos.

## Ola 2 — Mobile-first (que el teléfono deje de verse mal)

- **Barra inferior de tareas en mobile:** las 4-5 tareas núcleo (Despachar · Recibir · Mapa · Pedidos · Más)
  como *bottom tab bar* fija, en lugar del cajón hamburguesa. "Más" abre el grid de la home.
- **Auditoría responsive de cada cockpit y tabla:** en `< md` las tablas densas pasan a **tarjetas apiladas**
  (una fila = una tarjeta con sus 3-4 datos clave + acción), barras de acción pegajosas abajo, inputs y botones
  a tamaño táctil. Lista de pantallas a tratar: Torre de Control, cockpits por frente, pipelines, directorios.
- **Asistentes como entrada mobile por defecto:** Dispatch/Plan/Receive ya son "una decisión por pantalla" →
  son la cara mobile natural de esas tareas; la home los prioriza en pantallas chicas.
- **3D y mapas en mobile:** `Warehouse3DTwin`/`Truck3DLoad`/`LiveFleetMap` degradan a una vista simplificada o
  a "mejor en pantalla grande" con el dato esencial, sin romper (respeta la regla "el visor nunca bloquea").

**Entregable:** barrido vista por vista con breakpoints reales. **Aceptación:** prueba en viewport 390px
(teléfono) de las 10 pantallas más usadas: sin scroll horizontal, objetivos ≥44px, acción primaria siempre
alcanzable con el pulgar. Captura de cada una antes/después.

---

## Ola 3 — Lenguaje llano y "mostrar de a poco" en cada pantalla

Llevar los principios 3-4-7 **adentro** de cada Resource, no solo al menú.

- **Encabezado humano por pantalla:** título llano + una línea "qué es esto / qué podés hacer acá".
- **Progressive disclosure:** los campos avanzados (técnicos, integraciones) se esconden detrás de un
  "Opciones avanzadas" plegado; el formulario arranca con lo mínimo imprescindible.
- **Una acción primaria clara** por pantalla (el resto, secundarias). Rojo de marca solo para la principal.
- **Estados vacíos con próximo paso** en todo listado (componente de la Ola 0).
- **Confirmaciones en lenguaje llano** (nada de "¿Ejecutar operación destructiva?").

**Entregable por lotes de Resources** (por área, en paralelo). **Aceptación:** muestreo de 1 pantalla por área
revisada contra el checklist de 8 principios.

---

## Ola 4 — Señal en vivo y home por rol (que te diga dónde hay trabajo)

- **Badges de trabajo pendiente** en las task-cards y en el nav: "Despachar · 12 listos", "Recibir · 3
  llegando", "Alertas · 2". Lecturas baratas (ReadModels existentes / conteos cacheados), no cálculos en vivo.
- **Orden por urgencia** opcional en la home: lo que requiere acción hoy primero, en vez del orden fijo del flujo.
- **Presets de home por rol:** el supervisor de tienda entra viendo "Recibir / Mostrador"; el de flota, "Mapa /
  Checklist"; el admin, todo. Sale del rol, sin configurar nada.

**Aceptación:** los badges reflejan el estado real (comparar contra los cockpits) y no pesan en el tiempo de
carga (lecturas cacheadas con TTL corto, forma primitiva, nunca el objeto de dominio).

---

## Ola 5 — Pulido, accesibilidad y el "escape" para expertos

- **Accesibilidad WCAG AA:** contraste, foco visible, navegación por teclado, `aria-*` en los controles
  custom (ya se arrastran reglas de los gates — ver skill `ci-quality-gates`).
- **Íconos consistentes** del catálogo semántico (un ícono por concepto, en todo el panel).
- **⌘K como salida de poder:** el command palette ya existe (solo oficina) — se afina como el atajo para quien
  ya sabe qué quiere y no necesita el menú. En mobile, un botón de búsqueda equivalente.
- **Onboarding mínimo:** la primera vez, un tooltip/coach breve sobre la home y la barra inferior.

**Aceptación:** pasada de accesibilidad automatizada + manual sobre las pantallas núcleo; ⌘K llega a cualquier
entidad en ≤2 teclas.

---

## 7. Secuencia y dependencias

```
Ola 0 (kit) ──▶ Ola 1 (menú) ──▶ Ola 2 (mobile) ──▶ Ola 3 (pantallas) ──▶ Ola 4 (señal) ──▶ Ola 5 (pulido)
     │               │                                     
     └── habilita todas las demás (componentes compartidos)
```

- **Ola 0 es bloqueante**: define los componentes que todas usan. Va sola primero.
- **Olas 1 y 2** pueden solaparse parcialmente (el menú y el mobile tocan el mismo chrome del panel), pero
  conviene cerrar 1 antes de 2 para no mover el blanco.
- **Olas 3-4-5** son incrementales por área y se pueden desplegar de a pedazos sin esperar a terminar todo.
- Cada ola se puede paralelizar por **área de tarea** (territorios disjuntos de Resources), con el coordinador
  como dueño único de `AdminPanelProvider`, `lang/es.json`, `theme.css` y los hubs compartidos.
- **Entrega por entornos:** cada ola se prueba en dev, se promueve a staging para que la mires en un teléfono
  real, y recién ahí a producción. Nada se corta de una.

## 8. Extensión más allá del admin (opcional, fuera del núcleo del pedido)

Los mismos 8 principios aplican a la **app de clientes Vue/Inertia (`/app`)** y, como guía de UX, a la **app
Flutter**. Son superficies con su propio stack, así que serían tracks aparte (no están en el alcance de las
olas 0-5, que son del panel Filament). Se puede abrir un roadmap hermano cuando se quiera.

## 9. Qué NO cambia (para bajar el riesgo)

- **Cero dominio.** Todo es Presentación: vistas, componentes Blade, el provider del panel, `es.json`, tema.
  Ningún agregado, comando, evento ni migración.
- **Marca y CERO CDN intactos.** Barlow self-host, rojo `#E30613`, tema Noche, assets del kit DisTrack.
- **Permisos intactos.** El filtrado por rol sigue saliendo de `canAccess()`; no se inventan reglas nuevas.
- **⌘K, escáner y notificaciones** del topbar se conservan; se integran mejor, no se reemplazan.

## 10. Medición (cómo sabemos que mejoró)

- Nº de ítems visibles en el sidebar por rol (meta: ≤40 admin, ≤10 rol de campo).
- Clics para llegar a las 5 tareas top (meta: ≤2 desde la home).
- Pantallas núcleo sin scroll horizontal en 390px (meta: 100%).
- Pantallas con encabezado humano + estado vacío con acción (meta: 100% de las revisadas).
- Pasada de accesibilidad AA sin findings de Reliability en los gates.
