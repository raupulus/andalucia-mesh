# Registro de Personalizaciones sobre Software de Terceros

Este documento registra todas las adaptaciones, parches y plantillas personalizadas que se aplican sobre componentes o imágenes externas de terceros (como MeshView o PotatoMesh).

## Protocolo Obligatorio de Actualización

Al actualizar la versión de una imagen de terceros (ej. subir de etiqueta de versión en `compose.yaml`):
1. **Revisar este registro**: Comprobar cada personalización catalogada para la pieza afectada.
2. **Inspeccionar diferencias**: Extraer los archivos equivalentes de la nueva imagen y verificar si la funcionalidad personalizada sigue requiriendo adaptación o si ya ha sido incorporada upstream.
3. **Reaplicar parches**: Si sigue siendo necesaria, adaptar los archivos en el repositorio local bajo `integrations/<pieza>/` y verificar el montaje.
4. **Validación funcional**: Probar en navegador y API que las adaptaciones funcionan correctamente antes de dar por concluida la actualización.
5. **Actualizar este registro**: Anotar la fecha y la nueva versión en la tabla correspondiente.

---

## Catálogo de Personalizaciones

| ID | Pieza | Versión base | Archivos afectados | Descripción y motivo | Estado |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `CUST-01` | **MeshView** | `3.0.8` | `integrations/meshview/templates/chat.html`<br>`integrations/meshview/templates/net.html`<br>`integrations/meshview/compose.yaml` | **Horario 24 horas y zona horaria peninsular (`Europe/Madrid`) con fecha europea (`DD/MM/YYYY`), y protección anti-scraped 404**: upstream viene con `hour12: true` y formato americano `MM/DD/YYYY`. Se montan las plantillas personalizadas como volúmenes de solo lectura (`:ro`) en el contenedor, escapando la interpolación de enlaces para evitar que rastreadores estáticos extraigan variables de template literals (`${...}`) como rutas literales. | Activo |
| `CUST-02` | **PotatoMesh** | `1.0.0` | `integrations/potatomesh/compose.yaml`<br>`integrations/potatomesh/.env.example` | **Desactivación obligatoria de federación (`FEDERATION=0`)**: PotatoMesh activa por defecto la federación peer-to-peer si no se declara la variable. Se asegura `FEDERATION=0` tanto en el bloque `environment` del `compose.yaml` como en `.env` para garantizar aislamiento absoluto sin anuncios salientes. | Activo |
| `CUST-03` | **MeshConfig** | `658f461` | `integrations/meshconfig/compose.yaml`<br>`integrations/meshconfig/custom/*`<br>`integrations/meshconfig/configs/*` | **Interfaz visual Material según DESIGN.md, asistente en 4 pasos, estándar SFNarrow y QR oficial**: la imagen base upstream se construye sin alterar a partir del repositorio oficial anclado al commit `658f461`. Las personalizaciones (diseño accesible, selección de provincias andaluzas, generador de QR dinámico y buenas prácticas de red) se montan como volúmenes de solo lectura (`:ro`). | Activo |
| `CUST-04` | **PotatoMesh** | `1.0.0` | `integrations/potatomesh/views/layouts/app.erb`<br>`integrations/potatomesh/compose.yaml`<br>`integrations/potatomesh/.env.example` | **Indicador visual de retención en la barra de navegación (navbar) y menú móvil**: PotatoMesh no expone de serie el período de retención a los usuarios del mapa. Se monta la plantilla `app.erb` como volumen de solo lectura con un badge configurable (`RETENTION_BADGE`, por defecto `Nodos: 7d · Chat: 3d · Trazas: 2d`) tanto en el navbar principal de escritorio (`.site-nav`) como en el menú desplegable móvil (`.mobile-nav`), indicando claramente el margen de histórico visible sin alterar la lógica de negocio ni dependencias externas. | Activo |
| `CUST-05` | **PotatoMesh** | `1.0.0` | `integrations/potatomesh/views/layouts/app.erb`<br>`integrations/potatomesh/public/assets/js/snm-custom.js`<br>`integrations/potatomesh/compose.yaml` | **Desactivación de trazas por defecto en la carga inicial (compatible con CSP estricta de `1.0.0`)**: PotatoMesh inicializa siempre visibles las líneas de traceroutes (`traceLinesVisible = true`), saturando el mapa de polígonos. Se carga el script estático externo `/assets/js/snm-custom.js` (montado `:ro`, servido desde `'self'` para respetar la cabecera `Content-Security-Policy` de `1.0.0`) con un `MutationObserver` que desactiva inicialmente el botón de trazas (`.legend-toggle-traces`), permitiendo activarlas bajo demanda. | Activo |
| `CUST-06` | **PotatoMesh** | `1.0.0` | `integrations/potatomesh/public/assets/js/app/main/constants.js`<br>`integrations/potatomesh/compose.yaml`<br>`infrastructure/nginx/sites/snm-potatomesh.conf` | **Control de consumo de DOM y RAM en navegadores cliente**: el dashboard `/` y `/nodes` generaban >27.900 nodos DOM y disparaban 30–76 peticiones de backfill histórico (`?before=`) en segundo plano que superaban 1–3 GiB RSS en clientes. Se monta `:ro` `constants.js` con `NODE_TABLE_RENDER_CAP = 100` (manteniendo intacto el botón nativo «Show all N nodes») y en Nginx se responde `200 []` a la paginación hacia atrás (`?before=`) en `/api/(messages|positions|telemetry|traces)`, conservando completa la 1.ª página reciente, el catálogo completo de `/api/nodes` (7d), los deltas en vivo (`?since=`), el SSE (`/api/events`) y las fichas `/api/nodes/:id`. | Activo |

