# Protocolo Operativo del Proyecto

Este documento define las normas operativas, la estructura del proyecto y el protocolo de documentación obligatorio para todos los colaboradores y agentes que trabajen en este repositorio.

## Estructura del Repositorio

Árbol verificado de directorios y ficheros del proyecto:

```text
.
├── .gitignore
├── AGENTS.md
├── CLAUDE.md
├── README.md
├── infrastructure/              host, nginx, postgresql, common/.env.example, deploy.sh, check-compose.sh
├── integrations/
│   ├── meshconfig/
│   ├── meshview/
│   ├── mosquitto/
│   └── potatomesh/
├── services/
│   ├── adaptador-potato/
│   ├── bot-discord/
│   ├── bot-telegram/
│   ├── chat-ws/
│   ├── detector-alertas/
│   ├── ingesta/
│   ├── portal/
│   ├── sync-peers/
│   └── webhooks/
└── docs/
    ├── analisis-tecnico/        (enlace local, ignorado por git: NO cargar, ver regla 14)
    ├── apis/
    │   └── README.md
    ├── deploys/
    │   └── README.md
    ├── future/
    │   └── README.md
    └── info/
        ├── README.md            índice maestro
        ├── architecture-map.md  mapa conceptual
        ├── overview.md          visión general
        ├── integration.md       contrato común entre piezas
        ├── deployment.md        requisitos, fases y orden de despliegue
        ├── decisiones-tecnicas.md
        ├── incidentes.md        registro de errores graves y post-mortem
        ├── DESIGN.md
        ├── COMPONENTS.md
        ├── commands.md
        ├── customizations.md    catálogo y registro de personalizaciones sobre imágenes de terceros
        ├── _MODULE_TEMPLATE.md
        ├── apis/
        ├── infrastructure/      README + 01-server, 02-postgresql, 03-nginx-dns, 04-operations
        ├── mosquitto/
        ├── meshview/
        ├── meshconfig/
        ├── potatomesh/          README + adaptador-potato, sync-peers
        ├── ingesta/             README + módulos 01–06
        ├── portal/              README + módulos 01–19 + pages/
        ├── detector-alertas/    README + módulos 01–03
        ├── bots-webhooks/       README + 01-bot-telegram, 02-bot-discord, 03-webhooks
        └── chat-ws/
```

*(Nota: los directorios locales efímeros `docs/planning/` y `docs/auditorias/` y el enlace local `docs/analisis-tecnico/` están excluidos del control de versiones mediante `.gitignore` y ningún fichero versionado debe enlazarlos).*

---

## Documentación

### Jerarquía de Verdad
1. **Código fuente real** (máxima autoridad sobre el estado del sistema).
2. **`docs/info/`** (documentación técnica VIVA y canónica).
3. **`AGENTS.md`** (normas operativas y mapa de arquitectura).
4. El resto.

> [!IMPORTANT]
> `docs/planning/`, `docs/future/` y `docs/auditorias/` **NUNCA** son fuente de verdad del estado actual del sistema.

### Cómo leer la documentación (obligatorio)

El repositorio contiene muchas aplicaciones independientes. **No se carga toda la documentación**: se lee solo lo que necesita la tarea.

1. **Siempre, al empezar:** este `AGENTS.md`. Nada más hasta saber en qué pieza se trabaja.
2. **Para ubicarse** (solo si hace falta): [`docs/info/README.md`](docs/info/README.md) (índice) o [`docs/info/architecture-map.md`](docs/info/architecture-map.md) (mapa).
3. **Para trabajar en una pieza:** solo sus documentos (tabla de abajo). Si se toca algo que otra pieza consume (MQTT, socket, vistas `api_*`, API, variables comunes, salud), se añade la sección correspondiente de [`docs/info/integration.md`](docs/info/integration.md), no el documento entero ni los de las otras piezas.
4. **Nunca de rutina:** los documentos de otras piezas, `docs/future/`, `docs/analisis-tecnico/` (regla 14), `archived/`.

### Qué leer según la tarea

| Tarea | Leer | No leer |
|---|---|---|
| Servidor, Docker, redes, PostgreSQL, Nginx, DNS, despliegue | `docs/info/infrastructure/` (solo el módulo afectado) | Servicios |
| Broker MQTT, usuarios, ACL | `docs/info/mosquitto/README.md` | Resto |
| MeshView | `docs/info/meshview/README.md` | Resto |
| MeshConfig | `docs/info/meshconfig/README.md` | Resto |
| PotatoMesh (instancia) | `docs/info/potatomesh/README.md` | Módulos de adaptador y sync si no se tocan |
| `services/adaptador-potato/` | `docs/info/potatomesh/adaptador-potato.md` | Resto |
| `services/sync-peers/` | `docs/info/potatomesh/sync-peers.md` | Resto |
| `services/ingesta/` | `docs/info/ingesta/README.md` + el módulo 01–06 afectado | Portal, detector, bots |
| `services/portal/` (web) | `docs/info/portal/README.md` + módulo 01–10, 15–19 afectado + su página en `docs/info/portal/pages/` + `DESIGN.md` y `COMPONENTS.md` si hay interfaz | Ingesta, detector, bots |
| `services/portal/` (API) | `docs/info/portal/11-public-api.md` + el módulo 12 o 13 afectado | Páginas, diseño |
| `services/portal/` (panel `/admin`) | `docs/info/portal/14-operator-panel.md` | Páginas, API |
| `services/detector-alertas/` | `docs/info/detector-alertas/README.md` + módulo 01–03 afectado | Portal, bots |
| `services/bot-telegram/`, `bot-discord/`, `webhooks/` | `docs/info/bots-webhooks/README.md` (núcleo común) + el módulo de esa aplicación | Las otras dos aplicaciones |
| `services/chat-ws/` | `docs/info/chat-ws/README.md` | Resto |
| Contrato entre piezas | La sección de `docs/info/integration.md` que cambia + los documentos de las piezas que lo consumen | El resto de secciones |
| Visión general o planificación | `docs/info/overview.md`, `docs/info/deployment.md`, `docs/info/business-rules.md` | Documentos de pieza |
| Cualquier cambio de comportamiento | La sección de `docs/info/business-rules.md` que lo afecte | El resto de secciones |

