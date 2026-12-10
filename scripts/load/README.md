# Suite de load testing (k6) — endpoints calientes

Frente **B3** del roadmap [`docs/roadmap-3d-y-multicliente.md`](../../docs/roadmap-3d-y-multicliente.md)
("Carga y caos"): validar concurrencia y rendimiento **a escala / millones de registros** sobre los
endpoints más consultados de la plataforma. Es la única forma de verificar de verdad el objetivo
arquitectónico (CQRS + outbox + caché Valkey) bajo tráfico simultáneo.

[k6](https://k6.io) es una herramienta **aparte** de la app (no corre dentro de Docker de la
plataforma ni toca su código). Estos scripts solo le pegan a la API por HTTP.

> **IMPORTANTE — seguridad**
> - Apuntá **SIEMPRE a STAGING o local**. Nunca a producción sin permiso explícito del dueño.
> - **Ningún secreto ni PII vive en estos archivos.** La URL base, el token bearer y los ids de prueba
>   se pasan por **variables de entorno** (`-e CLAVE=valor`). El `data/ids.example.json` es solo una
>   plantilla con placeholders.
> - No commitees tokens ni ids reales. Copiá `data/ids.example.json` a `data/ids.local.json` para tus
>   datos de staging y mantenelo fuera del control de versiones.

---

## Qué mide cada escenario

| Archivo         | Tipo              | Para qué sirve                                                                 |
|-----------------|-------------------|--------------------------------------------------------------------------------|
| `hot-reads.js`  | Ramp-up por endpoint | Un `scenario` de k6 por endpoint caliente, en paralelo, con subida/meseta/bajada. Perfil elegible por `PROFILE`. |
| `spike.js`      | Pico (spike)      | Avalancha brusca de tráfico sobre la mezcla de lecturas; mide degradación y recuperación. |
| `soak.js`       | Sostenido (soak)  | Carga constante por varios minutos; detecta degradación lenta (memoria, caché fría, pools). |

### Endpoints cubiertos (lecturas calientes)

1. **GET `/api/v1/app/kpis/daily`** — KPIs del día. Ya cacheado en Valkey; el script cuenta los
   `X-Cache: HIT` (si el despliegue emite ese header) para **evidenciar el beneficio de la caché**.
2. **GET `/api/v1/app/plans`** — listado de planes con filtros `status` / `q` / `execution_status`
   (paginación opt-in con `per_page`).
3. **GET `/api/v1/app/deliveries/{shipmentId}`** — detalle de entrega.
4. **GET `/api/v1/app/vehicles/{vehicleId}/route`** — ruta del chofer (DriverRoute).
5. **Tracking público** — por defecto `GET /api/v1/channels/tracking/by-order/{reference}` (sin auth
   de usuario; según el despliegue puede pedir credencial de canal, ver `CHANNEL_TOKEN`).

El esqueleto es modular: la lógica por endpoint vive en `lib/endpoints.js`, los helpers HTTP y las
métricas en `lib/http.js`, y los umbrales/perfiles en `lib/thresholds.js`.

---

## Variables de entorno

| Variable               | Obligatoria       | Default                              | Descripción                                               |
|------------------------|-------------------|--------------------------------------|-----------------------------------------------------------|
| `BASE_URL`             | sí                | `http://localhost:8080`              | URL base de la API (staging o local). Sin slash final.    |
| `APP_TOKEN`            | sí (endpoints app)| vacío                                | Token bearer Sanctum (`appBearer`) de un usuario de prueba.|
| `CHANNEL_TOKEN`        | no                | vacío                                | Credencial del canal público, solo si el tracking la pide.|
| `SHIPMENT_ID`          | para detalle      | vacío                                | UUID de un envío de prueba.                               |
| `VEHICLE_ID`           | para ruta         | vacío                                | UUID de un vehículo de prueba.                            |
| `TRACKING_REFERENCE`   | para tracking     | vacío                                | Id externo del pedido o UUID (pedido/envío).              |
| `KPIS_DATE`            | no                | HOY (lo resuelve el server)          | Fecha `YYYY-MM-DD` para los KPIs.                         |
| `TRACKING_PATH`        | no                | `/api/v1/channels/tracking/by-order` | Ruta base del tracking público, por si cambia el despliegue.|
| `PROFILE`              | no (`hot-reads`)  | `smoke`                              | Perfil de ramp-up: `smoke` o `load`.                      |
| `PER_PAGE`             | no                | `20`                                 | Tamaño de página para `/plans` y listados.                |
| `PLANS_STATUS`         | no                | `published`                          | Filtro `status` del listado de planes.                    |
| `PLANS_EXECUTION_STATUS`| no               | vacío                                | Filtro `execution_status` (CSV admitido por la API).      |
| `PLANS_Q`              | no                | vacío                                | Búsqueda `q` (placa / chofer / nodo).                     |
| `PEAK_RPS` / `MAX_VUS` | no (`spike`)      | `200` / `400`                        | Iteraciones/seg en el pico y techo de VUs.                |
| `SOAK_RPS` / `DURATION`| no (`soak`)       | `50` / `10m`                         | Iteraciones/seg sostenidas y duración del soak.           |

Si falta un id, el endpoint correspondiente se **omite** (lo avisa por consola una vez) en vez de
fallar; así podés correr una prueba parcial sin tener todos los datos.

