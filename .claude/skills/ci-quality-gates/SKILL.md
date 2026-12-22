---
name: ci-quality-gates
description: >-
  Pasar los gates de CI del PR en UN lote, sin el loop "pushear → falla un gate → arreglar uno →
  repetir": Quality Gate de SonarCloud (Security/Reliability/Duplication on New Code), `composer audit`,
  PHPStan nivel 8, Pint y Pest. Usar cuando CI falle con SonarCloud/SonarQube Cloud, "Quality Gate
  failed", "composer audit", advisories de seguridad, o se pida arreglar los errores/warnings del PR.
---

# CI Quality Gates (Dismac logistics)

Objetivo: cerrar el PR en verde **en una sola pasada**. El loop histórico viene de arreglar issues de
ruido que **no** bloquean el gate, y de adivinar cuál bloquea. No adivinar: **consultar la API de Sonar**.

## Paso 0 — ¿El fix llegó al CI? (el CI corre el commit PUSHEADO, no tu working tree)

Antes de re-diagnosticar nada: **si el dueño pega el MISMO error de CI byte-por-byte igual tras un "fix", el
fix casi seguro NO está commiteado/pusheado.** El CI buildea el commit del remoto, no tu working tree. Chequear:
`git status --short` (¿el archivo sale como `M`/`??`?) y `git show HEAD:<archivo> | grep <lo-que-arreglaste>`
(¿está en HEAD?). Si el fix está solo en el working tree, decirle que falta `git add/commit/push` (por la regla
de no commitear sin pedido explícito no lo hago solo; ofrecer hacerlo si lo autoriza en el turno). Caso real
2026-11-13: `composer.lock` arreglado pero sin commitear → el dueño pegó el error idéntico dos veces.

**Contracara (2026-12-22): el dueño pega el MISMO error tras commitear+pushear el fix → es un RUN VIEJO.**
Si ya pusheaste el arreglo y vuelve el error idéntico (misma línea, mismo mensaje), NO lo re-arregles: casi
seguro el log es de un run anterior (los runs tardan y se encolan). Probarlo con hechos antes de tocar nada:
`git fetch origin` + `git log --oneline -1 origin/<rama>` (¿el remoto tiene tu commit?) y re-parsear el
artefacto del blob remoto (p. ej. el YAML con un loader estricto). Si el remoto está limpio, decirle que mire
el run del ÚLTIMO commit, no uno viejo. Pista: la línea del error es IDÉNTICA entre pegados aunque cambie el
nº de tests → es el mismo archivo/commit.

**CI de un PR corre el MERGE con la base, no tu rama sola.** Un duplicado semántico (p. ej. clave YAML repetida)
puede nacer del merge si tu rama y la base agregaron lo mismo en lugares distintos (git no marca conflicto
textual). Comprobarlo sin commitear: `git merge-tree --write-tree <rama> origin/<base>` → da un tree; leer el
archivo del merge con `git cat-file -p <tree>:<ruta>` y parsearlo. Si el merge está limpio, el duplicado no
viene del merge.

**openapi/v1.yaml con clave DUPLICADA → ApiContractTest/OpenApiRouteDriftTest dan 500** (spectator parsea el
spec con symfony/yaml, estricto: `ParseException: Duplicate key "X"`). TODOS los contract tests caen a la vez.
No es un bug de endpoint: es el spec. Detectar con un loader estricto de Python (SafeLoader que acumula claves
repetidas) sobre el archivo; borrar la definición duplicada conservando la canónica. Suele venir de varios
agentes/olas que agregan el mismo schema en dos lugares.

## Paso 0b — `composer install` FATAL: package nuevo ausente del lock

`Error: Required package "logistics/<ctx>" is not present in the lock file.` (exit 4) = un package nuevo quedó
en `require` del `composer.json` pero **`composer.lock` no se regeneró**. NO es un bug de código. Fix normal
(dueño): `composer update logistics/<ctx>`. Fix a mano sin docker: insertar la entrada en el array `packages`
del lock espejando una entrada `path` existente (molde `logistics/carriers`), en orden alfabético; validar con
`python -c "json.load(...)"`. El `content-hash` desfasado solo da el warning cosmético *"lock file is not up to
date"* (NO frena el install). Detalle: [[new-package-composer-lock]], [[bounded-context]] paso 5.

## Regla de oro: el Quality Gate SOLO falla por 3 cosas

En **New Code** (el diff del PR), el gate falla por:

1. **Security Rating < A** — hay ≥1 *vulnerability*.
2. **Reliability Rating < A** — hay ≥1 *bug*.
3. **Duplication on New Code > 3%**.

**TODO lo demás NO bloquea el gate** y NO hay que tocarlo por riesgo: TODO comments, "too many
parameters/methods", "N returns > 3", cognitive complexity, "immediate return", literal duplicado,
`!important` CSS, "unused private method", selector CSS duplicado, nested ternary. Son *maintainability*.
Refactorizarlos a ciegas (reducir complejidad/returns) mete bugs y **re-rompe** el gate. Ofrecer barrerlos
aparte solo si el usuario quiere el PR sin ningún annotation.

## Paso 1 — No adivinar: preguntar a la API (proyecto público, sin auth)

En este Windows NO hay PHP en el host (y el dueño prohíbe docker salvo pedido): parsear con **python**.

```bash
PK=Eduardito187_logistics ; PR=<numero-del-PR>
for T in VULNERABILITY BUG; do
  curl -s "https://sonarcloud.io/api/issues/search?componentKeys=$PK&pullRequest=$PR&types=$T&resolved=false&ps=100" \
  | python -c "
import json,sys;d=json.load(sys.stdin);print('$T',d.get('total'))
for i in d.get('issues',[]):print(' [%s] %s %s:%s\n   %s'%(i['severity'],i['rule'],i['component'].split(':',1)[1],i.get('line',''),i['message']))"
done
# Security Hotspots (también pueden bajar el Security Rating):
curl -s "https://sonarcloud.io/api/hotspots/search?projectKey=$PK&pullRequest=$PR&ps=100" | python -c "
import json,sys;d=json.load(sys.stdin);print('HOTSPOTS',d.get('paging',{}).get('total'))
for i in d.get('hotspots',[]):print(' %s %s:%s %s'%(i['vulnerabilityProbability'],i['component'].split(':',1)[1],i.get('line',''),i['message']))"
# Comprobar si una supresión surte efecto: &rules=php:S107
```

Caso real PR 47 (2026-11-12): la lista pegada tenía ~45 annotations, pero el gate D/C lo causaban SOLO 3:
`php:S4790` (`sha1()` en un ETag HTTP → `hash('sha256', …)`) y 2× `php:S836` (FP de data-flow en un test →
`// NOSONAR — <motivo>`). Arreglar esos 3 primero; el resto es mantenibilidad.

Esto da regla + archivo + línea + severidad. Es la **fuente autoritativa**; los annotations de GitHub
mezclan ruido y a veces están viejos.

## Paso 2 — Gotcha crítico: el Análisis Automático NO honra `sonar.issue.ignore`

**VERIFICADO (2026-11-09):** el Análisis Automático lee `.sonarcloud.properties` (NO
`sonar-project.properties`), pero **solo respeta `sonar.cpd.exclusions` (duplicación); NO respeta
`sonar.issue.ignore.multicriteria`** (p. ej. `php:S107` seguía abierto pese a su regla de exclusión).

Implicación: **una vulnerability/bug NO se quita suprimiéndola en el archivo.** Hay que:
- (i) cambiar el **código** para que la regla no dispare (ver recetas abajo), o
- (ii) marcarla en la **UI** de SonarCloud (Issues "Won't fix" / Security Hotspot "Safe") — requiere login
  del dueño; si es la única vía, decirlo claro.

Mantener igual las entradas `issue.ignore` existentes (documentan intención y sirven si algún día usan el
scanner de CI, que sí las honra).

**PERO `sonar.exclusions` (exclusión de ARCHIVOS del análisis) SÍ se honra** por el Análisis Automático
(verificado 2026-11-13, PR 75), igual que `sonar.cpd.exclusions`. Lo que NO se honra es solo
`sonar.issue.ignore.multicriteria` (supresión por regla). Implicación práctica: si una vulnerability/bug/
hotspot que baja el Rating cae en **código que no es de producción** (p. ej. `loadtest/**` = scripts k6 de
carga, que no se despliegan), la vía más limpia y que limpia TODO de una es excluir ese directorio del
análisis: `sonar.exclusions=<glob>`. Caso real PR 75: Security C (8× `javascript:S2245` Math.random de jitter +
`S5332` http al target) y Reliability D (`javascript:S2871` sort) estaban TODOS en `loadtest/`; con
`sonar.exclusions=loadtest/**` el gate vuelve a A/A sin tocar los scripts. NO excluir código de producción
así: ahí el fix va en el código.