### Índice de `docs/info/` (para qué es cada archivo)

| Archivo | Para qué |
|---|---|
| [`README.md`](docs/info/README.md) | Índice maestro: piezas, enlaces y estado |
| [`business-rules.md`](docs/info/business-rules.md) | **Objetivos y reglas de negocio obligatorias** (regla 21). Se consulta la sección que afecte a la tarea |
| [`architecture-map.md`](docs/info/architecture-map.md) | Mapa conceptual: qué hay montado y cómo se comunica |
| [`overview.md`](docs/info/overview.md) | Visión general: qué se construye, decisiones, descartes, recursos y limitaciones |
| [`integration.md`](docs/info/integration.md) | Contrato común entre piezas: hosts, redes, MQTT, flujo `decoded`, socket, bases, vistas, API, salud, `.env` común, estructura del repositorio. Manda sobre los documentos de pieza |
| [`deployment.md`](docs/info/deployment.md) | Requisitos, fases, orden y dependencias de despliegue |
| [`decisiones-tecnicas.md`](docs/info/decisiones-tecnicas.md) | Decisiones deliberadas que no se deben «arreglar» |
| [`incidentes.md`](docs/info/incidentes.md) | Registro de errores graves, incidentes y análisis post-mortem |
| [`DESIGN.md`](docs/info/DESIGN.md) | Sistema visual del portal (solo para interfaz) |
| [`COMPONENTS.md`](docs/info/COMPONENTS.md) | Componentes de interfaz implementados (solo para interfaz) |
| [`commands.md`](docs/info/commands.md) | Comandos y scripts disponibles |
| [`customizations.md`](docs/info/customizations.md) | Catálogo y registro histórico de personalizaciones sobre software/imágenes de terceros |
| [`_MODULE_TEMPLATE.md`](docs/info/_MODULE_TEMPLATE.md) | Plantilla para documentar un módulo implementado |
| [`apis/README.md`](docs/info/apis/README.md) | Cómo se integran APIs de terceros |
| `infrastructure/` | Servidor (`01-server`), PostgreSQL (`02-postgresql`), Nginx y DNS (`03-nginx-dns`), operación y despliegue (`04-operations`) |
| `mosquitto/`, `meshview/`, `meshconfig/`, `chat-ws/` | Una ficha por pieza |
| `potatomesh/` | Instancia (`README`), `adaptador-potato.md`, `sync-peers.md` |
| `ingesta/` | Ficha + entrada y descifrado, decodificación y deduplicación, provincias y registros, persistencia y retención, vistas contrato, flujo `decoded` |
| `portal/` | Ficha + módulos web (01–10, 15–19), API (11–13), panel (14) y `pages/` (contenido de cada página pública) |
| `detector-alertas/` | Ficha + motor de reglas, catálogo de reglas, socket y persistencia |
| `bots-webhooks/` | Núcleo común (`README`) + Telegram, Discord y webhooks |

### Mapa de piezas → código → documentación

| Pieza | Código | Documentación |
|---|---|---|
| Infraestructura | `infrastructure/` | `docs/info/infrastructure/` |
| Mosquitto | `integrations/mosquitto/` | `docs/info/mosquitto/` |
| MeshView | `integrations/meshview/` | `docs/info/meshview/` |
| MeshConfig | `integrations/meshconfig/` | `docs/info/meshconfig/` |
| PotatoMesh | `integrations/potatomesh/` | `docs/info/potatomesh/README.md` |
| adaptador-potato | `services/adaptador-potato/` | `docs/info/potatomesh/adaptador-potato.md` |
| sync-peers | `services/sync-peers/` | `docs/info/potatomesh/sync-peers.md` |
| ingesta | `services/ingesta/` | `docs/info/ingesta/` |
| portal | `services/portal/` | `docs/info/portal/` (+ `DESIGN.md`, `COMPONENTS.md`) |
| detector-alertas | `services/detector-alertas/` | `docs/info/detector-alertas/` |
| bot-telegram, bot-discord, webhooks | `services/<nombre>/` | `docs/info/bots-webhooks/` |
| chat-ws | `services/chat-ws/` | `docs/info/chat-ws/` |

### Reglas Permanentes
1. **Documentar es parte de la tarea**: Ninguna tarea está terminada si su documentación no se actualiza EN EL MISMO COMMIT que el código.
2. **Jerarquía de verdad sobre el estado actual**: código > `docs/info/` > `AGENTS.md` > el resto. `docs/planning/`, `docs/future/` y `docs/auditorias/` NUNCA son fuente de verdad del estado.
3. **Discrepancia entre documentación y código**: Se corrige en el commit en que se detecta, no se anota para después.
4. **Ciclo de vida de módulos**:
   - Tocas un módulo → actualizas su `.md`.
   - Creas uno → lo creas desde `_MODULE_TEMPLATE.md` y lo indexas en `docs/info/README.md` y en `AGENTS.md`.
   - Eliminas uno → borras su `.md` y lo quitas de TODOS los índices.
