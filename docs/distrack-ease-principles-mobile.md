# DisTrack — Principios de facilidad y tokens de marca para la app Flutter

Guía para el equipo de la app **Flutter** (repo aparte). No trae código: trae los principios de diseño, los
tokens de marca y el mapeo de los componentes del kit DisTrack (web) a widgets Flutter equivalentes, para que
la app móvil se sienta la misma marca y la misma mentalidad que el admin y la app web de clientes.

La app Flutter es superficie **cara al cliente / chofer**: todo texto visible va en **español**.

---

## 1. Los 8 principios de facilidad

La idea madre es **"¿qué querés hacer?"**: la pantalla ofrece objetivos grandes y claros, no un menú plano ni
una tabla densa. Cada principio:

1. **Tarea primero, no entidad.** La pantalla empieza por la acción del usuario ("Seguí tu pedido",
   "Iniciá tu ruta"), no por el nombre técnico del recurso. El título es una tarea, no una tabla.
2. **Lenguaje llano.** Nada de jerga interna ni códigos. "En camino", no `ON_THE_WAY`. "No entregado", no
   `FAILED`. El usuario lee frases, no estados de máquina.
3. **Pocos objetivos grandes.** Como mucho 3–5 acciones por pantalla, cada una como un bloque amplio y
   tocable. Mejor dos pantallas claras que una saturada.
4. **Mobile-first.** Se diseña para 390 px de ancho primero: una columna, sin scroll horizontal, targets
   táctiles ≥ 44 px, pulgar alcanza las acciones. La vista ancha es el caso raro, no al revés.
5. **Divulgación progresiva (progressive disclosure).** Primero el estado y la acción principal; el detalle
   (lista de productos, historial, metadatos) se muestra debajo o detrás de un toque, nunca todo de golpe.
6. **Estados vacíos vivos.** Nunca una pantalla muerta. Si no hay datos, se dice en lenguaje llano qué pasa y
   qué va a pasar ("Cuando la central publique tu ruta, aparecerá acá").
7. **Señal viva.** Lo que cambia en tiempo real (en vivo, paradas restantes, badges de pendientes) se muestra
   con un indicador claro (punto que late, contador), no escondido.
8. **Accesibilidad (AA).** Contraste suficiente sobre fondo oscuro, foco visible, etiquetas semánticas para
   lectores de pantalla, targets ≥ 44 px, nada que dependa solo del color.

---

## 2. Tokens de marca

Mismos tokens que el admin (Filament) y la app web (Vue), para que las tres superficies se sientan una marca.

### Color

| Token            | Hex       | Uso |
|------------------|-----------|-----|
| Rojo DisTrack    | `#E30613` | Acento de marca y acción principal (botón primario, ícono de tarea primary, badge activo). Úsalo con moderación: marca LA acción, no todo. |
| Noche            | `#141414` | Base del tema oscuro / superficies profundas. La app web usa `neutral-950` (`#0A0A0A`) como fondo y `neutral-900` para tarjetas; Noche es el ancla de marca. |
| Ámbar            | `#FFB000` | **Solo alertas / pendientes** (contadores por hacer, avisos). Nunca como color decorativo. |
| Blanco / neutros | `#FFFFFF` + grises | Texto principal blanco; texto secundario gris (`~#A3A3A3`); bordes sutiles blancos al 10% de opacidad. |

Colores de estado (semánticos, no de marca), alineados con la app web:

- Éxito / entregado: verde (`#16A34A` / emerald).
- En vivo / en camino: celeste (`#38BDF8` / sky).
- Error / no entregado / anulado: rojo de estado (red-500).
- Espera / pendiente: ámbar (`#FFB000`).

### Tipografía (self-host, CERO CDN)

Las tres superficies usan las mismas familias, **auto-hospedadas** (nunca desde Google Fonts ni otro CDN en
runtime; en Flutter: fuentes empaquetadas como assets en `pubspec.yaml`):

- **Barlow** — texto de cuerpo e interfaz.
- **Barlow Condensed** — titulares grandes y números destacados (resúmenes, contadores).
- **IBM Plex Mono** — datos monoespaciados (códigos, placas, SKUs, identificadores).

