# Normas y Buenas Prácticas de la Malla

Para preservar la salud del espectro radioeléctrico en la banda europea de 868 MHz y asegurar que las alertas y mensajes lleguen a su destino, todos los colaboradores deben observar las siguientes pautas:

## 1. Uso Responsable del Espectro
- **Intervalos de Telemetría y Balizas:** Configura la telemetría de dispositivo en **4 horas** (`14400 s`) para nodos solares, **≥ 6 horas** (`21600 s`) en repetidores troncales o **desactivada** si el nodo está enchufado. Mantén la telemetría ambiental/energía **desactivada** (o mínimo **4 horas** en estaciones meteorológicas dedicadas), **NodeInfo en 72 horas** (`259200 s`; mínimo 24 h en portátiles) y **Posición GPS en 72 horas** en nodos fijos o **≥ 1 hora** en movilidad con *Smart Position* desactivado.
- **Control de Saltos (Hop Limit):** Utiliza **3 saltos** (`hop_limit = 3`) como estándar de la red (`4` en `CLIENT_MUTE` o puntos estratégicos, y máximo `5` únicamente en valles remotos aislados; `6` o `7` saltos saturan la malla y generan alerta).

## 2. Gateways y Conexión MQTT
- **Downlink Desactivado:** Si configuras tu nodo como puerta de enlace MQTT, **desactiva siempre el downlink** en todos los canales. La retransmisión de tráfico desde internet hacia la radio congestiona el medio e impide la comunicación legítima en emergencias.
- **Canales Autorizados:** Transmite únicamente en el canal primario regional (`SFNarrow`) y en los canales provinciales, regionales (`Andalucia`, `Iberia`) y de emergencia (`sos`) de la lista blanca.

## 3. Respeto y Privacidad
- La banda abierta es compartida por radioaficionados, entusiastas y servicios de voluntariado. Mantén las conversaciones en un tono constructivo y evita difundir datos personales privados de terceros por el aire.