5. **Pie de revisión obligatorio**: Todo archivo bajo `docs/`, en cualquier subdirectorio, termina con esta línea exacta, detrás de un separador `---`:
   `> Creado: YYYY-MM-DD · Última revisión: YYYY-MM-DD`
   La fecha de creación no se toca nunca; la de revisión se actualiza en el mismo commit que el documento.
6. **Estructura de fases/módulos en planificación**: Toda fase o módulo de una planificación empieza con una descripción y termina con un checklist `- [ ]`. `[x]` significa verificado funcionando y cumpliendo. Escribir el código no marca la casilla.
7. **Naturaleza efímera de planning y auditorías**: `docs/planning/` y `docs/auditorias/` son trabajo temporal de UN desarrollador (no compartido, no general, no existe en un clon nuevo). Ciclo: crear → trabajar → verificar → promocionar lo duradero → BORRAR. `archived/` es sala de espera hasta confirmar la implementación, no archivo histórico.
8. **Promoción obligatoria antes de borrar lo efímero**:
   - Comportamiento del módulo → `docs/info/<modulo>.md`
   - Decisión deliberada que alguien querrá «arreglar» → `docs/info/decisiones-tecnicas.md`
   - Trampa duradera → tabla de trampas de `AGENTS.md`
   - Cambio de arquitectura, rutas o comandos → `AGENTS.md`
   - Idea aplazada → `docs/future/`
   - Regresión → un test automatizado, no un documento
9. **Aislamiento en git**: Nada versionado puede enlazar a `docs/planning/` ni a `docs/auditorias/`. No se deben sacar del `.gitignore` por conveniencia puntual.
10. **Lectura dirigida**: Al trabajar en un módulo lees SOLO su `.md` (tabla «Qué leer según la tarea»). Si tocas frontend añades `DESIGN.md` y `COMPONENTS.md`. Si tocas una API de terceros añades `docs/apis/<api>/` en este orden: `README.md` → `00-fundamentos.md` + `ERRATAS.md` + `LIMITACIONES.md` → solo el dominio que necesites. No leas el resto de `docs/info/`, ni `docs/future/`, ni `archived/`, ni `src/`.
11. **Verificación real de APIs externas**: Nunca configures nada a partir de la especificación oficial de una API externa sin verificarlo con una petición real. Lo no comprobado se marca como no verificado (`⚠️ sin verificar`).
12. **Convención de idiomas**:
   - **En inglés:** todo lo que es estructura de código: nombres de vistas, tablas, columnas, variables (incluidas las de entorno), funciones, clases, métodos, claves JSON, topics, rutas, archivos y directorios de código, y mensajes de log.
   - **En español:** nombres de contenedores (y de su directorio en `services/` o `integrations/`), documentación, comentarios y textos de usuario.
   - Excepción: los campos de una API de terceros se leen tal como los envía.
13. **Atribución de autoría**: Nick `@raupulus`, email `public@raupulus.dev`. Sin firmas de agentes en commits, PRs ni documentación (nada de `Co-Authored-By`, «Generated with…» ni identificadores de sesión).
14. **`docs/analisis-tecnico/` no se carga**: es un enlace local (ignorado por git) al análisis técnico y la planificación original. Contexto histórico solamente: **no se lee al abrir sesión ni de rutina** (economía de tokens). Solo se consulta si el usuario lo pide o si `docs/info/` no responde una duda concreta, y entonces se lee únicamente el archivo necesario. Lo que se rescate de ahí se promociona a `docs/info/`; nada versionado lo enlaza.
15. **Lectura al empezar una sesión**: solo `AGENTS.md`. El resto, según «Cómo leer la documentación» y «Qué leer según la tarea».
16. **Repositorio agnóstico y público**: nada versionado describe una instancia concreta (servidores, IP, proveedores, cuentas, credenciales, instancias o nodos privados de terceros). Lo de cada instancia va en `.env`, `peers.json` u otros archivos ignorados por git, con su `*.example` versionado con datos inventados.
17. **Identificadores documentados en español**: los nombres de vistas, columnas, variables o claves que aún aparezcan en español en `docs/info/` se traducen al inglés **antes** de implementarlos, actualizando en el mismo commit `docs/info/integration.md` y todos los documentos que los usen (regla 12). Los nombres de contenedores se mantienen.
18. **Sin CI ni registro de imágenes**: las imágenes propias se construyen en el servidor; las pruebas se ejecutan antes de etiquetar una versión. Repositorio principal en GitLab y copia en GitHub. Las copias de seguridad no forman parte del proyecto.
19. **Código tipado**: todo el código que el lenguaje permita va tipado (PHP: `declare(strict_types=1)`, tipos en parámetros, retornos y propiedades; Python: anotaciones completas comprobadas con `mypy --strict`; JS: JSDoc con tipos o TypeScript). Nada de tipos implícitos donde se puedan declarar.
20. **Código comentado**: todo el código lleva comentarios en español de España, con el formato estándar de cada lenguaje: PHPDoc en PHP, docstrings PEP 257 (estilo Google) en Python, JSDoc en JavaScript, comentarios `--` de cabecera en SQL y `#` en shell y YAML. Cada archivo, clase, función y método público se documenta; dentro del código se comenta el porqué, no lo obvio.
21. **Reglas de negocio obligatorias**: [`docs/info/business-rules.md`](docs/info/business-rules.md) define los objetivos y reglas del proyecto. Todo código y documento debe cumplirlas. Si una tarea las contradice, se para y se avisa; nunca se cambia una regla por iniciativa propia ni por comodidad de implementación. Solo el responsable del proyecto puede cambiarlas: entonces se actualiza **primero** `business-rules.md` (regla y fila en su historial con fecha), después el documento de la pieza y el código, en el mismo commit.
22. **Enlace canónico y subdominio de MeshView**: El enlace canónico oficial de MeshView es ESTRICTAMENTE `https://meshview.desdechipiona.es` (o `https://${MESHVIEW_DOMAIN}`). NUNCA inventar, generar ni usar `meshview.mesh.desdechipiona.es` ni subdominios de segundo nivel sobre `mesh.` (ver TR-01). En configuraciones y scripts, extraer siempre el dominio raíz base (`preg_replace('/^mesh\./', '', $projectDomain)` o `${PROJECT_DOMAIN#mesh.}`) si `MESHVIEW_DOMAIN` no estuviera explícitamente configurada.