---

## Detalle Técnico de las Modificaciones

### CUST-01 — Formato de Fecha y Hora en MeshView (Chat y Net)

* **Problema upstream**: MeshView utiliza en el cliente JavaScript `date.toLocaleTimeString([], { hour12: true })` y concatena `(month+1)/date/year`. En España esto produce confusión al mostrar `12:07:08 a. m.` para la medianoche (confundiéndose con las 12 del mediodía) y fechas como `10/08/2026` para el 8 de octubre (pareciendo 10 de agosto).
* **Solución aplicada**:
  En `chat.html` y `net.html`:
  ```javascript
  const formattedTime = date.toLocaleTimeString("es-ES", {
      timeZone: "Europe/Madrid",
      hour: "2-digit",
      minute: "2-digit",
      second: "2-digit",
      hour12: false
  });
  const formattedDate = date.toLocaleDateString("es-ES", {
      timeZone: "Europe/Madrid",
      day: "2-digit",
      month: "2-digit",
      year: "numeric"
  });
  const formattedTimestamp = `${formattedTime} - ${formattedDate}`;
  ```
* **Montaje en `compose.yaml`**:
  ```yaml
  volumes:
    - /srv/meshview/datos/config:/etc/meshview:ro
    - /srv/meshview/datos/logs:/var/log/meshview
    - ./templates/chat.html:/app/meshview/templates/chat.html:ro
    - ./templates/net.html:/app/meshview/templates/net.html:ro
  ```

---

### CUST-02 — Desactivación de Federación en PotatoMesh

* **Problema upstream**: PotatoMesh activa por defecto la federación (`ENV.fetch("FEDERATION", "1")`), anunciándose a otros peers remotos y realizando crawling periódico hacia instancias externas en internet.
* **Solución aplicada**:
  En `compose.yaml`:
  ```yaml
  environment:
    - FEDERATION=0
  ```
  Y en `.env` de producción (`/srv/potatomesh/.env`):
  ```ini
  FEDERATION=0
  ```

---

### CUST-03 — Adaptación Visual, SFNarrow y Buenas Prácticas en MeshConfig

* **Problema upstream**: `pdxlocations/meshconfig` upstream presenta una interfaz densa de desarrollador sin asistente guiado, orientada a presets norteamericanos (LongFast / BayMesh) con saltos elevados e intervalos de telemetría agresivos no adaptados a la normativa europea ni a las buenas prácticas de Andalucía Mesh.
* **Solución aplicada**:
  1. Construcción directa de la imagen Docker upstream a partir de `https://github.com/pdxlocations/meshconfig.git` anclada estrictamente al commit `658f46111da28d4444e45ab3eacd89fd53cc2ab3`.
  2. Montaje de plantillas visuales limpias ([`DESIGN.md`](DESIGN.md)) con modo claro y oscuro, tipografía `Space Grotesk` y asistente guiado en 4 pasos.
  3. Integración del preset estándar **SFNarrow** por defecto (EU_868, BW 62.5 kHz, SF 7, CR 5, Slot 4), selector de potencia TX (27 dBm y 8 dBm para módulos Ebyte E22P con PA), selector provincial normalizado sin acentos (`Cadiz`, `Sevilla`, etc.), buenas prácticas oficiales (`positionBroadcastSmartEnabled: false`, `positionFlags: 0`, NodeInfo cada 72h, posición 6h/72h, saltos 3/4) y generador de enlaces y códigos QR oficiales `https://meshtastic.org/e/#...`.
  4. Montaje en `compose.yaml`:
  ```yaml
  volumes:
    - ./configs:/usr/share/nginx/html/configs:ro
    - ./custom/index.html:/usr/share/nginx/html/index.html:ro
    - ./custom/styles.css:/usr/share/nginx/html/styles.css:ro
    - ./custom/configurador.js:/usr/share/nginx/html/configurador.js:ro
    - ./custom/qrcode.min.js:/usr/share/nginx/html/qrcode.min.js:ro
  ```

