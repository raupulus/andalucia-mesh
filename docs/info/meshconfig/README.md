# Módulo: MeshConfig (Configurador Web Meshtastic)

> Aplicación web cliente y asistente interactivo para la configuración de nodos Meshtastic en **Andalucía Mesh**, aplicando los parámetros estándar oficiales de radio (**SFNarrow**) y buenas prácticas de red. Basado en el proyecto de código abierto [`pdxlocations/meshconfig`](https://github.com/pdxlocations/meshconfig) anclado a commit fijo (`658f461`).

## Qué hace y qué NO hace
- **Qué hace**:
  - Permite a los usuarios configurar sus nodos directamente desde el navegador vía Web Serial (USB) y Web Bluetooth (BLE), o mediante HTTP local.
  - Genera códigos QR oficiales y enlaces `https://meshtastic.org/e/#...` para importar los canales y la radio en 1 clic desde la app oficial de Meshtastic en móviles (iOS y Android).
  - Permite la exportación y descarga directa del archivo YAML de configuración óptimo para el nodo.
  - Facilita los comandos CLI oficiales listos para copiar y pegar en la terminal.
  - Aplica por defecto el estándar oficial comunitario **SFNarrow** (EU_868, BW 62.5 kHz, SF 7, CR 5, Slot 4 869.61875 MHz, canal 0 SFNarrow con PSK `AQ==`).
  - Proporciona un selector de canal provincial secundario con nombres normalizados sin tildes (`Cadiz`, `Sevilla`, `Almeria`, etc.) y canales comunitarios opcionales autorizados en `ALLOWED_CHANNELS` (`Iberia`, `Andalucia`, `sos`).
  - Aplica buenas prácticas de red automáticas: `positionBroadcastSmartEnabled: false`, `positionFlags: 0` en ambos roles (`CLIENT_MUTE` y `CLIENT`), NodeInfo cada 72h, posición cada 6h (móvil) o 72h (fijo), 3 saltos recomendados (`RN-20` / `RN-22`), telemetría apagada por defecto, MQTT desactivado por defecto y carga 100% autoalojada sin CDN ni fuentes externas (`RN-06`).
  - Mantiene el **downlink desactivado** (`downlinkEnabled: false`) de forma estricta en todos los canales para proteger el espectro de radioeléctrico contra inyecciones de tráfico desde internet, y establece la pasarela comunitaria `mqtt.mesh.<dominio>` (`mqtt.mesh.example.org`).
  - Ofrece un selector de potencia TX adaptado a módulos estándar (27 dBm) y amplificados (Ebyte E22P-868M30S a 8 dBm).
  - Incluye un Modo Avanzado (Workbench) con volcado live, editor YAML y comparador visual de diferencias (Diff).
- **Qué NO hace**:
  - NO flashea ni actualiza binarios de firmware en el microcontrolador (delega en Meshtastic Web Flasher).
  - NO gestiona nodos de forma remota a través de la malla LoRa por radio (solo conexión directa local por seguridad).
  - NO emite ni requiere cookies ni almacenamiento de datos personales en el servidor.

## Modelo de datos
- Documentos de configuración YAML estructurados según el esquema de Meshtastic 2.x:
  - `owner` / `owner_short`: Cadenas de texto UTF-8 de identidad.
  - `config.lora`: Parámetros de radio (región, frecuencia, ancho de banda, spreading factor, potencia, saltos).
  - `config.device`: Rol (`CLIENT_MUTE` o `CLIENT`), intervalo de difusión de NodeInfo y rebroadcast mode.
  - `config.position`: Intervalos de emisión, flags a 0 y smart position apagado.
  - `module_config.telemetry`: Intervalos de telemetría de dispositivo o ambientales.
  - `module_config.mqtt`: Datos de conexión al broker comunitario (opcional).
  - `channels`: Array de hasta 8 canales con roles `PRIMARY` y `SECONDARY`, nombres y claves PSK.
- Mensajes Protobuf de canal (`ChannelSet` de `apponly.proto`) serializados y codificados en Base64Url para enlaces `https://meshtastic.org/e/#...`.

## Flujos principales
1. **Flujo Asistente (Modo Guiado)**:
   - Paso 1: Usuario revisa el preset SFNarrow, selecciona opcionalmente su provincia y la potencia de radio.
   - Paso 2: Usuario selecciona su rol (`CLIENT_MUTE` o `CLIENT`), telemetría y MQTT.
   - Paso 3: Usuario personaliza el nombre largo y corto de su dispositivo.
   - Paso 4: El usuario dispone de código QR generado con Protobuf oficial (`ChannelSetSchema`), resumen visual de todos los canales incluidos, descarga YAML, comandos CLI o conexión directa USB/BLE en 2 etapas: primero conecta e identifica el nodo con su NodeID (`!ffffffff`), y tras confirmación pulsa explícitamente en «🚀 Programar Nodo Ahora» para volcar identidad, radio, rol, canales y MQTT con feedback en vivo de cada etapa, `commitEditSettings` y reinicio automático.
2. **Flujo Avanzado (Workbench)**:
   - El operador conecta el dispositivo, pulsa "Leer del nodo" (`downloadLiveConfig`), edita el YAML o carga un preset, pulsa "Actualizar Diff" para inspeccionar las diferencias exactas y confirma con "Escribir al nodo" (`uploadDesiredConfig`).
   - El nodo procesa la transacción, escribe en flash LittleFS y se reinicia.

## Puntos de entrada
- **Ruta Web Principal:** `/configurador` (en el portal, puerto 8100/9000).
- **Ruta de Recursos Estáticos:** `/configurador/{file}` (entrega `styles.css`, `configurador.js`, `configs/*.yaml`).
- **Servicio Independiente:** `http://127.0.0.1:8420/` (contenedor Docker `snm-meshconfig`).
- **Virtual Host Nginx:** `config.mesh.example.org` (configurado en `snm-meshconfig.conf`).
- **Autenticación:** Pública (sin login, sin cookies).

## Dependencias en ambos sentidos
- **Hacia adentro**:
  - Imagen base `nginxinc/nginx-unprivileged:1.31.1-alpine` del Containerfile de `pdxlocations/meshconfig`.
  - Módulos cliente ESM: `@meshtastic/core`, `@bufbuild/protobuf`, `@meshtastic/transport-http`, `js-yaml`, `qrcodejs`.
- **Hacia afuera**:
  - `services/portal` (Controlador `ConfiguradorController.php` y enlaces de navegación).
  - `infrastructure/nginx` (Sitio virtual `snm-meshconfig.conf` y reenvío `/configurador`).

## Configuración
| Variable | Valor por defecto | Efecto |
| :--- | :--- | :--- |
| `MESHCONFIG_PORT` | `8420` | Puerto en `127.0.0.1` donde escucha el contenedor Nginx |
| `CONFIG_DOMAIN` | `config.${PROJECT_DOMAIN}` | Subdominio asignado para acceso web directo |
| `HEALTH_URL_MESHCONFIG` | `http://127.0.0.1:8420/` | Endpoint de salud y conectividad interna |

## Trampas conocidas
- **Web Serial y Web Bluetooth en Safari / Firefox:** Estas APIs solo están disponibles en navegadores basados en Chromium (Chrome, Edge, Opera, Brave). Para usuarios de otros navegadores, el configurador ofrece de forma nativa la descarga de archivo YAML, comandos CLI y el código QR escaneable con el móvil.
- **Amplificadores de potencia (PA):** En módulos con amplificador externo o integrado como el Ebyte E22P-868M30S, configurar 27 dBm de potencia en el firmware satura el amplificador y supera con creces el límite legal europeo (ERP 27 dBm). Debe seleccionarse siempre 8 dBm para estos módulos.
- **Resolución de assets relativos en `/configurador` (`TR-16`):** Al embeber la herramienta bajo `/configurador` sin barra final, los enlaces `./styles.css` resuelven contra `/` en el cliente. El portal inyecta `<base href="/configurador/">` y reescribe las rutas a absolutas (`/configurador/...`), con redirecciones defensivas en rutas de raíz.
- **Shims de Node en bundles de cliente (`TR-17`):** Librerías internas de `@meshtastic/core` como el formateador de logs invocan `process?.version` o `process.cwd()`. En entornos de navegador sin Node, esto lanza `ReferenceError: process is not defined` abortando el módulo. Requiere `nodeShimsPlugin`, `define` en Vite, banner de inicialización y declaración en el HTML.
- **Suplantación de identidad por volcado NodeDB (`TR-18`):** Al invocar `device.configure()`, el firmware Meshtastic envía la lista completa de nodos vecinos por serie (`nodeInfo`), disparando `onUserPacket` para cada uno. Si el cliente no filtra por `myNodeNum`, el nombre del nodo conectado (`owner`/`owner_short`) se sobreescribe con el último vecino volcado. Solución: indexar `nodeInfoMap` por `node.num >>> 0` y rechazar en `onUserPacket` paquetes con `packet.from !== estado.myNodeNum && packet.from !== 0`. Asimismo, los enums numéricos Protobuf en Live YAML se normalizan a cadenas canónicas para evitar falsos positivos en el diff.
- **Normalización de URL y ciclo de vida en `TransportHTTP` (`TR-21`):** Al instanciar `new TransportHTTP(host)` pasando una IP o host plano (como `192.168.1.100`), la ausencia de esquema `http://` hace que las llamadas `fetch()` se interpreten relativas a `<base href="/configurador/">`, disparando 404 en el servidor web. Además, declarar `connected = true` inmediatamente tras construir el transporte provoca que la UI parpadee entre conectado y desconectado ante cualquier fallo en las peticiones de polling en segundo plano, dejando el transporte en bucle infinito si no se desconecta explícitamente en el catch. Solución: normalizar `targetUrl = (isTls ? 'https' : 'http') + '://' + cleanHost`, mantener estado intermedio `'connecting'`, confirmar conexión solo tras evento afirmativo (`DeviceConnected` o `onMyNodeInfo`), limpiar con `desconectarDispositivo()` ante fallos o timeout de seguridad (12s), y advertir preventivamente de bloqueo Mixed Content si el portal se carga bajo HTTPS.

## Tests que lo cubren
- `services/portal/tests/Feature/ConfiguradorTest.php`:
  - `test_configurador_responde_200_y_cero_cookies`
  - `test_configurador_contiene_elementos_clave_sfnarrow`
  - `test_configurador_usa_layout_del_portal_y_modo_oscuro_por_defecto`
  - `test_configurador_entrega_estilos_css`
  - `test_configurador_entrega_modulo_javascript`
  - `test_configurador_entrega_preset_client_mute`
  - `test_configurador_entrega_preset_client`
  - `test_configurador_recurso_inexistente_devuelve_404`
  - `test_configurador_html_incluye_base_href_y_rutas_absolutas`
  - `test_redireccion_defensiva_para_recursos_en_raiz`
  - `test_configurador_muestra_aviso_experimental_y_enlace_a_sugerencias`
  - `test_configurador_aviso_experimental_multidioma`
  - `test_configurador_contiene_checkbox_colaboracion_mqtt`
  - `test_configurador_contiene_checkbox_reporte_mapa_mqtt`
  - `test_configurador_contiene_opciones_ampliadas_telemetria_y_posicion`
  - `test_configurador_modo_avanzado_contiene_panel_conexion_directa`
  - `test_configurador_paso4_contiene_flujo_programacion_y_resumen_canales`
  - `test_configurador_soporta_conexion_http_con_campos_y_advertencia_mixed_content`

## Pendiente real
- [x] Contenedor Docker compilado y corriendo en local (puerto 8420).
- [x] Presets SFNarrow creados y probados con buenas prácticas oficiales.
- [x] Generador de URL y Código QR dinámico implementado.
- [x] Integración en el portal y rutas públicas de Laravel probadas (puerto 9000).
- [x] Integración completa en el layout Blade del portal con modo oscuro por defecto y navegación oficial.
- [x] Badge y aviso de herramienta experimental con advertencia de uso bajo su riesgo y enlace directo a sugerencias.
- [x] Check opcional de colaboración MQTT con exclusión por defecto de parámetros de pasarela si no se activa.
- [x] Check condicional de reporte en mapa de cobertura (`MapReportSettings`), difusión de identidad (`config_ok_to_mqtt`), topic canónico `msh/EU_868`, protección del espectro RF con `ignore_mqtt`, zona horaria española (`tzdef`), prevención de pulsación (`disableTripleClick`) y `fixedPosition` para bases fijas.
- [x] Opciones ampliadas de cadencia (12h, 24h, 48h y 72h) en telemetría de dispositivo y posición GPS.
- [x] Tarjeta de conexión directa dedicada en Modo Avanzado (Workbench) para Web Serial, Bluetooth y HTTP con sincronización de estado, lectura en vivo, comparador Diff y volcado.
- [x] Aislamiento de identidad del nodo local propio frente a volcados de `NodeDB` (`TR-18`) y normalización canónica de enums Protobuf para diff exacto.
- [x] Flujo de conexión en 2 etapas en el Asistente (Paso 4): detección de identidad del nodo, botón explícito «🚀 Programar Nodo Ahora», reporte en vivo de progreso, serialización oficial Protobuf `ChannelSetSchema`, resumen visual de canales y opción de limpieza de canales sobrantes.
- [x] Conexión WiFi/HTTP local robusta con normalización de esquema (URL), persistencia y sincronización reactiva de método y host en reload/localStorage, advertencia de Mixed Content en HTTPS, alineación superior de formulario y máquina de estados anti-parpadeo (`TR-21`).

---
> Creado: 2026-10-08 · Última revisión: 2026-12-29
