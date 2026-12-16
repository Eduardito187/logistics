# Rediseño del admin — medición (Ola 12)

> Cierra el loop del rediseño (Fases 1 y 2) con **datos**, no impresiones. Define QUÉ medir, CÓMO
> capturarlo y dónde anotar el antes/después. La medición es post-deploy: se toma en **staging** mirando
> el admin en un teléfono real y entrando con cada rol, y se repite tras cada ola para ver el efecto.

## Cómo capturar (sin herramientas nuevas)

- **Entornos:** desplegar por entornos (dev → staging → producción) y medir en **staging**, que corre la
  imagen con el tema ya compilado (el build de assets ocurre en el deploy, no en el host).
- **Dispositivo:** un teléfono real o el emulador del navegador a **390 px** de ancho (iPhone estándar).
- **Roles:** entrar con las cuentas sembradas de prueba (`*@dismac.test` / `password123`, ver
  `TestDataSeeder`): administrador, supervisor, planificador, tienda, almacenero, chofer. Cada rol ve una
  navegación distinta (gating por `canAccess()`), así que las métricas se toman **por rol**.

## Métricas (antes de Fase 1 → después de Fase 2)

| # | Métrica | Cómo se mide | Línea base (pre-rediseño) | Objetivo |
|---|---|---|---|---|
| 1 | Ítems visibles en el menú, por rol | Contar los ítems de navegación que ve cada rol (grupos + recursos + páginas) al entrar | ~70 (admin) | ≤ 22 (admin); el campo ve ≤ 8 |
| 2 | Clics a las 5 tareas top | Desde la home, contar clics hasta Despachar / Recibir / Planificar / Mapa / Pedidos | 2–4 (vía menú) | 1 (tarjeta en la home) |
| 3 | Pantallas sin scroll horizontal a 390 px | Recorrer las 10 pantallas más usadas y marcar cuáles NO requieren scroll lateral | 0 / 10 | 10 / 10 |
| 4 | Acción primaria al alcance del pulgar (mobile) | En formularios/vistas largas, ¿la acción primaria queda fija y alcanzable sin scroll? | No | Sí (barra pegajosa) |
| 5 | Señal viva en la home | ¿Las tareas núcleo muestran el conteo de pendientes real (Despachar/Recibir/Atención)? | No | Sí, cacheado y correcto |
| 6 | Home ordenada por rol | ¿Cada rol ve primero SUS tareas? | No | Sí |
| 7 | Encabezado humano + estado vacío | % de pantallas-hub con encabezado llano y, si no hay datos, estado vacío (no tabla muerta) | — | 100 % de los hubs |
| 8 | Un solo sistema visual | ¿Hub, cockpit y formularios usan los mismos tokens (`--ds-*`) y se ven coherentes en claro/Noche? | No (dos sistemas) | Sí |
| 9 | Accesibilidad | Pasada AA: contraste, foco visible, objetivos ≥ 44 px, navegación por teclado del ⌘K/overlay | — | Sin bloqueantes AA |
| 10 | Buscar en todos lados | ¿Se llega a cualquier entidad en ≤ 2 toques desde el teléfono (⌘K / botón de búsqueda)? | No | Sí |

### Nota sobre la métrica 1 (conteo de ítems por rol)
Se cuenta a mano entrando con cada rol (es lo más fiable, porque el gating real depende de `canAccess()` +
alcance por ciudad). Referencia del rediseño: la navegación pasó de ~70 ítems a **22** con 11 hubs de sección
y ~50 recursos "tucados" (`shouldRegisterNavigation(false)`) dentro de su hub. Los roles de campo ven mucho
menos porque la mayoría de los hubs son `OfficeOnly`/`AdminOnly`.

## Checklist de verificación por ola (post-deploy)

- **Ola 6 (mobile):** las 10 pantallas núcleo a 390 px sin scroll horizontal; barra de acciones fija visible
  en un formulario largo; columnas secundarias ocultas en el teléfono y visibles en desktop.
- **Ola 7 (señal viva):** los badges de la home coinciden con el estado real (contrastar contra los cockpits
  de Despacho / Recepción / Atención); la home del supervisor abre con Recibir primero; la del admin, con el
  orden del flujo.
- **Ola 8 (un sistema):** abrir la **Guía de estilo** (Settings → solo admin) y confirmar que tarjetas, badges
  y tokens se ven iguales en claro y en Noche; el cockpit sigue oscuro y sin cambios de apariencia.
- **Ola 9 (hubs 2.0):** cada hub lidera su grupo en el menú; íconos coherentes; "recientes/fijados" aparece en
  la home tras navegar un poco.
- **Ola 10 (buscar + primer uso):** el ⌘K ofrece entidades **y** acciones; hay búsqueda accesible desde el
  teléfono; el coach de primer uso aparece una vez y no vuelve tras descartarlo.
- **Ola 11 (app de clientes):** la app Vue usa el kit y se ve consistente con la marca; el chofer entra directo
  a su tarea del día; el doc de principios para Flutter está en el repo.

## Registro de iteraciones

Tras cada medición, anotar aquí los ajustes que los números (y el uso real) pidan, priorizados:

| Fecha | Ola medida | Hallazgo | Ajuste | Estado |
|---|---|---|---|---|
| — | — | — | — | — |

## Criterio de cierre

El rediseño se da por cerrado cuando: las métricas 1–10 alcanzan su objetivo en staging para los roles
sembrados, el registro de iteraciones no tiene ajustes bloqueantes abiertos, y el cambio está desplegado en
producción.