### Forma y espaciado

- Esquinas redondeadas generosas: tarjetas ~16 px (`rounded-2xl`), botones/inputs ~12 px (`rounded-xl`).
- Tema oscuro por defecto; superficies de tarjeta levemente más claras que el fondo, borde blanco al 10%.
- Objetivo de clic de una tarjeta de tarea: alto mínimo ~88 px.

---

## 3. Mapeo del kit DisTrack a widgets Flutter

El kit web vive en `resources/js/Components/distrack/` (Vue). Equivalentes sugeridos en Flutter (nombres de
clase a criterio del equipo móvil; lo importante es el contrato y el look):

### `TaskCard` → `DistrackTaskCard` (widget)

Bloque grande y tocable que lleva a una acción. Base: `InkWell`/`Material` con `borderRadius: 16`, alto mínimo
88, `padding: 20`.

- **Parámetros:** `label` (String, requerido), `description` (String?), `icon` (Widget/IconData?),
  `onTap` (VoidCallback?), `tone` (`primary` | `neutral`), `badge` (String?).
- **primary:** borde y fondo con tinte rojo de marca (`#E30613` a baja opacidad), ícono sobre cuadrado rojo
  sólido, badge rojo. **neutral:** superficie de tarjeta oscura, ícono sobre cuadrado gris, badge gris.
- **A11y:** envolver en `Semantics(button: true, label: ...)`, target ≥ 44 px (ya cubierto por el alto 88).

### `SectionHub` → `DistrackSectionHub` (widget)

Encabezado llano + grilla de tarjetas. "Home de un área".

- **Parámetros:** `eyebrow` (String?), `title` (String, requerido), `subtitle` (String?),
  `children` (List<Widget> de `DistrackTaskCard`).
- **Layout:** `eyebrow` en mayúsculas pequeñas gris; `title` grande en Barlow Condensed; una columna en móvil
  (`Column` o `GridView` de 1 col en < 600 dp), dos columnas en tablet.

### `EmptyState` → `DistrackEmptyState` (widget)

Nunca pantalla muerta: ícono + frase llana + pista/acción opcional.

- **Parámetros:** `title` (String, requerido), `hint` (String?), `icon` (Widget?, por defecto una bandeja),
  `action` (Widget?).
- **Layout:** centrado, borde punteado blanco al 10%, ícono en cuadrado gris, texto en español.

### `AppShell` → `DistrackScaffold` (widget)

Chrome de marca: barra superior con el logo DisTrack (camión rojo) y slot a la derecha; cuerpo con tema oscuro
y ancho cómodo. En Flutter: `Scaffold` con `AppBar` de marca (fondo Noche, logo + título "DisTrack",
`actions` a la derecha) y `body` con padding estándar. Para la navegación mobile-first, acompañar con un
`BottomNavigationBar` (barra inferior) con pocas secciones grandes.

### Mobile-first extra

- **Barra inferior** (`BottomNavigationBar`): 3–4 destinos máximo, íconos + etiqueta en español, ítem activo
  en rojo de marca.
- **Flash / feedback:** mensajes de éxito en verde y de error en rojo de estado, como banners redondeados
  arriba del contenido (equivalente a los flash de la app web).

---

## 4. Checklist de aceptación para una pantalla Flutter

- [ ] El título es una tarea en lenguaje llano (español), no un nombre técnico.
- [ ] ≤ 3–5 objetivos grandes; nada de tablas densas en móvil.
- [ ] Funciona a 390 px sin scroll horizontal; targets ≥ 44 px.
- [ ] Estados en español ("En camino", no `ON_THE_WAY`).
- [ ] Hay estado vacío con frase llana (no pantalla en blanco).
- [ ] La acción principal usa el rojo de marca; el ámbar solo en alertas/pendientes.
- [ ] Fuentes Barlow / Barlow Condensed / IBM Plex Mono empaquetadas (sin CDN en runtime).
- [ ] Contraste AA, foco visible, `Semantics` en elementos interactivos.