---

## Cómo obtener un token de prueba (staging/local)

No lo hardcodees. Pedilo al login de la app y exportalo a una variable de shell:

```bash
# Ejemplo contra local/staging. Usá un usuario de PRUEBA (ver seeders *@dismac.test).
APP_TOKEN=$(curl -s -X POST "$BASE_URL/api/v1/app/auth/login" \
  -H 'Content-Type: application/json' \
  --data '{"email":"chofer@dismac.test","password":"<pass-de-prueba>","device_name":"k6"}' \
  | python -c 'import sys,json; print(json.load(sys.stdin)["data"]["token"])')
```

(El shape exacto del login puede variar; ajustá el `python -c` al campo del token. Nunca guardes el
token en un archivo versionado.)

---

## Cómo correr

### Con el binario k6 (recomendado)

```bash
# Humo: valida credenciales y setup con poca carga.
k6 run \
  -e BASE_URL=https://staging.interno \
  -e APP_TOKEN="$APP_TOKEN" \
  -e SHIPMENT_ID=<uuid> -e VEHICLE_ID=<uuid> -e TRACKING_REFERENCE=<ref> \
  -e PROFILE=smoke \
  scripts/load/hot-reads.js

# Carga nominal (ramp-up → meseta de 50 VUs → ramp-down).
k6 run -e BASE_URL=... -e APP_TOKEN="$APP_TOKEN" -e PROFILE=load \
  -e SHIPMENT_ID=<uuid> -e VEHICLE_ID=<uuid> -e TRACKING_REFERENCE=<ref> \
  scripts/load/hot-reads.js

# Pico (spike).
k6 run -e BASE_URL=... -e APP_TOKEN="$APP_TOKEN" -e PEAK_RPS=200 \
  -e TRACKING_REFERENCE=<ref> -e SHIPMENT_ID=<uuid> -e VEHICLE_ID=<uuid> \
  scripts/load/spike.js

# Sostenido (soak corto).
k6 run -e BASE_URL=... -e APP_TOKEN="$APP_TOKEN" -e SOAK_RPS=50 -e DURATION=10m \
  -e TRACKING_REFERENCE=<ref> -e SHIPMENT_ID=<uuid> -e VEHICLE_ID=<uuid> \
  scripts/load/soak.js
```

### Con Docker (sin instalar k6)

k6 publica una imagen oficial. Se monta esta carpeta y se pasan las variables con `-e`:

```bash
docker run --rm -i \
  -v "$(pwd)/scripts/load:/load" \
  -e BASE_URL=https://staging.interno \
  -e APP_TOKEN="$APP_TOKEN" \
  -e SHIPMENT_ID=<uuid> -e VEHICLE_ID=<uuid> -e TRACKING_REFERENCE=<ref> \
  -e PROFILE=load \
  grafana/k6 run /load/hot-reads.js
```

Para spike y soak, cambiá el archivo final (`/load/spike.js`, `/load/soak.js`) y las variables de
ritmo (`PEAK_RPS`, `SOAK_RPS`, `DURATION`).

> **Red:** si la API corre en el mismo host en otro contenedor, usá la URL alcanzable desde el
> contenedor de k6 (por ejemplo `http://host.docker.internal:8080`, o la red de Docker Compose).
> Nunca apuntes a la base de datos de desarrollo ni a producción.

---

## Cómo leer los umbrales

Los `thresholds` (en `lib/thresholds.js`) son el **SLA de la prueba**. Si alguno se incumple, k6
termina con exit code distinto de cero (útil para un gate de CI o un game-day):

- **`http_req_duration`**: `p(95)<400ms`, `p(99)<800ms` global.
- **`http_req_failed`** y **`checks`**: tasa de error **< 1%**.
- **Por endpoint** (`lat_*` y `err_*`): latencias p95/p99 por endpoint y error < 1% cada uno. Las
  lecturas cacheadas (KPIs) tienen el umbral más exigente (`p(95)<150ms`) justamente para **demostrar
  el beneficio de la caché Valkey**.

Al final, `hot-reads.js` imprime un resumen con los p95 por endpoint, el % de checks OK y la cuenta de
`X-Cache: HIT` de KPIs. Ajustá los umbrales a la realidad del ambiente (un local flojo no da los
mismos números que staging) antes de usarlos como gate.

### Checks por respuesta

Cada petición valida:
- **status** esperado (`200`, y `404` tolerado donde un id de prueba podría no existir);
- **forma mínima** del cuerpo (envelope `{ "data": ... }`).

El contrato de error de la API es **RFC 7807** (`application/problem+json`, motivo en `detail` y
`error.message`); los scripts lo respetan al no tratar un `404` legítimo como caída.

---

## Estructura

```
scripts/load/
├── README.md              ← este archivo
├── hot-reads.js           ← escenario principal (un scenario por endpoint)
├── spike.js               ← pico brusco (ramping-arrival-rate)
├── soak.js                ← sostenido (constant-arrival-rate)
├── lib/
│   ├── http.js            ← env, cabeceras, GET con checks + métricas custom
│   ├── endpoints.js       ← un helper por endpoint caliente + mezcla ponderada
│   └── thresholds.js      ← umbrales (SLA) y perfiles de ramp-up
└── data/
    └── ids.example.json   ← plantilla con PLACEHOLDERS (copiar a ids.local.json)
```