## Paso 3 — Recetas por tipo (fix por código)

### Security (vulnerabilities)
- **S4790 hash débil** (`md5()`/`sha1()`), típico en una clave de caché → `hash('sha256', $x)`. En ESTE repo
  cuenta como **vulnerability CRITICAL** (baja el Security Rating a D), no como hotspot. Nido recurrente
  (confirmado PR 149, 9 de una: baja a D): los builders de datos custom de Filament/Livewire que arman una
  clave sintética de fila para `->records()`/`LengthAwarePaginator` con `$records['x:'.md5(...)] = $row` (en
  `app/Livewire/*Table.php`, `app/Filament/Pages/*Directory.php`, `StockReconciliation`, `ImportsCockpit`…).
  Son claves NO criptográficas → `md5(` → `hash('sha256', ` (mismo paréntesis de cierre) deja el
  comportamiento intacto. `grep -rn "md5\|sha1" app/Livewire app/Filament packages` para barrerlos todos de
  una, no solo el del New Code.
- **S5693 "content length limit"** en subida de archivo: dispara por el **string** de validación
  `['...,'file','image','max:N']` (NO por el valor — bajar `10240`→`8192` NO lo quita). Dodge con la
  regla-objeto fluida de Laravel `Illuminate\Validation\Rules\File`:
  ```php
  use Illuminate\Validation\Rules\File;
  'photo' => ['required', File::image()->max(8 * 1024)],   // imagen, 8 MB
  'file'  => ['required', File::default()->max(10 * 1024)], // archivo genérico, 10 MB
  ```
  Verificado: quita el patrón y los tests de subida/import siguen verdes. Aplicarlo a TODOS los sitios con
  ese patrón (`grep -rn "'file'" **/Http/Request **/Http/Controller`), no solo al del New Code.

- **docker:S6471 "image runs with root as the default user"** (PR 27, bajó el Security Rating a B): una
  imagen de servicio sin `USER`. Para nginx usar `nginxinc/nginx-unprivileged:<ver>-alpine` (uid 101,
  escucha 8080: reescribir `listen 80` → `8080` en el conf, healthcheck a `:8080`, el compose publica
  `<host>:8080`). Verificar: `docker inspect -f '{{.Config.User}}'` y `ps -o user,args` dentro del
  contenedor (el master también debe ser `nginx`).
- **"Make sure the copied resource cannot be modified by a non-root user"** (sale si se hace
  `COPY --chown=<usuario-del-servicio>`): NO darle los archivos al usuario que corre el proceso. Patrón:
  `USER root` → `COPY` sin `--chown` → `RUN` ajustes + `chown -R root:root` + dirs 755 / archivos 644 →
  `USER 101` al final. Probar que `uid 101` NO puede escribir (`touch` falla) y que igual sirve (200).

### Reliability (bugs) — en esta plataforma casi siempre son de accesibilidad en blades
- **🔴 GOTCHA REcurrente #1 (4 veces ya): un TAG HTML literal DENTRO de un comentario Blade `{{-- … --}}`
  dispara un BUG de Sonar.** El parser HTML de Sonar NO entiende `{{-- --}}` y lee el tag del texto como un
  elemento real sin sus atributos → `Web:InputWithoutLabelCheck` (por un `<select>`/`<input>`/`<textarea>` en
  un comentario, PR 115), `Web:FrameWithoutTitleCheck` (por un `<iframe>` en un comentario, PR 120 y otra vez
  PR 131 en `network-graph.blade.php`/`state-flow.blade.php`), etc. El
  elemento real de abajo suele estar perfecto; el culpable es el COMENTARIO. Fix: sacar los `<>` del comentario
  (escribir "lista desplegable"/"iframe"/"campo" sin corchetes angulares). **REGLA DURA: nunca escribir
  `<select>`/`<input>`/`<textarea>`/`<iframe>`/`<img>`/`<a>` con corchetes en un comentario Blade.** Grep útil:
  `grep -rnE '\{\{--.*<(select|input|textarea|iframe|img|a)[ >]' resources packages`.
- **S6853 input sin label** → agregar `id` + `aria-label` al `<input>`/`<textarea>`/`<select>`.
- **S1082 `<div>`/`<li>` con `@click` sin teclado** → agregar `@keydown.*` simétrico (`@keydown.escape`,
  `@keydown.stop`). Sonar reconoce la sintaxis Alpine `@click`/`@keydown`.
- **`<x-slot:head>` pide `<title>`** (FP: el analizador lo lee como `<head>`) → usar `<x-slot name="head">`.
- **FP de data-flow en test** ("use of uninitialized value" sobre `foreach`/clase anónima) → `// NOSONAR`
  con explicación en español en la misma línea.

### JavaScript (bugs y smells) — el front self-host de `public/js/**` (roadmap 3D/mapas/gráficos)
Verificado PR 131 (2026-12-11). SIEMPRE `node --check <archivo>` tras cada edit (no hay transpilado).
Bugs que BLOQUEAN (bajan Reliability/Security):
- **javascript:S2819 "verify the origin"** en un Service Worker: el handler `message` acepta mensajes de
  cualquier origen → `if (event.origin && event.origin !== self.location.origin) { return; }` al tope.
- **javascript:S2189 loop infinito** (BLOCKER): un `while (cond && !flag)` donde Sonar no ve cómo sale →
  reescribir con salida explícita: `while (cond) { if (flag) { break; } … }` (misma semántica).
- **Promesa flotante / valor de retorno ignorado**: anteponer `void` a la promesa fire-and-forget
  (`void cache.put(...)`, `void exporter.exportCanvas(...)`). NO envolver en `.catch(()=>{})` vacío.
- **javascript:S930 "too many arguments"**: pasar args a una fn que no los toma (`cb(dt)` donde `cb` es
  `function(){}`) → quitar el arg. Sonar cuenta la aridad declarada del callee.
- **javascript:S3923 "both branches identical"**: `cond ? 0 : 0` → `0`.
Smells que NO bloquean (barrer solo con "fix all", y SOLO si son mecánicos):
- **javascript:S905 `'use strict';` sin efecto en un MÓDULO ES** (ya es strict por `import`/`export`):
  borrarlo. OJO: solo en módulos; en un script plano `'use strict';` SÍ hace falta.
- Mecánicos de bajo riesgo: optional chaining S6582 (`a && a.b` → `a?.b`), `Math.trunc(x)` por `x|0`,
  `for...of` por `for(;;)`, `.at(-1)`, spread, var sin usar.
- **🔴 NO refactorizar complejidad cognitiva/ciclomática ni "mover función a scope" en JS SIN TESTS**: mete
  bugs y re-rompe el gate. No bloquean; dejarlos o avisar. (Los equivalentes en PHP sí tienen tests → ok.)

### Duplication (CPD)
- Va en `sonar.cpd.exclusions` de `.sonarcloud.properties` (ESO sí se honra). Ya excluidos a propósito:
  `**/Presentation/**`, `app/Filament/**`, tests, seeders (duplicación intencional por ADR 001/008).
- **`lang/**` también va excluido (2026-11-13).** Un archivo de traducciones (p. ej. `lang/es/validation.php`,
  el de Laravel) es inherentemente repetitivo (mismas claves/estructura para cada regla) → disparó Duplication
  10.8% y tumbó el gate. Agregar `lang/**` a `sonar.cpd.exclusions`. No es deuda: la repetición es del formato.

### Mantenibilidad: recetas seguras cuando el dueño pide "fix all" (no bloquean el gate)

Cuando el dueño pide arreglar TODO, hacerlo, pero con cambios mecánicos y probados (tests del archivo):
- **"Define and throw a dedicated exception"** → excepción propia del módulo que EXTIENDE la genérica
  (`final class BackupException extends RuntimeException {}`): ningún `catch` existente se rompe.
- **"N returns > 3" / cognitive complexity** → extraer pasos a métodos privados que devuelvan `?valor`
  (null = error ya impreso) y dejar el método público como orquestador de ≤3 returns. Preservar mensajes
  y orden de las comprobaciones; correr los tests del comando.