### Disparadores
- **Cambias un objetivo o regla de negocio (solo si lo pide el responsable)** → `docs/info/business-rules.md` primero, con fila en su historial.
- **Modificas módulo** (campos, relaciones, lógica, rutas, contratos) → actualizar su `.md`.
- **Cambias un contrato público** → contrato documentado + comprobar qué clientes lo consumen antes de romperlo.
- **Integras o tocas API de terceros** → `docs/info/apis/<api>.md` enlazando a `docs/apis/<api>/`, sin duplicar el dato oficial.
- **Tocas frontend/estilos** → `DESIGN.md` y/o `COMPONENTS.md`.
- **Añades comando o script** → `commands.md`.
- **Añades o quitas directorios** → árbol de estructura de `AGENTS.md`.
- **Planificas** → fase en `docs/planning/` con descripción + checklist.
- **Cierras fase** → verificar, promocionar, borrar.
- **Surge una duda que bloquea o condiciona** → `docs/planning/dudas/`, y al resolverla la consecuencia va a `docs/info/`.
- **Te piden auditoría** → informe en `docs/auditorias/`; al cerrar todos los hallazgos, promocionar y borrar.
- **Idea decidida pero aplazada** → `docs/future/`, nunca `docs/info/`.

### Plantillas Canónicas

#### 1. Módulo (`docs/info/<modulo>.md`)
- Qué hace y qué NO hace
- Modelo de datos
- Flujos principales
- Puntos de entrada (con auth, permisos y límites)
- Dependencias en ambos sentidos
- Configuración (variables, valor por defecto y efecto)
- Trampas conocidas
- Tests que lo cubren
- Pendiente real

#### 2. Fase de Planificación (`docs/planning/<NN>-<fase>.md`)
- Objetivo
- Contexto y motivo
- Alcance (dentro / fuera explícito)
- Trabajo por módulo con checklist que incluya «documentación actualizada» y «tests»
- Criterio de cierre

#### 3. Duda (`docs/planning/dudas/D<NN>.md`)
- Identificador `D<NN>`
- Estado: `[ ] Pendiente | [x] Resuelta | [ ] Ignorada`
- Qué bloquea
- Contexto
- Opciones con implicaciones
- Respuesta
- Consecuencia aplicada (una duda resuelta no se borra sin promocionar su consecuencia a `docs/info/`)

#### 4. Auditoría (`docs/auditorias/<nombre>.md`)
- Cabecera: fecha, revisión del código, alcance y método
- Resumen por severidad (Crítico / Alto / Medio / Bajo)
- Hallazgos con ID estable `<PREFIJO>-C01`, estado, ubicación `fichero:línea`, qué pasa, CÓMO SE HA VERIFICADO, impacto, corrección propuesta
- No hallazgos relevantes
- Recomendaciones fuera de alcance no verificadas
*(Nota: una sospecha sin comprobación no es un hallazgo. Crítico es lo que rompe datos, seguridad o disponibilidad).*

#### 5. API de Terceros (`docs/apis/<api>/`)
- Cabecera con fuentes, fecha de descarga y fecha de verificación real.
- Estructura: `README.md`, `00-fundamentos.md`, `ERRATAS.md`, `LIMITACIONES.md`, `<dominio>.md`, `src/`.

---

## Trampas Conocidas