---

### CUST-04 — Indicador de Retención en Navbar de PotatoMesh

* **Problema upstream**: PotatoMesh no indica en su interfaz el límite temporal de los datos cargados en el mapa y tablas, lo que genera incertidumbre sobre la frescura de los enlaces o la razón por la que ciertos nodos antiguos ya no aparecen.
* **Solución aplicada**:
  1. Extracción de la plantilla de layout oficial `/app/views/layouts/app.erb` de la versión `1.0.0`.
  2. Inserción de la variable configurable `RETENTION_BADGE` (por defecto `"Nodos: 7d · Chat: 3d · Trazas: 2d"`).
  3. Renderizado de un badge accesible y no intrusivo dentro de `.site-nav` (escritorio) y en el panel desplegable de `.mobile-nav` (móviles).
  4. Montaje de la plantilla y assets estáticos en `compose.yaml`:
  ```yaml
  volumes:
    - /srv/potatomesh/datos:/app/.local/share/potato-mesh
    - /srv/potatomesh/config:/app/.config/potato-mesh
    - ./pages:/app/pages:ro
    - ./views/layouts/app.erb:/app/views/layouts/app.erb:ro
    - ./public/assets/js/snm-custom.js:/app/public/assets/js/snm-custom.js:ro
    - ./public/assets/js/app/main/constants.js:/app/public/assets/js/app/main/constants.js:ro
  ```

### CUST-05 — Desactivación de Líneas de Trazas por Defecto en PotatoMesh

* **Problema upstream**: PotatoMesh inicializa siempre la variable interna `traceLinesVisible = true`, dibujando de inmediato todas las líneas de traceroute en el mapa en cada carga de página. Además, desde la versión `1.0.0` la cabecera `Content-Security-Policy` prohíbe scripts en línea (`script-src 'self' ... 'sha256-<importmap>'`).
* **Solución aplicada**:
  Se sirve el script externo [`integrations/potatomesh/public/assets/js/snm-custom.js`](../../integrations/potatomesh/public/assets/js/snm-custom.js) montado como `:ro` y cargado con `defer` desde `app.erb`. Detecta la clase `view-dashboard` / `view-map` en `<body>`, observa la inserción de `.legend-toggle-traces` y pulsa una sola vez para desactivarlo inicialmente, permitiendo al usuario reactivarlo manualmente en cualquier momento.

### CUST-06 — Acotación de DOM Inicial y Corte de Backfill Multipágina (`?before=`)

* **Problema upstream**: El cliente de PotatoMesh fija `NODE_TABLE_RENDER_CAP = 250` (generando ~14.160 nodos DOM solo en la tabla de nodos por la doble fila UX9) y lanza en segundo plano `backfillChatHistory()` y `backfillAllCollections()` paginando hacia atrás (`?before=`) hasta 7 días completos de mensajes, posiciones, telemetría y trazas. En redes activas esto dispara 30–76 peticiones `/api/*`, >27.900 nodos DOM en `/` y consumos de 0,8–3,3 GiB RSS en navegadores cliente.
* **Solución aplicada**:
  1. Montaje `:ro` de [`integrations/potatomesh/public/assets/js/app/main/constants.js`](../../integrations/potatomesh/public/assets/js/app/main/constants.js) con `NODE_TABLE_RENDER_CAP = 100` (el botón nativo «Show all N nodes» sigue funcionando bajo demanda y no se altera el `importmap` ni su hash CSP).
  2. En [`infrastructure/nginx/sites/snm-potatomesh.conf`](../../infrastructure/nginx/sites/snm-potatomesh.conf), la ubicación `~ ^/api/(messages|positions|telemetry|traces)$` responde `200 []` (`application/json`) únicamente cuando existe el parámetro `before=`, finalizando limpiamente `paginateCollection` tras la primera página reciente sin afectar al listado completo de `/api/nodes` (7d), a los deltas `?since=`, al SSE `/api/events` ni a las fichas individuales `/api/nodes/:id`.

---

> Creado: 2026-10-08 · Última revisión: 2026-12-30