- **Literal duplicado ×3** → constante de clase; en tests de Pest (scope global) `const` con prefijo
  ÚNICO por archivo (`BACKUP_CMD_TEST_DIR`) para no chocar con otros archivos; en SQL repetido, un closure
  que arme la cola común.
- **"Immediate return"** en `fetchAll` tipado → `return $stmt !== false ? array_values(array_filter($stmt->fetchAll(PDO::FETCH_NUM), is_array(...))) : [];`
- **Nested ternary** → `if (...) { return ...; }` + ternario simple.
- **Parámetro sin usar en closure** que exige una firma `callable(string)` → quitar el parámetro (PHP
  acepta closures con menos parámetros) y comentar por qué.
- **Bloque vacío `function (...) {}`** como logger no-op → propiedad `?Closure` + método `say()` que
  chequea null. OJO al reemplazar en masa `($this->log)(` por `$this->say(`: no tocar la línea DENTRO de
  `say()` (recursión infinita).
- **Bloque vacío en un test-double** (un `save()`/`saveGeometries()` espía que no hace nada, S1186) → NO
  borrar el método (rompe el contrato de la interfaz); meterle un comentario en español que diga por qué
  está vacío (`// Espía de prueba: no persiste nada.`). Sonar deja de marcarlo.
- **S107 "too many parameters" (>7)** → agrupar los parámetros afines en un **value object** (`final
  readonly`) que valide sus propios rangos, y pasar ESE objeto. Verificado (PR 120): `GridArrangement` pasó
  de 8→7 params extrayendo `BinCapacity(maxWeightKg, maxVolumeM3)`. El VO puede ser `?Tipo = null`; el
  consumidor hace `$capacity?->maxWeightKg`. Actualizar los call-sites (incluidos los tests) a la firma
  nueva (`::of(..., capacity: new BinCapacity(...))`).
- **S1142 ">3 returns"** en un repo/locator → extraer la rama de más returns a un método privado
  (`lookupCached(): ?string`) que devuelva `null` como "no encontrado"; el público queda con ≤3 returns.
- **S1488 "immediate return"** en un pluck tipado → inline, envuelto en `array_values(...)` para que
  PHPStan lo vea como `list<string>` (las claves 0..n), no `array<int,string>`.
- **Shell**: `[` → `[[ … && … ]]` en scripts bash (no en `#!/bin/sh`); `case` sin `*)` → agregar
  `*) ;;` comentado; "assign positional parameter" → `local path="$1"`.
- **PowerShell complejidad** → partir funciones y eliminar ramas para formatos que ya no existen.

### Falsos positivos de texto
- Sonar marca la palabra española **"todo"** suelta como TODO → usar `cada`/`completo`/`íntegramente`.
  Pasa también en comentarios de TESTS (PR 27: "porque todo se filtraba por hoy").

### Bash del harness en Windows (al aplicar fixes)
La herramienta Bash de este entorno colapsa `\\` en `sed`/`perl` → un `use App\Support\...` sale como
`use AppSupport...`. Para imports/namespace con barras invertidas usar el editor (Edit), no sed. Después de
cualquier reemplazo masivo: `php -l` de cada archivo + PHPStan.

## Paso 3b — Pint SIN poder correr pint (arreglo a mano)

Cuando el dueño pega la salida de Pint (`FAIL … N style issues` + `⨯ archivo regla, regla…`) y no se puede
usar docker, arreglar a mano con las reglas REALES de `pint.json` (preset laravel + overrides). **Leer
`pint.json` y un archivo que pase en `origin/production` antes de dar reglas a agentes** — el 2026-11-12 se
dieron 3 reglas al revés y hubo que corregir a 4 agentes:

| Regla de Pint | Qué exige en ESTE repo |
|---|---|
| `phpdoc_separation` | `@param` y `@return` **juntos, SIN** línea ` *` entre ellos. Blanca entre descripción y tags, y entre grupos distintos (`@throws`, `@var`, `@template`). |
| `phpdoc_align` | Vertical: columna de tipo y de variable rellenadas al más ancho del grupo. Con `@return` en el grupo: `@param  tipo  $var` (2 espacios). `@property-read` NO entra en la alineación por defecto. Molde: `shipments/Infrastructure/ReadModel/DbShipmentListReader.php`. **`@property` (models Eloquent):** uniones SIN espacio (`string\|null`, `list<string>\|null`); `$name` alinea a **columna = len(tipo más largo) + 1 espacio** — el tipo más largo lleva EXACTAMENTE 1 espacio antes del `$`, no 2 (ese "2 espacios de más en el tipo más largo" fue el fallo real en `FailureReasonRecord.php` el 2026-12-01). Verificar con `grep '@property' x.php \| awk '{print index($0,"$")}'` → todas la misma columna. |
| `types_spaces: single` | Uniones en CÓDIGO con espacios: `): array \| Page` (en phpdoc NO). |
| `increment_style` | **Post**-incremento `$i++`. |
| `ordered_imports` alpha / `no_unused_imports` | `use` alfabético (case-insensitive, `\` cuenta como espacio); sin imports muertos. |
| `fully_qualified_strict_types` | Si la clase está IMPORTADA, usar el nombre CORTO, nunca `\FQCN`. Trigger más común (mordió 2× el 2026-11-16): `catch (\Throwable)` en un archivo con `use Throwable;` → debe ser `catch (Throwable)`. Vale para hints/`new`/`instanceof`/`catch` y `{@see \FQCN}` en docblock. Regla mental: ¿importado? → corto. **import_symbols ON (2026-12-22):** también AGREGA el `use` y acorta un `\FQCN` que aún NO está importado, incluso en docblocks/`@phpstan-*` (`@phpstan-require-extends \Filament\Pages\Page` → import `Page` + `Page`; `{@see \App\…\X}` → import `X` + `{@see X}`). No dejar `\FQCN` "en texto plano": importarlo en su slot alfabético y usar el corto. |
| `ordered_traits` | Los `use Trait;` DENTRO de la clase van **alfabéticos** por nombre corto (case-insensitive). Distinto de `ordered_imports` (los `use` de archivo). Ej.: `TuckedUnderHub` va tras `OfficeOnly`/`PlanningOffice`/`ResolvesUserRoles`/`ScopesToUserCity`/`InteractsWith*`/`AdminOnly` y antes de `WithFileUploads`/`WarehouseKeeperOnly`. |
| `class_attributes_separation` (`trait_import`) | UNA línea en blanco entre el bloque de `use Trait;` y la primera propiedad/const; los `use Trait;` consecutivos van **pegados** (sin blanca entre ellos). Trait único pegado directo a código sin blanca → se marca. |
| `no_blank_lines_after_phpdoc` | Un `/** … */` NO puede llevar línea en blanco antes del código que sigue. En tests Pest, el comentario a NIVEL DE ARCHIVO (antes del primer `it()`) va con `//`, no con `/** */` (mordió el 2026-11-16: `tests/Unit/*Test.php`). Un docblock solo va PEGADO a la declaración que documenta. |
| `single_line_empty_body`, `braces_position` | `) {}` en la misma línea. A menudo Pint los lista como **efecto colateral** de otra regla del mismo archivo: si no se encuentra el problema, arreglar la otra regla y listo. |
| `binary_operator_spaces` | Un espacio alrededor de `=`/`=>`, sin padding de alineación. |
| `single_quote` | Comillas simples salvo interpolación. |

Verificación sin pint: script Python que reconstruye cada grupo de tags con la alineación esperada y compara
(lista de archivos = `git diff --name-only` + `git ls-files --others --exclude-standard`, solo `.php`), más
greps de `++$`/`--$` y de uniones sin espacios fuera de docblocks. Después el dueño corre `make pint-fix`,
que deja cualquier resto fino.

## Paso 4 — `composer audit` (job aparte del gate Sonar)

**Casi siempre NO hay nada que editar en el código ni en `composer.json`** (verificado 2026-12-01 con 26
avisos de filament/symfony/league-csv): las restricciones del repo ya ADMITEN las versiones parcheadas
(`filament/*: ^4.0` admite 4.17.1+; `laravel/framework: ^13.17` arrastra `symfony/* 7.4.24+` como transitivas
—ni symfony ni league/csv están en `require`—). El problema está SOLO en `composer.lock`, que tiene clavadas
las viejas. **No se edita el lock a mano** (hashes + resolución del árbol): hay que regenerarlo con composer.

```bash
docker compose exec -T app composer update "filament/*" "symfony/*" league/csv --with-all-dependencies --no-interaction
docker compose exec -T app composer audit --locked   # "No security vulnerability advisories found."
```
- `filament/*` arrastra los 7 paquetes del monorepo a 4.17.x; `symfony/*` sube html-sanitizer/http-kernel/
  mailer/routing; `--with-all-dependencies` sube las transitivas.
- El `post-autoload-dump` corre `artisan filament:upgrade`, que **republica assets** (`public/js/filament/**`,
  `public/css/filament/**`, a veces archivos nuevos). Esos + `composer.lock` hay que **commitearlos**.
- El job `security` de CI corre `composer audit --locked` **sin instalar vendor**: solo importa el
  `composer.lock` commiteado y pusheado; no necesita nada más.

Laravel 13.x admite symfony 7.4 y 8 (`^7.4||^8.0`): el salto 7.4→8 es válido pero **verificar con la suite
completa** que no rompe (el dueño la corre, [[owner-runs-full-suite]]).

**Caso de un solo paquete (2026-12-16):** advisory medium de `nette/php-generator <4.2.5` (transitiva de
`filament/support ^4.0`, lockeada en v4.2.4). El constraint ya admite el parche → NO se toca `composer.json`;
`docker compose exec -T app composer update nette/php-generator --with-all-dependencies` sube a v4.2.5 y
`composer audit --locked` queda en *"No security vulnerability advisories found."*. OJO: el
`post-autoload-dump` corre `filament:upgrade` y puede republicar `public/{js,css}/filament/**` (si cambian,
commitearlos junto con `composer.lock`; acá no cambiaron). Si hay un run de Pest en vuelo en el MISMO
contenedor, esperá a que termine antes del `composer update` (reescribe `vendor/`).

**Otro caso de un solo paquete (2026-12-17):** advisory high de `guzzlehttp/guzzle <8.8.1` (header de proxy
usado como proxy HTTP en CLI; transitiva vía `laravel/framework` y otros, lockeada en 8.6.5). Idéntico patrón:
`composer update guzzlehttp/guzzle --with-all-dependencies` → 8.8.1, `composer audit --locked` limpio, solo
cambia `composer.lock`.

**Otro caso de un solo paquete (2026-12-22):** advisory medium de `league/commonmark <2.11.1` (markdown que
agota el memory_limit; transitiva, lockeada en 2.10.11). `composer update league/commonmark` → 2.11.1, audit
limpio. Los advisories aparecen de un día para otro (el `Reported at` del aviso era ese mismo día): un
`composer audit` que estaba verde ayer puede fallar hoy sin que nada cambie en el repo.

**🔴 Un fix en el working tree NO es un fix de CI hasta que aterriza en el remoto.** El job `security` corre
`composer audit --locked` sobre el `composer.lock` **pusheado**. Si el bump del lock quedó sin commitear (p. ej.
el dueño commiteó otros archivos pero no el lock), CI repite EXACTAMENTE la misma falla aunque local esté verde.
Cuando el dueño re-pega el mismo gate que ya "arreglaste", verificar el remoto real antes de retocar nada:
`git fetch origin <rama>` + `git show FETCH_HEAD:composer.lock | grep -A1 '"<pkg>"' | grep version`. Si el
remoto tiene la versión vieja, el fix está en el árbol pero falta commit+push (eso, no otro cambio, es lo que
destraba CI).

**Con el STACK ABAJO (lo normal cuando el dueño pega un gate): contenedor one-off, NO `exec`.** Si
`docker compose ps` no lista nada, `docker compose exec app …` falla ("service not running"). Correr composer
en un contenedor efímero aislado que ni bootea el entrypoint ni arranca deps:
`docker compose run --rm --no-deps --entrypoint composer app update <pkg> --with-all-dependencies --no-interaction`
y luego el comando EXACTO del CI `docker compose run --rm --no-deps --entrypoint composer app audit --locked --no-interaction`.
El `--entrypoint composer` saltea el entrypoint.sh (que esperaría la DB). El ruido rojo de PowerShell
(`NativeCommandError` envolviendo stderr) NO es fallo: la ÚLTIMA línea (`No security vulnerability advisories
found.`) es el resultado real.

## Paso 5 — DoD local antes de reportar (todo en Docker — SOLO si el dueño lo pide)

Regla del dueño ([[no-docker-unless-asked]]): no levantar docker ni correr estos comandos por iniciativa
propia; si no los pidió, entregarle esta lista de comandos para que la corra él.

**PERO (matiz confirmado 2026-12-01):** si el dueño **pega la salida de un gate que falla y dice "soluciona /
fix / arregla"**, ESO ES el pedido explícito de correr el gate ACOTADO en Docker y entregarlo VERDE, no solo
de darle comandos. En ese caso corré en Docker lo que prueba la falla concreta: `composer update`+`audit`
para deps; `pest <archivos afectados>` para tests; `pint --test <archivos>` para estilo. Darle solo comandos
cuando ya podés verificarlo vos lo frustra (te lo vuelve a pegar). Sigue PROHIBIDA la **suite completa**
([[owner-runs-full-suite]]) salvo que la pida él.

```bash
docker compose exec -T app ./vendor/bin/pint <archivos>                      # PASS
docker compose exec -T app ./vendor/bin/phpstan analyse --memory-limit=1G    # 0 errores (nivel 8)
docker compose exec -T app ./vendor/bin/pest                                 # exit 0, reportar N passed
```
No pipear `pest` a `tail -N` en background: trunca el resumen "Tests: N passed". Confiar en exit 0 + cero FAIL.

**`pint --dirty` se cuelga (timeout) en un árbol git enorme** (muchos untracked de agentes/build): resuelve
el diff contra todo el working tree. Pasar **rutas explícitas** de lo tocado
(`pint packages/logistics/warehouse packages/logistics/tracking resources/views/...`) en vez de `--dirty`.

**Pest serial con OOM**: 512M revienta en la suite completa → `php -d memory_limit=-1 ./vendor/bin/pest`.
Para un gate acotado, pasar los directorios de los packages tocados
(`./vendor/bin/pest packages/logistics/warehouse packages/logistics/tracking`).

**En auto-mode, `pest` lo DENIEGA el clasificador como destructivo** (RefreshDatabase = `migrate:fresh`), ver
[[pest-blocked-by-automode-classifier]]. Los demás gates (composer/pint/phpstan/`migrate --database=pgsql_direct`/
`psql`) SÍ pasan. Si el clasificador bloquea pest: dejar todo verde en estático, reportar y pedir regla de
permiso de Bash o que el dueño lo corra. **Boot-loop al levantar el stack con el lock desfasado** (package nuevo
referenciado en `providers.php` pero no en `composer.lock`): el `app` reinicia en loop y mata el `composer exec`
→ correr composer en container aislado `docker compose run --rm --no-deps -T --entrypoint composer app update
"logistics/*" --with-all-dependencies`, luego `docker compose restart app`. Ver [[new-package-composer-lock]].

**La suite NUNCA debe pegarle a un host externo.** Si agregás un default de config que es un host externo
(`MAP_TILE_URL`, `OSRM_HOST`…), forzalo a un valor seguro en `phpunit.xml` con `<server>` **Y** `<env>`
`force="true"` (porque `env()` lee $_SERVER antes que $_ENV): p. ej. `OSRM_HOST=""` apaga OSRM → respaldo recto,
cero red. Un test que quiera probar el camino externo lo sobrescribe por `config()->set(...)` + `Http::fake`. Sin
esto, el default de prod (p. ej. OSRM público) hace que la ETA/geometría llame a la red en los tests (flaky). Ver
[[works-on-fresh-docker]].

**Cobertura local: forzar pcov, NUNCA dejar que tome Xdebug (2026-11-13).** El contenedor `app` trae pcov
Y xdebug; por defecto `pest --coverage` usa **Xdebug**, que es ~10-20× más lento (la suite completa tardó
>20 min y no terminó; con `COLUMNS`/`tail` no da progreso intermedio, el archivo queda en 0 bytes hasta el
final). CI ya usa pcov (`shivammathur/setup-php` con `coverage: pcov` + `pcov.directory` en `ci.yml`). Para
replicarlo rápido local:
```bash
docker compose exec -T -e XDEBUG_MODE=off app php -d xdebug.mode=off -d pcov.enabled=1 \
  ./vendor/bin/pest --coverage --min=75
```
Para solo confirmar que la suite pasa (sin el gate de %), correrla **sin `--coverage`**: mucho más rápida y
suficiente para validar un fix puntual; el % lo valida CI. Si hay que matar un run colgado:
`docker compose exec -T app sh -c 'pkill -f "vendor/bin/pest"'` (el `TaskStop` del wrapper local NO mata el
proceso dentro del contenedor).

**🔴 Pest SOLO imprime la tabla de cobertura si la suite termina 100% VERDE (verificado 2026-12-16).** Una
sola falla (aunque sea un test obsoleto que el working tree ya arregló pero el proceso corrió una versión
vieja) SUPRIME TODA la tabla `--coverage`: el output termina en el resumen `Tests: N failed…` y nunca
imprime los `%`. Si corriste la suite completa (~74 min con pcov) para medir cobertura y volvió con ≥1 FAIL,
NO la vuelvas a correr a ciegas: primero arreglá/confirmá la falla (correr ESE archivo aislado para ver si ya
pasa en el working tree), y recién entonces re-lanzá el `--coverage`. Referencia del último hito: suite
completa **5849 passed / 0 fail**, **cobertura total 81.1 %** (app + todos los packages). Medir en background
(`run_in_background`), no en foreground: tarda >1 h.

**NO usar `pest --parallel`.** Las bases paralelas `logistics_test_test_1..4` NO tienen PostGIS (las
migraciones no crean la extensión; solo el init de la imagen la puso en `logistics_test`) → ~1.000 fallas
falsas `type "geography" does not exist`. La suite válida es la serial (igual que CI): `./vendor/bin/pest`.

**`could not translate host name "postgres"` en CI (host de la base, 2026-12-01).** CI corre los tests
NATIVO (sin Docker) con un servicio Postgres alcanzable por `127.0.0.1` (`ci.yml` job `test`:
`env: DB_HOST: 127.0.0.1`). El Docker LOCAL, en cambio, inyecta `DB_HOST=pgbouncer`/`DB_PORT=6432`, y PgBouncer
en modo transacción NO soporta el DDL de `migrate:fresh` → los tests deben ir directo a `postgres:5432`. Ese
bypass vive en `tests/bootstrap.php` (fijado en `phpunit.xml` como `bootstrap=`). **TRAMPA que costó varias
vueltas de CI (2349 fallas):** hardcodear `DB_HOST=postgres` en el bootstrap o en `phpunit.xml` con
`force="true"` pisa el `127.0.0.1` de CI → "could not translate host name postgres". **Regla:** el swap a
`postgres:5432` debe ser **CONDICIONAL** — solo si el entorno apunta a PgBouncer (`DB_HOST === 'pgbouncer'` o
`DB_PORT === '6432'` o vacío); cualquier otro host se RESPETA. `phpunit.xml` NO fuerza `DB_HOST`/`DB_PORT`
(solo `DB_CONNECTION`/`DB_DATABASE`); el host lo decide el bootstrap. CI ≠ Docker local: nunca clavar el host.
Ver [[pg-pgbouncer-gotchas]], [[works-on-fresh-docker]].

### Gotchas de Pest que rompen al escribir tests nuevos (arreglar a mano, sin adivinar)

- **`->toThrow(Throwable::class)` SIN calificar falla aunque la excepción SÍ se lance (2026-12-22).** En el
  contexto que Pest evalúa, un `Throwable::class` a secas NO resuelve a la interfaz global `\Throwable`, así que
  `toThrow` degrada a comparar el MENSAJE de la excepción contra el string "Throwable" → falla con *"Expected:
  <mensaje real> To contain: Throwable"* pese a que la excepción se lanzó. Fix: `->toThrow(\Throwable::class)`
  (o importar `use Throwable;`, o usar la excepción concreta). OJO: `->not->toThrow(Throwable::class)` NO sufre
  esto (la rama negada no resuelve la clase), así que ver otro test "pasar" con la forma negada no prueba nada.
  Caso real: `BusinessAccountFlowTest` (el agregado sí lanzaba; el assert estaba mal).
- **JOIN entre una columna `uuid` y una `varchar`/`text` → Postgres `operator does not exist: character varying
  = uuid` (2026-12-22).** Dos tablas del mismo contexto tiparon el MISMO id distinto (p. ej.
  `fleetops_refuels.vehicle_id` es `uuid` y `fleetops_vehicle_profiles.vehicle_id` es `string` PK). El fix
  seguro (sin tocar migraciones ya existentes, sirve con datos vivos) es comparar como TEXTO casteando el lado
  uuid: `->leftJoin('p', 'p.vehicle_id', '=', DB::raw('r.vehicle_id::text'))` y el filtro
  `->whereRaw('r.vehicle_id::text = ?', [$id])`. Ver [[postgres-uuid-comparison-safety]].
- **Un test de fecha/instante que pasa LOCAL (La_Paz) pero falla en CI (UTC) → el cast `datetime` escribe
  timestamptz SIN offset (2026-12-22).** Un `*Record` Eloquent con cast `datetime` sobre columna `timestampTz`
  formatea el valor SIN offset (`Y-m-d H:i:s`), así que Postgres lo interpreta en la zona de la SESIÓN. Con la
  sesión en UTC (CI) y la app en America/La_Paz, el instante se corre 4 h → p. ej. un `available_at` futuro se
  guarda en el pasado y el watchdog del outbox lo toma como "atascado" (OutboxWatchdogTest caso d). Fix:
  `protected $dateFormat = 'Y-m-d H:i:sP';` en el modelo (offset explícito → instante independiente de la zona
  de sesión). Para REPRODUCIR local el fallo de CI: correr pest con la sesión en UTC
  (`docker compose run ... -e PGOPTIONS='-c timezone=UTC' --entrypoint ./vendor/bin/pest app <test>`). Ver
  [[eloquent-timestamptz-offset]].
- **Un helper de test aplicado al TIPO equivocado devuelve null → TypeError (2026-12-22).** Un helper que hace
  `$x->shipmentId` pensado para un `DeliveryCandidate` aplicado a un `ShipmentRecord` (modelo, que tiene `id`, no
  `shipmentId`) devuelve null por la magia de Eloquent → *"Return value must be of type string, null returned"*.
  Bug del TEST: armar el esperado con la propiedad correcta del tipo real (`(string) $model->id`), no reusar el
  helper del otro tipo. Caso: `AutoPlanDepartmentScopeTest`.
- **Dos tests nuevos que se CONTRADICEN sobre la misma semántica: gana el que coincide con el código + docblock
  (2026-12-22).** Un feature test esperaba que un feature flag SEMBRADO-pero-apagado cayera a su `$default`,
  pero el test UNITARIO de `evaluate()` (nombre explícito "is off when the master switch is disabled, whatever
  the rollout") + el docblock + el código decían lo contrario (apagado = kill-switch OFF; el default solo aplica
  a un flag INEXISTENTE). Resolver por evidencia: 3 fuentes vs 1 → arreglar el outlier (el feature test), sin
  tocar producción. No cambiar el código para contentar a UN test cuando el resto del diseño dice otra cosa.
- **422 "el id del dispositivo no puede estar vacío" (o user_id) en un test con `withoutMiddleware()`
  (2026-12-17).** Los endpoints de escaneo de `execution` (POD, carga, preparación, handoff, failed…) sacan el
  ACTOR (device + user) del token Sanctum (`ExecutionController::deviceId/userId`, ver
  [[scan-actor-from-sanctum-token]]), con respaldo al CUERPO (`device_id`/`user_id`) cuando no hay token. Un
  Coverage*Test que hace `withoutMiddleware()` NO tiene token → si el cuerpo tampoco trae `device_id`/`user_id`,
  `DeviceContext::of()` lanza 422. Es bug DEL TEST, no del controlador: agregar `device_id`/`user_id` al cuerpo
  (como ya hace el helper `handoffScanBody`), no tocar la ruta. Caso real: `CoverageCarrierHandoffResolveTest`
  posteaba el handoff sin el actor mientras los demás scans sí lo mandaban.
- **Correr UN archivo de test con el STACK ABAJO (contenedor one-off).** Levantar solo la DB y correr pest en un
  contenedor efímero que saltea el entrypoint:
  `docker compose up -d postgres pgbouncer valkey` y luego
  `docker compose run --rm --no-deps --entrypoint ./vendor/bin/pest app <ruta/al/Test.php>`.
  OJO PowerShell: `--entrypoint ""` (string vacío) lo DESCARTA PowerShell y el siguiente token (`app`) se toma
  como entrypoint → "no such service". Pasar SIEMPRE un binario real a `--entrypoint` (`./vendor/bin/pest`,
  `composer`), nunca `""`.
- **`UniqueConstraintViolationException` en un campo único derivado de un UUID v7** (p. ej.
  `fleet_vehicles_plate_unique` al crear 2 vehículos en un test): el UUID v7 lleva el timestamp en el PREFIJO,
  así que `substr($id, 0, N)` colisiona entre entidades creadas en el mismo milisegundo. Usar la COLA
  aleatoria: `strtoupper(substr(str_replace('-', '', $id), -6))`. Vale para plate/external_id/cualquier
  derivado. (Ver [[testing-coverage-filament-gotchas]].)
- **Lecturas que degradan a `null`**: varias queries devuelven `null` en el caso legítimo "no hay nada"
  (p. ej. `GetDriverRoute` solo retorna rutas ABIERTAS → null si la ruta quedó sin paradas pendientes). El
  test debe tratar `null` como el caso esperado, no asumir el objeto (si no: "read property X on null").
- **`fulfillment_mode` y enums string en minúscula**: el valor canónico es minúscula (`owned`/`fbd`/`dropship`);
  sembrar `'OWNED'` en un test revienta con `ValueError ... not a valid backing value`. Sembrar en minúscula.
- **Floats por acumulación** (distancias): comparar con `toEqualWithDelta($esperado, 1.0)`, no `===`.
- **`assertSent`/payload `(object)`**: un payload enviado como `(object)` es stdClass, no array; castear
  `(array) ($body['payload'] ?? [])` antes de leerlo.
- **`->skip(config(...), 'motivo')` ROMPE con "Target class [config] does not exist"**: el argumento del
  `->skip()` se evalúa en tiempo de COLECCIÓN (app sin bootear), y `config()` necesita el container. Fix:
  pasar un CLOSURE que se evalúa al correr → `->skip(fn (): bool => config('x') !== 'y', 'motivo')`. OJO:
  `env(...)` en skip NO rompe (lee `$_ENV` sin container); solo `config()`/helpers que resuelven del container.
- **Pint `no_blank_lines_after_phpdoc`** en tests Pest: un docblock de archivo (`/** ... */`) colocado entre
  los `use` y el primer `it(`, con una línea en blanco antes del `it(`, se marca. Pint quita esa blanca
  (el docblock queda pegado al `it(`). Escribir el docblock del archivo SIN línea en blanco antes del primer
  `it(`, o como comentario `//`.
- **Un cambio de comportamiento INTENCIONAL rompe los tests que afirmaban el viejo — actualizarlos, no
  revertir (2026-11-13).** Cuando el dueño pide un cambio de regla (p. ej. POD sobre una entrega ya Delivered
  pasó de lanzar 422 a ser idempotente 200), los tests que esperaban el throw/422 van a FALLAR: eso es
  correcto, NO una regresión. Actualizar el test a la nueva conducta (y renombrar/reescribir el comentario
  que explica el porqué) en el MISMO cambio que el código. Confirmar que el único motivo del fallo es el
  cambio pedido (leer el diff del test), nunca "arreglar" el fallo volviendo el código atrás.
- **`WARN`/`risky` (`!` amarillo) de Pest = fallo del gate aunque el test "pase" (2026-11-13).** El job corre
  con `--fail-on-risky`, así que un test risky da exit ≠ 0 igual que un FAIL. El caso más común: Pest
  `->throwsNoExceptions()` **chocando con un `expect()` real** en el mismo test →
  *"This test is not expected to perform assertions but performed 1 assertion"*. `throwsNoExceptions()` declara
  que el test NO debe afirmar nada; si el cuerpo igual hace un `expect()`, es contradictorio. Fix: **quitar
  `->throwsNoExceptions()`** cuando hay una aserción real (esa aserción ya prueba el camino feliz, y si el SUT
  lanzara el test fallaría antes de llegar a ella). Dejar `throwsNoExceptions()` SOLO en tests sin ningún `expect`.
- **Leer el motivo COMPLETO de un risky/warn que Pest trunca** (sale `→ This t…`): correr con terminal ancho,
  `docker compose exec -T -e COLUMNS=400 app ./vendor/bin/pest <archivo> --filter="<nombre>"`. El `--log-junit`
  a `/tmp` a veces no escribe; `COLUMNS` es lo fiable.
- **Opciones de artisan en test llegan con su TIPO crudo, no como string (2026-11-13).** `$this->artisan('cmd',
  ['--drivers' => 2])` pasa el **int** `2`; por CLI la MISMA opción llega como **string** `'2'`. Un comando que
  lea la opción con `is_string($this->option($k)) ? ... : <default>` DESCARTA el int del test y usa el default
  → el test ve el comportamiento por defecto, no el pedido. Síntoma real (PR 75): el test pedía 2+1+1=4 usuarios
  pero contó 110 = exactamente los defaults 50+50+10. Fix en el COMANDO (no en el test): leer la opción cruda y
  aceptar escalar numérico, `$v = $this->option($k); is_numeric($v) ? (int) $v : $default;`. Regla general: un
  parser de opciones debe tolerar int Y string (programático vs CLI). Pista diagnóstica: si un conteo esperado
  sale igual a la suma de los defaults del `$signature`, las opciones no están llegando.
- **Test de Inertia `->component('X')` exige que el .vue EXISTA → pasa local, falla en CI (2026-12-16).**
  `AssertableInertia::component($value)` con el default `inertia.testing.ensure_pages_exist=true` (no hay
  `config/inertia.php`) hace `app('inertia.view-finder')->find($value)` y revienta con *"Inertia page component
  file [X] does not exist"* (`AssertableInertia.php:137`). Local (Windows) resuelve `resources/js/Pages/*.vue`
  y pasa; el job `test` del CI NO los resuelve aunque estén commiteados y pusheados → fallas falsas (caso real:
  `AppWebControllersTest` Home·Track/NotFound, `DriverControllersTest` Driver/Login·Driver/Today). **FIX: 2º arg
  `$shouldExist = false`** → `$page->component('Home', false)`. Salta SOLO el lookup del archivo (la guarda en
  `:133` no se entra); la aserción del NOMBRE del componente se mantiene. Es lo correcto en un test de BACKEND:
  la existencia del .vue es cosa del build de frontend (mismo espíritu que `$this->withoutVite()`). NO crear un
  `config/inertia.php` solo para esto. Ver [[ci-docker-vite-gotchas]].

### Fallas que SOLO salen con la suite COMPLETA (código de olas/agentes, 2026-12-22)

Verificado cerrando las olas 3/4 (el dueño corrió la suite y fue pegando gate por gate). Los gates acotados NO
las ven porque dependen de cargar todo el repo en un proceso o de booteos repetidos. Detalle y greps de
detección en [[pest-full-suite-gotchas]]. Chequearlas ANTES de dar una ola por cerrada:
- **`const` a nivel de archivo en `routes/console.php` → "Constant X already defined"** (la suite re-incluye las
  rutas por test; tumbó ~3400 tests). Fix: `if (!defined('X')) { define('X', ...); }`. En archivos de rutas,
  NUNCA `const` de nivel de archivo.
- **Helper global duplicado entre dos tests → "Cannot redeclare function f()"** (Pest carga todo en un proceso).
  Prefijo único por archivo. Detectar: `grep -rhoE "^function [a-z_]+\(" --include=*.php packages tests | sort | uniq -d`.
- **`it(...)->toThrow(X)` NO existe** (es de `expect()`), la cadena de test usa `->throws(X)`. `grep -rn "})->toThrow("`.
- **Método `private` que pisa uno `public` de `Illuminate\Console\Command`** (típico `fail()`) → fatal en
  `package:discover`/`filament:assets`. Renombrar el propio (`failPrecondition()`).
- **ApiContractTest da 500 en TODOS sus casos por CLAVE DUPLICADA en `openapi/v1.yaml`** (dos schemas con el
  mismo nombre). pyyaml la dedup silenciosa y PASA; Symfony YAML (el de Spectator) la rechaza. Validar SIEMPRE
  con Symfony YAML y, al integrar snippets, verificar que el schema no exista ya. Ver [[openapi-contract-conventions]].
- **Tests de forma/firma "dejados para el final" que un cambio de feature rompe**: constructor con params nuevos
  (`ArgumentCountError`), factory estática con firma nueva, ReadModel con claves nuevas que rompen `->toBe([...])`
  exacto, y un DEFAULT conservador que cambia el veredicto (B1 `minConfidence=1.01` inalcanzable → en el helper
  del test pasar `minConfidence: 0.0`, NO bajar el default de prod). Actualizar el test a la conducta nueva.

### Correr los gates sin PHP en el host (contenedor efímero)

Si el host no tiene PHP/composer pero SÍ docker (y el dueño pidió "fix all" de un gate de CI = excepción a
[[no-docker-unless-asked]]): instalar vendor una vez con `composer:2` y correr los binarios con `php:8.4-cli`.
**OJO: `composer:2` hoy trae PHP 8.5 → PHPStan da falsos positivos que CI (8.4) no ve** (`chr int<0,255>`,
`offsetAccess`). El veredicto válido de PHPStan sale bajo `php:8.4-cli`. Pint es tolerante a versión. Receta
completa en [[docker-php-version-for-gates]]. En Git Bash prefijar `MSYS_NO_PATHCONV=1` al `docker run -v`.

### Pint a mano (el dueño suele prohibir docker)

Reglas reales en [[pint-rules-by-hand]]. Las que más fallan al escribir docblocks: `phpdoc_align` es
**vertical** → con `@param` y `@return` en el mismo grupo, `@param` lleva **dos** espacios (`@param  tipo $var`)
para alinear la columna de tipo con `@return`, y la variable se alinea a la columna del tipo más ancho del
grupo. `@param`/`@return` van JUNTOS (sin línea ` *` en blanco entre ellos). Verificar contra un archivo de
`origin/production` que ya pase, columna por columna.

## Local ≠ CI: por qué un test pasa en un lado y falla en el otro

Tres causas verificadas (2026-11-14/15). Mirarlas ANTES de tocar el código de producción:

1. **Variables del container que `phpunit.xml` no fuerza.** El container define `APP_ENV=local`,
   `CACHE_STORE`, etc. como variables de proceso y un `<env>` sin `force="true"` NO las pisa. Síntoma real:
   `fillForm()` de Filament no llenaba nada ("Component has errors: data.x required") solo en local, porque
   `fillFormDataForTesting` sale sin hacer nada si `app()->runningUnitTests()` es false. Fix aplicado:
   `<server name="APP_ENV" value="testing" force="true"/>` + `<env ... force="true"/>`. Siguen SIN forzar:
   `CACHE_STORE`, `QUEUE_CONNECTION`, `SESSION_DRIVER`, `MAIL_MAILER`.
2. **Zona horaria.** Container en `America/La_Paz` (PHP y sesión de Postgres); CI en UTC.
   - Unit sin bootstrap: `new DateTimeImmutable('2026-11-10 18:00')` cambia de instante según la máquina →
     escribir siempre el desplazamiento (`'… +00:00'`).
   - Columna `timestamp` SIN zona (`created_at`/`updated_at`): guarda reloj de pared y Postgres lo lee en la
     zona de su sesión. El esperado se calcula igual:
     `select extract(epoch from ?::timestamp::timestamptz)::bigint`.
   - Columna `timestamptz` escrita por Eloquent: el cast `datetime` formatea SIN desplazamiento
     (`Y-m-d H:i:s`) y la base lo interpreta en la zona de su sesión → fecha corrida 4 h si el valor venía
     en UTC. Fix en el modelo: `protected $dateFormat = 'Y-m-d H:i:sP';` (hecho en `TrackingRecord`). Es un
     bug REAL de datos, no solo del test: revisar otros `*Record` que reciban fechas de dispositivos.
3. **Un `pint --dirty` o un agente tocó el archivo mientras corría la suite**: re-correr ese archivo.

Depurar un test de Livewire/Filament que "no llena": test temporal con
`fwrite(STDERR, json_encode($t->get('data')))` antes y después de `fillForm`, y BORRARLO al terminar.

## Mapa de workflows (`.github/workflows/`)

| Workflow | Cuándo | Runner | Qué valida |
|---|---|---|---|
| `ci.yml` (jobs lint/test/assets/security/image) | PR y push a `dev`/`staging`/`production` | `ubuntu-latest` | Pint, PHPStan 8, Pest `--coverage --min=75`, build de assets, `composer audit` + `npm audit`, build de imagen `prod` |
| `ci.yml` job `staging-build` | PR → `staging` (solo ramas del repo, no forks) | self-hosted OCI | build de imágenes de staging (`scripts/staging/deploy.sh <env> build`) |
| `ci.yml` job `deploy-staging` | push a `staging` (solo ese ref), `needs` todos los anteriores | self-hosted OCI | build + migrate + up + smoke. Ver skill `staging-deploy` |
| `branch-policy.yml` | PR | `ubuntu-latest` | origen permitido (feature→dev→staging→production; hotfix/*) |

Si falla `staging-build` pero el resto del CI pasa, el problema está en el Dockerfile/compose de staging,
no en el código: reproducir con la skill `staging-deploy` (prueba local). Validar SIEMPRE los workflows
con actionlint antes de pushear (ver skill `staging-deploy`).

## Fin de línea (evita diffs fantasma)

`.gitattributes`: `* text=auto eol=lf` y `*.ps1 text eol=crlf`. Los `.sh` deben quedar LF (CRLF rompe el
`entrypoint.sh` en el contenedor: `bash\r`). En Windows `git config core.fileMode false` (NTFS sin bit de
ejecución → 755→644 falsos). Verificar: `git ls-files --eol <archivo>`.

## Gotchas PHPStan nivel 8 (recurrentes)
- `whereRaw()` y `new Expression()` exigen **literal-string**: `'lower('.$col.') like ?'` falla
  (`non-falsy-string given`). No hay cast que lo arregle: reescribir sin SQL crudo
  (`->where($col, 'ilike', $like)`, `whereColumn`, `whereExists` con el builder).
- Un caso nuevo en un enum (p. ej. un rol) rompe cada `match` exhaustivo: buscarlos todos antes.
- `DB::table()->first()` → tipar el método como `?\stdClass` (acceso a props de stdClass exento). NO
  `@return object{...}` (error return.type) ni `@var` temporal (dispara "immediate return" de Sonar).
- `bindec()`/binario → castear `(int)`.
- **Batch de patrones de las olas 0-6 (2026-12-02), todos mecánicos:**
  - **`getEloquentQuery()` de un Filament Resource con `->where('col', ...)`**: `parent::getEloquentQuery()`
    devuelve `Builder<Model>` genérico → doble error (return.type + "'col' given" en where). Fix: narrowear
    `/** @var Builder<XRecord> $q */ $q = parent::getEloquentQuery(); return $q->where('col', ...);`.
  - **`getTitle(): string` de una Page Filament que cae a `parent::getTitle()`** (devuelve `Htmlable|string`):
    NO `(string) parent::getTitle()` ("Cannot cast Htmlable to string"). Fix: `$t = parent::getTitle();
    return $t instanceof Htmlable ? $t->toHtml() : $t;` (import `Illuminate\Contracts\Support\Htmlable`).
  - **`new $classString($x)` con `$classString` LITERAL conocida tras `class_exists`**: PHPStan infiere el tipo
    concreto → un `instanceof Query` posterior es "always true". Quitar el instanceof redundante (el runtime ya
    está protegido por el `class_exists`).
  - **`$x?->prop ?? []` marcado "nullsafe innecesario en lado izq de ??"** (rule `nullsafe.neverNull`, falso
    positivo sobre property + `??`; el method-call `$x?->m() ?? []` NO lo dispara): reescribir con check
    explícito `$x !== null ? $x->prop : []`. No cambiar `?->` por `->` a ciegas: si el objeto es nullable en
    runtime, `->` crasha.
  - **`array_values($x)` sobre algo que YA es `list<>`** (p. ej. tras `usort` de un array construido con `[]=`):
    "call has no effect" → quitar `array_values`.
  - **`MAP[$key] ?? 'default'` donde `$key` quedó acotado por una guarda previa a una clave que el mapa SIEMPRE
    tiene** (ej. `if ($type !== 'repair') return;` + `const MAP = ['repair' => ...]`): "offset always exists" →
    quitar el `?? 'default'`.
  - **Extender un contrato de dominio** (método nuevo en una interfaz) deja incompletos los `new class implements
    X` de tests → fatal en runtime que PHPStan NO atrapa. Ver [[new-package-composer-lock]] (sección stubs).
- **Método de repositorio cuyo resultado cambia entre llamadas con el MISMO argumento → `@phpstan-impure`
  (2026-11-13).** PHPStan 8 asume que una función pura con los mismos args devuelve lo mismo, así que
  "narrowea" tras un `if ($repo->findByX(...) === null)` y luego marca "always null"/"always true" en una
  segunda llamada. Si el estado puede cambiar entre llamadas (p. ej. el backfill crea el producto y luego
  `findByCanonicalSku` lo vuelve a buscar para publicarlo, o un repo con outbox), anotar el método del
  CONTRATO con `@phpstan-impure` y documentar el porqué. No usar `@var`/casts para tapar el falso narrowing.
- **El error de PHPStan "always null / Cannot access property on null" puede ser un fantasma de la caché de
  resultados.** Antes de reescribir la lógica por un error que contradice lo que ves (p. ej. "never null" en
  una propiedad que el código deja como null-safe), confiar en el ÚLTIMO error tras limpiar la caché; no
  oscilar entre `?->x` y `->x` según errores de corridas distintas.
- **`Cannot access property $x on T|null`: respetar el TIPO del getter, no el comentario de invariante
  (2026-11-13).** Un getter tipado `?Odometer` accedido con `->km` falla aunque un comentario diga "una salida
  abierta SIEMPRE lleva su odómetro". Fix: `?->` + guard (`$v = $x->getter()?->prop; if ($v === null) return;`),
  no castear ni confiar en el invariante. Caso: reactor `CloseDepartureOnRouteClosed` (fleetops).
- **`Method Redis::pipeline() invoked with 1 parameter, 0 required` (2026-11-13).** `Illuminate\Redis\
  Connections\Connection` (abstracto) NO declara `pipeline()`; PHPStan lo resuelve por `__call` al stub de
  phpredis `\Redis::pipeline()` (0 params). El método real `pipeline(?callable $callback = null)` vive en
  `Illuminate\Redis\Connections\PhpRedisConnection`. Fix: narrowing a esa clase concreta con el patrón del repo
  `assert($conn instanceof PhpRedisConnection)` (tras `Redis::connection(...)`, que PHPStan tipa como el
  abstracto). **Y alinear el doble de test**: `Mockery::mock(PhpRedisConnection::class)`, NO el abstracto, o el
  `assert` lanza en los tests (caso `tests/Support/FakeMetricsRedis.php`). Mismo criterio para Predis.
- **`Call to an undefined method ConnectionInterface::getDriverName()` (2026-11-13).** `getDriverName()`,
  `getConfig()`, `getPdo()` viven en el `Illuminate\Database\Connection` CONCRETO, no en la interfaz. Tipar el
  parámetro/propiedad como `Connection` (DatabaseManager::connection() ya lo devuelve), no `ConnectionInterface`.
- **`array_chunk($x, $n)` → "Parameter #2 $length expects int<1, max>, int given" (2026-11-13).** PHPStan no
  sabe que `$n >= 1`. Fix: `array_chunk($x, max(1, $n))`.
- **`cast.string` "Cannot cast array|bool|float|int|string to string" en `(string) $this->option('x')`
  (2026-11-13).** Un option de artisan es `array|bool|string|null`. Usar `is_string()` como guard en vez de
  castear: `$v = $this->option('x'); if (!is_string($v) || trim($v) === '') { ... }`.
- **`Cannot access property $x on T|null`: respetar el TIPO del getter, no el comentario de invariante
  (2026-11-13).** Un getter tipado `?Odometer` accedido con `->km` falla aunque un comentario diga "una salida
  abierta SIEMPRE lleva su odómetro". El fix no es castear ni confiar en el invariante: usar `?->` y un guard
  explícito (`$v = $x->getter()?->prop; if ($v === null) { return; }` y aplicar la regla de negocio —p. ej.
  `max()`— solo cuando el valor se conoce). Caso real: reactor `CloseDepartureOnRouteClosed` (fleetops).
- **Un bump de `laravel/framework` (minor) destapa errores PHPStan NUEVOS por tipos más estrictos
  (2026-11-13, 13.35→13.40).** No son regresión tuya: el bump endurece firmas. Los recurrentes:
  - `(string) $this->argument('x')` / `$this->option('x')`: `argument()`/`option()` devuelven
    `array|bool|float|int|string|null`; castear a string falla por el `array`. Fix: `$v = $this->argument('x');
    is_string($v) ? $v : ''` (o un helper privado `stringOption()` si hay varios).
  - `round($event->time, 2)` con `time` nullable → `round($event->time ?? 0.0, 2)`.
  - `$this->container->make(X)` en un Seeder: `$container` es `?Container` → usar `app(X::class)` (no-null, tipado
    por larastan).
  Tras `composer update laravel/framework --with-all-dependencies`, correr PHPStan y barrer estos patrones.
- **Advisory de seguridad de un paquete = `composer update <pkg> --with-all-dependencies`, NO editar el lock a
  mano** (el lock trae ref/dist + content-hash; cambiar la versión a mano rompe el checksum de `composer install`).
  Si el constraint del composer.json ya permite la versión parcheada (p. ej. `^13.17` admite 13.40), NO se toca
  composer.json, solo se regenera el lock con composer. Verificar con `composer audit --locked`.
- **`nullsafe.neverNull` — "Using nullsafe property access `?->x` on left side of ?? is unnecessary. Use -> instead"
  (2026-11-17).** En `$obj?->prop ?? $default`, el `??` ya usa semántica `isset` y suprime el acceso a propiedad
  sobre null (`null->prop ?? 0` devuelve 0 sin error). Con una propiedad NO-nullable, el `?->` es redundante ahí.
  Fix: quitar solo el `?->` del lado IZQUIERDO de `??` → `$obj->prop ?? $default`. OJO: NO toca el `?->` del lado
  DERECHO (`$a ?? $obj?->prop` es válido) ni los `?->` que no terminan en `??`. Casos: `RecordCarrierHandoffHandler`,
  `RecordStoreDropHandler` (`$leg?->seq ?? 0` → `$leg->seq ?? 0`).
- **`property.notFound` "Access to an undefined property object::$x" sobre filas del query builder (2026-11-17).**
  Un método que devuelve `$this->connection->table(...)->get([...])->all()` tipado `@return list<object>` hace que
  `->seq`, `->from_node_id`, etc. fallen (object no declara props). Fix: tipar `@return list<\stdClass>` (acceso a
  props de `stdClass` exento, mismo criterio que `?->first()`). Caso: `DbShipmentItineraryReader::legs()`.
- **`arrayValues.list` "Parameter #1 $array (list) of array_values is already a list" (2026-11-17).** PHPStan ya
  infiere `list` (p. ej. tras `usort`, que reindexa, o un `@param list<...>`): el `array_values()` no hace nada.
  Fix: devolver el valor directo (`return $legs;`). NO aplica cuando viene de `Collection->all()` (ahí las claves
  no son `list` garantizado y `array_values` es legítimo). Caso: `ShipmentItinerary::sortedUnique()`.

## Gotchas de warnings de `composer dump-autoload` / git (no fallan el gate pero el dueño los quiere en cero)
- **PSR-4 "does not comply" por clases helper co-ubicadas en archivos de test** (fakes/stubs/excepciones
  simuladas definidas INLINE en un `*Test.php` Pest, namespace global): composer las saltea del classmap
  optimizado (los tests igual corren porque Pest carga el archivo). Fix: mover cada clase doble a su PROPIO archivo
  con el namespace PSR-4 correcto (`Logistics\<Ctx>\Tests\Feature|Unit`), nombre = clase, y `use` en el test. El
  archivo nuevo NO debe terminar en `Test.php` (si no PHPUnit lo toma como test).
- **git "dubious ownership" en el contenedor** (`fatal: detected dubious ownership in repository at
  '/var/www/html'`): el bind-mount tiene dueño del host ≠ usuario del contenedor. Fix a nivel imagen (cubre todo,
  incluso `docker compose run --entrypoint composer`): `RUN git config --system --add safe.directory /var/www/html`
  en el Dockerfile, y además en el entrypoint por si la imagen no se reconstruyó.
- **Test aleatorio intermitente (flaky)**: un test que genera un valor con CSPRNG y lo valida (p. ej.
  `VoucherCode::generate()` → `fromString()`) falla ~X% de las corridas por un bug que solo dispara con ciertos
  valores. El fix es doble: (1) arreglar el bug, (2) agregar un **roundtrip exhaustivo** (p. ej. 1000 iteraciones)
  que lo haga DETERMINISTA (pasa siempre o falla siempre), no dejarlo al azar del generador. Bug real visto:
  `str_replace(['DT-','-'], '', $code)` removía TODAS las ocurrencias de `'DT-'`, no solo el prefijo (si el primer
  bloque terminaba en `DT`) → usar los grupos de captura del regex, no `str_replace`.

Relacionado: memoria [[ci-quality-gates-playbook]], [[project-rules]].