| ID | Módulo / Área | Trampa | Solución / Mitigación |
| :--- | :--- | :--- | :--- |
| `TR-01` | Infraestructura / DNS / SSL | Los certificados SSL gratuitos de Cloudflare (Universal SSL) solo cubren un nivel de subdominio (`*.dominio.tld`). Subdominios de segundo nivel con proxy naranja (`*.mesh.dominio.tld` como `meshview.mesh...`) fallan con error SSL de certificado no válido y NO EXISTEN en DNS. El enlace público oficial de MeshView es ESTRICTAMENTE `https://meshview.desdechipiona.es`. NUNCA usar ni generar `https://meshview.mesh.desdechipiona.es` (es una invención inexistente). | Usar SIEMPRE `https://meshview.desdechipiona.es` (o `${MESHVIEW_DOMAIN}`). En código y configs (PHP, shell, nginx), nunca concatenar `meshview.` + `${PROJECT_DOMAIN}` si este tiene prefijo (ej. `mesh.`). Extraer siempre el dominio base (`$rootDomain = (string) preg_replace('/^mesh\./', '', $projectDomain)` o `${PROJECT_DOMAIN#mesh.}`) de modo que el subdominio resultante sea siempre de un solo nivel: `meshview.desdechipiona.es`. |
| `TR-02` | Ingesta / Protobuf / Python | El campo `from` en `meshtastic.protobuf.mesh_pb2.MeshPacket` es una palabra reservada en Python. Acceder mediante `packet.from` o `packet.from_node` provoca `SyntaxError` o `AttributeError`. | Usar obligatoriamente `getattr(packet, "from", 0)` para lectura y `setattr(packet, "from", val)` para asignación. |
| `TR-03` | MeshView / Configuración | `meshview:3.0.8` requiere la directiva `tls_cert =` en la sección `[server]` de `config.ini` aunque no se utilice TLS internamente; de lo contrario `web.py` falla al iniciar con `KeyError: 'tls_cert'`. | Definir siempre `tls_cert =` vacío en la plantilla `plantilla/config.ini.plantilla`. |
| `TR-04` | Ingesta / aiomqtt / Python | En `aiomqtt>=2.0`, el parámetro para el identificador de cliente en `Client()` se denomina `identifier`, no `client_id` (utilizar `client_id` lanza `TypeError: Client.__init__() got an unexpected keyword argument 'client_id'`). | Pasar siempre `identifier="<nombre>"` al instanciar `aiomqtt.Client`. |
| `TR-05` | Nginx / Cloudflare SSL / Redirecciones | Si Nginx redirige incondicionalmente HTTP a HTTPS en el puerto 80 en el origen mientras Cloudflare conecta al origen por HTTP (puerto 80), se produce un bucle infinito de redirecciones (`ERR_TOO_MANY_REDIRECTS`). | Nginx en el host debe proxificar tanto el puerto 80 como el 443 a sus upstreams internos (Portal 8100, MeshView 8081, PotatoMesh 41447), manteniendo `location /.well-known/acme-challenge/` para Certbot. En Laravel además se confía en proxies (`$middleware->trustProxies(at: '*')`) y se fuerza HTTPS (`URL::forceScheme('https')`). |
| `TR-06` | Git / macOS / Sensibilidad a mayúsculas en .gitignore | Una regla no anclada `datos/` en `.gitignore` ignora silenciosamente directorios de código fuente con ese nombre en sistemas de ficheros insensibles a mayúsculas (como APFS en macOS para `app/Datos/`). | Anclar siempre las rutas locales de datos en la raíz con barra inicial (`/datos/`) y usar nombres en inglés para directorios de código (`app/Data/`). |
| `TR-07` | Detector / Python / Registro Dinámico | Los decoradores de registro como `@registrar` en submódulos solo se ejecutan cuando el módulo que contiene la clase es importado por el intérprete. Si el motor busca reglas en `REGISTRO_REGLAS` sin haber importado el paquete `reglas`, el diccionario estará vacío (`0 reglas activas`). | Asegurar `import detector.reglas` explícito en el módulo que orquesta la carga dinámica. |
| `TR-08` | Docker Compose / Rutas relativas en volúmenes | Al invocar `docker compose -f <ruta>` desde un directorio de trabajo distinto al del archivo compose, los volúmenes con rutas relativas (`./config`) se resuelven contra el directorio de trabajo actual (CWD) y no contra la ubicación del compose. | Usar rutas absolutas en scripts de despliegue (`${dir_path}/config`) o empaquetar la configuración dentro de la imagen (`/app/config`). |
| `TR-09` | Despliegue / Permisos / .env | Los archivos `.env` creados por scripts de superusuario como `set-role-password.sh` con permisos `0600` de root provocan `permission denied` cuando el usuario de despliegue invoca `docker compose`. | Asegurar propiedad `usuario:www-data` y permisos `0640` en los archivos de entorno de servicios en `/srv/<servicio>/.env`. |
| `TR-10` | Portal / SVG / Tooltip en mapa | Cajas con `overflow: hidden` o cálculo de `getBoundingClientRect()` relativo a contenedor externo provocan recorte en modales/tooltips posicionados de forma absoluta cerca de los límites inferiores/laterales (ej. provincias del sur en mapas interactivos como Cádiz o Granada). | Evitar `overflow: hidden` en el wrapper directo del SVG y calcular las coordenadas referenciadas a la caja inmediata, invirtiendo el eje si supera el ancho/alto del contenedor. |
| `TR-11` | Portal / Filament / Assets en Docker | En imágenes Docker de producción basadas en Laravel con Filament, si no se ejecuta `php artisan filament:assets` (o `filament:upgrade`) en el build o no se versionan los ficheros en `public/css/filament/` y `public/js/filament/`, el navegador devuelve 404 al cargar los estilos del panel `/admin/login`, mostrando el HTML en blanco y negro sin estilos. | Ejecutar `RUN php artisan filament:assets` en el `Dockerfile`, registrar `filament:upgrade` en `post-update-cmd` de `composer.json` y versionar los assets de `public/css/filament/`, `public/js/` y `public/fonts/`. |
| `TR-12` | PotatoMesh / SQLite / Tipos en SQL | En SQLite, cualquier número entero es estrictamente menor que cualquier cadena de texto (`INTEGER < TEXT` evalúa siempre a 1/TRUE por afinidad de tipos). Comparar un campo temporal entero (`rx_time` o `last_heard`) con `datetime(...)` (que devuelve texto `YYYY-MM-DD HH:MM:SS`) evalúa a verdadero para todas las filas, borrando toda la tabla en purgas periódicas. | Usar obligatoriamente `unixepoch('now', '-30 days')` (o `strftime('%s', ...)` convertido a entero) para comparar marcas de tiempo UNIX enteras en SQLite. |
| `TR-13` | Detector / Python / Fuga de variable en bucle y resolución espuria | En Python, una variable de bucle `for rule_id, rule in ...` persiste en el ámbito de la función. Si en una sección posterior se evalúa `sigue_activa` llamando a `rule.sigue_activa(...)` en lugar de la regla correspondiente a cada alerta (`active_rule`), todas las alertas del sistema se evalúan contra la última regla iterada (p. ej. `reboot-loop`), cerrándolas espuriamente con `cierre: condicion` en cada tick de 60 s. Además, al reabrir una alerta, no actualizar `abierta_en = ahora` provoca aleteo inmediato en reglas de ausencia (`infra-silent`, `gateway-offline`). | Usar variables de bucle con nombre unívoco (`timer_rule`), llamar siempre a `active_rule.sigue_activa` y actualizar `reciente.abierta_en = ahora` en cada reapertura. |
| `TR-14` | Portal / Meshtastic / Admin Remoto y PKI | Al emitir tramas de administración (`AdminMessage`) con `pki_encrypted = true` a través de la librería cliente a un nodo local físico, si el nodo local no tiene la clave pública del router objetivo en su `NodeDB`, el firmware rechaza localmente el paquete con código de enrutamiento 39 (`PKI_SEND_FAIL_PUBLIC_KEY`). Asimismo, en firmware v2.5+, cualquier orden de modificación de estado (`setConfig`, `setFavoriteNode`, `removeFavoriteNode`, `rebootSeconds`) exige negociar previamente `SESSIONKEY_CONFIG` (enum 8) para incluir el `session_passkey` de 8 bytes, o es rechazada con código 36 (`ADMIN_BAD_SESSION_KEY`). Por su parte, las tramas broadcast (`^all`) nunca generan ACK, provocando timeout de 60s en `queue.wait()` si se esperan de forma síncrona. | Gestionar de forma 100% automática bajo el capó: negociar `SESSIONKEY_CONFIG` en segundo plano si el nodo tiene clave pública en memoria, resolver inmediatamente las emisiones broadcast sin esperar ACK y formatear los rechazos de cobertura en lenguaje natural para el operador sin exponer toggles manuales ni jerga criptográfica. |
| `TR-15` | Portal / Laravel / PostgreSQL / Detección de Vistas (`hasTable` vs `hasView`) | En PostgreSQL, el método `Schema::hasTable('nombre')` de Laravel únicamente comprueba tablas base (`BASE TABLE`) y devuelve `false` si el objeto es una vista SQL (`VIEW`). En SQLite devuelve `true` para ambos, lo que enmascara el fallo en entornos locales. | Para comprobar vistas o tablas de contrato (`api_*`) de forma agnóstica se debe utilizar `Schema::hasTable($name) || Schema::hasView($name)`. |
| `TR-16` | Portal / Rutas / Assets Relativos en Herramientas Embebidas | Al servir una aplicación web estática o herramienta HTML (como `meshconfig`) bajo una ruta sin barra final (ej. `/configurador`), los navegadores resuelven las rutas relativas (`./styles.css`, `./configurador.js`) contra la raíz del dominio (`/styles.css`), provocando 404 y dejando la página completamente sin estilos ni interactividad JS. | El controlador debe inyectar `<base href="/configurador/">` y reescribir las rutas relativas locales a rutas absolutas (`/configurador/...`), además de registrar redirecciones defensivas en el router para peticiones a la raíz. |
| `TR-17` | Portal / MeshConfig / JS Bundle / Shims de Node (`process` y `Buffer`) | Al empaquetar librerías como `@meshtastic/core` (que internamente emplean utilidades de log o helpers con llamadas a `process?.version` o `process.cwd()`), la ausencia del objeto `process` en navegadores provoca `ReferenceError: process is not defined`, abortando silenciosamente la ejecución del módulo ES y dejando sin registrar funciones en `window` (`irAlPaso`, `setModo`, etc.). | En `build-configurador.js`, inyectar shims de Node (`os`, `path`, `util`, `buffer`), definir sustituciones en compilación (`process.version: '""'`, `process.cwd: '(() => "")'`), añadir banner con polyfill en el bundle generado y declarar defensivamente `window.process` en el HTML antes de cargar el módulo. |
| `TR-18` | Portal / MeshConfig / Suplantación de Identidad por volcado NodeDB | Al invocar `device.configure()` por Web Serial o BLE, el nodo Meshtastic vuelca por puerto serie todas las entradas cacheadas en su `NodeDB`. Para cada vecino, `@meshtastic/core` dispara `onUserPacket` y `onNodeInfoPacket`. Si el cliente actualiza el nombre del propietario (`owner`/`owner_short`) incondicionalmente sin verificar `packet.from`, la identidad del nodo propio es sobreescrita aleatoriamente por el último vecino volcado. | Indexar un `nodeInfoMap` por `node.num >>> 0`, resolver la identidad del nodo propio solo cuando `packet.from === estado.myNodeNum` o `packet.from === 0` (local), e ignorar cualquier paquete de usuario proveniente de nodos vecinos. Además, normalizar los enums numéricos Protobuf en el Live YAML para evitar falsos positivos en el diff. |
| `TR-19` | Adaptador Potato / Ingesta / Protobuf / Enum Role y config_pb2 | El enum `Role` de Meshtastic se encuentra definido en `meshtastic.protobuf.config_pb2.Config.DeviceConfig.Role`, no en `mesh_pb2`. Intentar acceder mediante `mesh_pb2.Config` lanza `AttributeError`. Además, en Protobuf `Role.CLIENT == 0`, por lo que una comprobación booleana `if user.role:` evalúa a `False` para cualquier nodo cliente estándar, asignando `None` y provocando que PotatoMesh mantenga su rol por defecto `CLIENT_HIDDEN`. Adicionalmente, `MapReport` está en `mqtt_pb2` con portnum 73 (`MAP_REPORT_APP`), no en `mesh_pb2` ni en portnum 72. | Importar siempre `config_pb2` y `mqtt_pb2`, resolver roles con `config_pb2.Config.DeviceConfig.Role.Name(user.role)` dentro de un bloque `try/except (ValueError, TypeError)` con fallback `"CLIENT"`, y mapear portnum 73 para `mqtt_pb2.MapReport`. |
| `TR-20` | Detector / Persistencia / PostgreSQL / Alertas abiertas tras reinicio | Si el detector de alertas se reinicia sin restaurar en memoria (`ciclo.alertas_abiertas`) las alertas activas de PostgreSQL, al reevaluarse una regla genera un nuevo ULID e intenta insertarlo. La tabla `alerta` tiene un índice único parcial `alerta_clave_abierta (regla, nodo) WHERE estado = 'abierta'`. La inserción falla con `duplicate key value violates unique constraint`, y si la persistencia marca la conexión como caída o reintenta indefinidamente en cabeza de cola (`cola_contingencia[0]`), la cola queda permanentemente bloqueada (Head-of-Line blocking), dejando de guardar alertas en DB mientras el socket UNIX las sigue emitiendo a los bots, lo que genera enlaces públicos con error HTTP 404 al no existir el ID en DB. | 1. Restaurar en arranque `ciclo.alertas_abiertas` desde `SELECT * FROM alerta WHERE estado = 'abierta'`. 2. En `_persistir_transicion_db`, comprobar si ya existe una alerta abierta para la clave y reutilizar su ID original antes de insertar. 3. Diferenciar errores de conexión de errores de datos SQL (`PostgresError`), descartando elementos no recuperables en el drenaje para no bloquear la cola. 4. En el Portal, soportar fallback de búsqueda por `transicion_id` en `AlertasController@show`. |
| `TR-21` | Portal / MeshConfig / TransportHTTP / Normalización de URL y Parpadeo de Estado | Al conectar a un nodo por WiFi en `/configurador` mediante `new TransportHTTP(host)`, pasar una IP o host plano sin esquema (`192.168.1.100`) hace que el navegador evalúe las peticiones de polling de forma relativa a `<base href="/configurador/">`, generando 404. Si además se fuerza prematuramente `connected = true` antes de la respuesta afirmativa de la radio, los errores de polling emiten `DeviceDisconnected`, alternando la UI cíclicamente entre conectado y desconectado ("parpadeo"), y dejando el bucle de polling huérfano en segundo plano si no se invoca `disconnect()` en el catch. Asimismo, en accesos bajo HTTPS los navegadores bloquean la conexión HTTP por Mixed Content. | Normalizar la URL anteponiendo `http://` o `https://` y eliminando rutas espurias, mantener el estado intermedio `'connecting'` en la UI, transicionar a conectado únicamente tras `DeviceConnected` o `onMyNodeInfo`, limpiar siempre mediante `disconnect()` ante fallos o timeout de seguridad (12s), persistir el último host en `localStorage` y advertir preventivamente en la UI si el portal se carga bajo HTTPS (Mixed Content). |
| `TR-22` | Portal / Docker Multicontenedor / Aislamiento de filesystem y carrera de arranque (`portal` vs `portal-tareas`) | `portal` (HTTP) y `portal-tareas` (`schedule:work`) corren en contenedores separados. Si una tarea programada compila ficheros en el overlayfs local (`public/cache/mapa/nodes.json[.gz]`) sin compartirlos, el contenedor HTTP sirve indefinidamente su primera copia congelada. Además, si `portal-tareas` hereda `AUTORUN_ENABLED=true`, ambos contenedores ejecutan `php artisan migrate --force` simultáneamente al desplegar. | Almacenar el payload compartido y su ETag en `Cache` (PostgreSQL `mapa:nodes_payload`) además de compartir el volumen `portal-mapa-cache:/var/www/html/public/cache/mapa`, y fijar `AUTORUN_ENABLED: "false"` + `depends_on: portal: condition: service_healthy` en `portal-tareas`. |
| `TR-23` | Portal / Umbrales / `CACHE_STORE=database` y preservación de calibraciones en producción | Con `CACHE_STORE=database`, `Cache::rememberForever('alert_thresholds_matrix', ...)` sobrevive al recrear contenedores: al añadir nuevos parámetros en código, la caché antigua persiste sin las claves nuevas y deja inputs vacíos en `/admin`. Por otro lado, usar `updateOrCreate` en `AlertThresholdSeeder::run()` destruye en producción los umbrales calibrados por el operador, y olvidar invalidar `Fuente::recordar()` (`api1:*`) mantiene semáforos viejos hasta 5 min / 24 h. | 1. Usar `firstOrCreate` en `AlertThresholdSeeder::run()` (reservando `forceResetDefaults()` solo al botón explícito de restablecer). 2. Versionar la clave de caché con `AlertThresholdRegistry::schemaHash()` e insertar automáticamente en DB las claves nuevas ausentes. 3. Rotar la semilla `alert_thresholds_cache_seed` en `Cache` e inyectarla en `Fuente::recordar()` y `MapaData` al guardar o restablecer umbrales. |
| `TR-24` | Detector / Instantáneas / Cierres espurios «RESUELTA» en el primer tick tras reinicio | Si `GestorInstantaneas` omite al serializar cualquier campo o cola temporal (`deque`) de `EstadoNodo`, `EstadoGateway` o `EstadoMotor`, al reiniciar `detector-alertas` las alertas abiertas se restauran desde PostgreSQL pero 60 s después, en el primer `Tick`, `sigue_activa()` lee `None` o colas vacías y emite falsas resoluciones (`✅ RESUELTA`) hacia bots y webhooks. | Serializar y restaurar en `GestorInstantaneas` (v2, retrocompatible con v1) el 100 % de los campos de `EstadoNodo`, `EstadoGateway` y `EstadoMotor`, protegido por un test automatizado que itera `dataclasses.fields()`. |
| `TR-25` | Docker Compose / Bind-mount de fichero inexistente convertido en directorio | Si un `compose.yaml` declara un bind-mount de fichero (ej. `${WEBHOOKS_CONFIG_HOST}:/app/config/webhooks.yaml:ro`) y la ruta no existe previamente en el host al ejecutar `docker compose up`, el demonio Docker crea automáticamente esa ruta como un **directorio** propiedad de `root:root`. Comprobar solo `if not ruta.exists():` evalúa a `False` y `ruta.read_text()` aborta en bucle con `IsADirectoryError`. | Mantener comentadas en `.env.example` las rutas opcionales de bind-mount en host hasta que el operador cree el fichero, y validar siempre en código `if not ruta.is_file():` distinguiendo directorios accidentales de ficheros regulares. |
| `TR-26` | Portal / `CACHE_STORE=database` / N+1 de caché en bucles y `withoutOverlapping()` sin límite de minutos | Con `CACHE_STORE=database`, cada llamada a `Cache::rememberForever()` o `Cache::get()` dentro de un bucle (como auditar 2.200+ nodos en `MapaData::compilarCache()` o renderizar cientos de alertas en `/alertas`) lanza miles de `SELECT` SQL contra `snm_portal.cache`, disparando el tiempo de compilación a >80 s. Si además `Schedule::command(...)->withoutOverlapping()` no recibe tope de minutos, un reinicio en mitad de ejecución deja un mutex huérfano de **24 horas** en `cache_locks`, bloqueando `mapa:cache` y causando timeouts HTTP en `/mapa`. | Memoizar la matriz de umbrales y la semilla en RAM del proceso PHP (`AlertThresholdService`, TTL 5 s con limpieza inmediata en `invalidateDerivedCaches()`), sacar las lecturas globales fuera de bucles, y acotar siempre `->withoutOverlapping(5)` (o 3–15 min) en `routes/console.php`. |
| `TR-27` | PotatoMesh `1.0.0` / CSP estricta, `public_key` binding y backfill `?before=` | Desde `v1.0.0`, PotatoMesh añade `Content-Security-Policy` con `script-src 'self' ... 'sha256-<importmap>'` (bloqueando cualquier `<script>` en línea en `app.erb` y cualquier alteración del JSON del `importmap`), ignora actualizaciones `POST /api/nodes` sin `publicKey` cuando el nodo ya tiene `public_key` guardada (`node_binding.rb` SPEC NI2), y el cliente lanza un backfill multipágina (`?before=`) de 7 días que dispara 30–76 peticiones y >1–3 GiB RSS en navegadores cliente. | 1. Cargar personalizaciones JS de `app.erb` desde un fichero estático externo (`snm-custom.js`, `'self'`) y montar `constants.js` `:ro` sin tocar el `<script type="importmap">`. 2. Reenviar `user.public_key` en base64 desde `adaptador-potato`. 3. Acotar la retención en `limpieza.sql` (7d/3d/2d, cada 6 h) y devolver `200 []` en Nginx a `?before=` para `messages|positions|telemetry|traces` (`CUST-06`). |
| `TR-28` | Bots / Ingesta / Pausa revocada por alta perdida, resoluciones de ráfagas agrupadas y telemetría de peers | 1. En `bot-telegram`, si el registro de «alta perdida» al recibir cualquier comando hace `ON CONFLICT (plataforma_id) DO UPDATE SET activo = true`, cualquier miembro que envíe `/status` o `/settings` reactiva silenciosamente un chat pausado con `/pause`. 2. En `MotorEnvios`, si `tiene_hilo` no excluye filas con `estado = 'agrupado'`, todas las alertas resumidas en una ráfaga emiten después decenas de mensajes `✅ RESUELTA` sueltos al cerrarse. 3. En `snm-ingesta`, omitir `channel_utilization`/`air_util_tx`/`metrics_at` en `snm/v1/peer/<peer_id>/nodes` o guardar voltajes centinela `<= 0` (`-0.001`) y `battery_level = 101` como porcentaje deja provincias «sin datos» en `/status` y muestra `(101 %)` o `(-0,00 V)` en `/battery`. | 1. Separar `registrar_destino_si_falta` (`DO UPDATE SET clase` sin tocar `activo`) de `asegurar_destino_existe` (`my_chat_member`). 2. Ignorar transiciones `actualizada`/`resuelta` cuando el último envío de la alerta tenga `estado = 'agrupado'` y vincular resúmenes con `WHERE id = ANY(%s)`. 3. Hidratar métricas de radio y `metrics_at` en `update_from_peer_item`, descartar voltajes `<= 0` y forzar `battery_level = null` cuando `powered = true`. |



---

## Checklist de Finalización de Tarea

Antes de dar cualquier tarea por terminada:
- [ ] Ninguna regla de `docs/info/business-rules.md` incumplida
- [ ] Documentación del módulo tocado actualizada en el MISMO commit
- [ ] Fechas de «Última revisión» al día en los archivos tocados
- [ ] Módulos nuevos indexados en `docs/info/README.md` y en `AGENTS.md`
- [ ] Módulos eliminados fuera de TODOS los índices
- [ ] Ningún archivo versionado enlaza a `docs/planning/` ni a `docs/auditorias/`
- [ ] `docs/planning/` y `docs/auditorias/` siguen en `.gitignore`
- [ ] Lo duradero de planificaciones o auditorías cerradas promocionado, y el archivo borrado
- [ ] Checklists `[x]` verificados, no asumidos
- [ ] Árbol de estructura de `AGENTS.md` refleja los directorios reales
