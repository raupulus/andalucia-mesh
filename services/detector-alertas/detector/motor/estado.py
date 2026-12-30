"""Modelo de estado en memoria para nodos, pasarelas y métricas de malla."""

import contextlib
import math
from collections import deque
from dataclasses import dataclass, field
from datetime import UTC, datetime, timedelta

from detector.modelos import PaqueteDecodificado

ANDALUCIA_PROVINCES = frozenset({
    "ES-AL",  # Almería
    "ES-CA",  # Cádiz
    "ES-CO",  # Córdoba
    "ES-GR",  # Granada
    "ES-H",   # Huelva
    "ES-J",   # Jaén
    "ES-MA",  # Málaga
    "ES-SE",  # Sevilla
})


def haversine_m(lat1: float, lon1: float, lat2: float, lon2: float) -> float:
    """Calcula la distancia ortodrómica en metros entre dos coordenadas geográficas."""
    r = 6_371_000.0
    phi1, phi2 = math.radians(lat1), math.radians(lat2)
    dphi = math.radians(lat2 - lat1)
    dlambda = math.radians(lon2 - lon1)
    a = math.sin(dphi / 2.0) ** 2 + math.cos(phi1) * math.cos(phi2) * math.sin(dlambda / 2.0) ** 2
    return 2.0 * r * math.atan2(math.sqrt(a), math.sqrt(1.0 - a))


@dataclass
class EstadoNodo:
    """Estado y series temporales operativas de un nodo individual."""

    node_id: str
    short: str | None = None
    long: str | None = None
    role: str | None = None
    hw: str | None = None
    firmware: str | None = None
    is_gateway: bool = False
    province: str | None = None

    first_seen: datetime = field(default_factory=lambda: datetime.now(UTC))
    last_seen: datetime = field(default_factory=lambda: datetime.now(UTC))

    # Identidad criptográfica
    public_key: str | None = None
    previous_keys: list[str] = field(default_factory=list)
    last_key_change_at: datetime | None = None

    # Posiciones geográficas en ventana dinámica: tuplas de (timestamp, latitud, longitud)
    positions_24h: deque[tuple[datetime, float, float]] = field(default_factory=lambda: deque(maxlen=2000))

    # Vecinos directos reportados por NeighborInfo/enlaces: neighbor_id -> (timestamp, snr)
    direct_neighbors: dict[str, tuple[datetime, float]] = field(default_factory=dict)

    @property
    def dentro_andalucia(self) -> bool:
        """Indica si el nodo está geolocalizado dentro de Andalucía."""
        return bool(self.province and self.province.strip().upper() in ANDALUCIA_PROVINCES)

    # Reinicios y actividad de telemetría
    last_uptime_seconds: int | None = None
    reboots_24h: deque[datetime] = field(default_factory=lambda: deque(maxlen=200))
    nodeinfo_timestamps_1h: deque[datetime] = field(default_factory=lambda: deque(maxlen=200))

    # Batería: tuplas de (timestamp, battery_level, voltage)
    battery_samples: deque[tuple[datetime, int, float]] = field(default_factory=lambda: deque(maxlen=200))

    # Paquetes y ritmo de emisión
    packet_timestamps_10m: deque[datetime] = field(default_factory=lambda: deque(maxlen=5000))
    hourly_packets: dict[int, int] = field(default_factory=dict)  # epoch_hour -> count (últimas 168 h)

    # Series especializadas para reglas de anomalías
    text_messages_10m: deque[datetime] = field(default_factory=lambda: deque(maxlen=500))
    telemetry_emissions_1h: deque[tuple[datetime, str]] = field(default_factory=lambda: deque(maxlen=1000))
    traceroute_timestamps_1h: deque[datetime] = field(default_factory=lambda: deque(maxlen=300))
    broadcast_polls_1h: deque[tuple[datetime, str]] = field(default_factory=lambda: deque(maxlen=300))
    private_chaff_1h: deque[datetime] = field(default_factory=lambda: deque(maxlen=500))
    position_timestamps_1h: deque[datetime] = field(default_factory=lambda: deque(maxlen=500))

    # Intervalos propios entre emisiones sucesivas (últimos 50 intervalos en segundos)
    intervals: deque[float] = field(default_factory=lambda: deque(maxlen=50))
    _last_packet_time: datetime | None = None

    # Saltos de origen (hop_start)
    hop_starts: deque[int] = field(default_factory=lambda: deque(maxlen=100))

    # Emisiones a ^all (timestamp, portnum)
    all_emissions: deque[tuple[datetime, str]] = field(default_factory=lambda: deque(maxlen=50))

    # Marcas temporales de broadcasts (^all) por variante de telemetría/posición/nodeinfo para config-intervals
    broadcast_variant_timestamps: dict[str, deque[datetime]] = field(default_factory=dict)

    # Ocupación de canal y tiempo de aire reportados
    last_channel_utilization: float | None = None
    last_chutil_at: datetime | None = None
    last_air_util_tx: float | None = None
    last_air_util_at: datetime | None = None

    def registrar_paquete(
        self,
        pkt: PaqueteDecodificado,
        ahora: datetime,
        boot_uptime_s: int = 180,
        position_window_h: int = 24,
        packet_window_min: int = 60,
    ) -> None:
        """Actualiza el estado del nodo tras la llegada de un paquete propio."""
        self.last_seen = ahora

        # Intervalo entre paquetes propios
        if self._last_packet_time is not None:
            delta_s = (ahora - self._last_packet_time).total_seconds()
            if delta_s > 0:
                self.intervals.append(delta_s)
        self._last_packet_time = ahora

        # Metadatos de nodo
        if pkt.from_node:
            if pkt.from_node.short:
                self.short = pkt.from_node.short
            if pkt.from_node.long:
                self.long = pkt.from_node.long
            if pkt.from_node.role:
                self.role = pkt.from_node.role
            if pkt.from_node.hw:
                self.hw = pkt.from_node.hw
            if pkt.from_node.firmware:
                self.firmware = pkt.from_node.firmware
            self.is_gateway = bool(pkt.from_node.is_gateway)
            if pkt.from_node.province:
                self.province = pkt.from_node.province

        # Hop start
        if pkt.hop_start is not None and pkt.hop_start > 0:
            self.hop_starts.append(pkt.hop_start)

        payload = pkt.payload or {}

        # Clave pública
        key = payload.get("public_key")
        if key and isinstance(key, str):
            if self.public_key and self.public_key != key:
                if self.public_key not in self.previous_keys:
                    self.previous_keys.append(self.public_key)
                self.last_key_change_at = ahora
            self.public_key = key

        # Firmware reportado en payload (nodeinfo)
        fw = payload.get("firmware") or payload.get("app_version")
        if fw and isinstance(fw, str):
            self.firmware = fw

        # Posiciones GPS para bounding box y movilidad física
        lat_i = payload.get("latitude_i")
        lon_i = payload.get("longitude_i")
        if lat_i is not None and lon_i is not None:
            try:
                lat = float(lat_i) / 1e7
                lon = float(lon_i) / 1e7
                if lat != 0.0 or lon != 0.0:
                    self.positions_24h.append((ahora, lat, lon))
                    horas_pos = max(24, int(position_window_h))
                    limite_pos = ahora - timedelta(hours=horas_pos)
                    while self.positions_24h and self.positions_24h[0][0] < limite_pos:
                        self.positions_24h.popleft()
            except (ValueError, TypeError):
                pass

        # Vecinos directos (NeighborInfo)
        neighbors = payload.get("neighbors")
        if isinstance(neighbors, list):
            for n in neighbors:
                if isinstance(n, dict) and "node_id" in n and "snr" in n:
                    with contextlib.suppress(ValueError, TypeError):
                        self.direct_neighbors[str(n["node_id"])] = (ahora, float(n["snr"]))

        # Emisión a broadcast (^all) y detección de sondeos indiscriminados
        payload = pkt.payload or {}
        es_broadcast = pkt.to in ("^all", "ffffffff", "*")
        if es_broadcast:
            self.all_emissions.append((ahora, pkt.portnum))
            # Identificar si es un sondeo o petición broadcast
            es_sondeo = bool(
                payload.get("request_id")
                or payload.get("want_response")
                or pkt.portnum in ("traceroute", "routing")
                or (pkt.portnum == "telemetry" and not any(k in payload for k in ("device_metrics", "environment_metrics", "power_metrics", "air_quality_metrics", "local_stats")))
            )
            if es_sondeo:
                self.broadcast_polls_1h.append((ahora, pkt.portnum))
            else:
                variante_bc = self._resolver_variante_broadcast(pkt.portnum, payload)
                if variante_bc is not None:
                    dq_bc = self.broadcast_variant_timestamps.setdefault(variante_bc, deque(maxlen=100))
                    if not dq_bc or (ahora - dq_bc[-1]).total_seconds() > 0:
                        dq_bc.append(ahora)

        # Registro por tipo de aplicación (portnum)
        uptime_umbral = max(1, int(boot_uptime_s))
        if pkt.portnum == "text":
            self.text_messages_10m.append(ahora)
        elif pkt.portnum == "position":
            self.position_timestamps_1h.append(ahora)
            self.telemetry_emissions_1h.append((ahora, "position"))
        elif pkt.portnum == "nodeinfo":
            # Solo contabilizar como posible baliza de arranque en difusión si no consta un uptime alto estable
            if es_broadcast and (self.last_uptime_seconds is None or self.last_uptime_seconds < uptime_umbral):
                self.nodeinfo_timestamps_1h.append(ahora)
            self.telemetry_emissions_1h.append((ahora, "nodeinfo"))
        elif pkt.portnum == "telemetry":
            variant = "device_metrics"
            if "environment_metrics" in payload:
                variant = "environment_metrics"
            elif "power_metrics" in payload:
                variant = "power_metrics"
            elif "air_quality_metrics" in payload:
                variant = "air_quality_metrics"
            elif "local_stats" in payload:
                variant = "local_stats"
            self.telemetry_emissions_1h.append((ahora, variant))
        elif pkt.portnum == "traceroute":
            self.traceroute_timestamps_1h.append(ahora)
        elif pkt.portnum == "other":
            self.private_chaff_1h.append(ahora)

        # Ritmo de paquetes (ventana deslizante y horario)
        self.packet_timestamps_10m.append(ahora)
        limite_paq = ahora - timedelta(minutes=max(60, int(packet_window_min)))
        while self.packet_timestamps_10m and self.packet_timestamps_10m[0] < limite_paq:
            self.packet_timestamps_10m.popleft()
        epoch_hour = int(ahora.timestamp() // 3600)
        self.hourly_packets[epoch_hour] = self.hourly_packets.get(epoch_hour, 0) + 1

        # Limpiar horas antiguas (> 168 horas = 7 días)
        cutoff_hour = epoch_hour - 168
        for h in list(self.hourly_packets.keys()):
            if h < cutoff_hour:
                del self.hourly_packets[h]

        # Procesar telemetría
        dm = payload.get("device_metrics") or {}
        ls = payload.get("local_stats") or {}

        uptime = dm.get("uptime_seconds") or ls.get("uptime_seconds")
        if uptime is not None:
            self._procesar_uptime(int(uptime), ahora, boot_uptime_s=uptime_umbral)

        bat = dm.get("battery_level")
        volt = dm.get("voltage")
        if bat is not None and volt is not None:
            self._procesar_bateria(int(bat), float(volt), ahora)

        chutil = dm.get("channel_utilization") if dm.get("channel_utilization") is not None else ls.get("channel_utilization")
        if chutil is not None:
            with contextlib.suppress(ValueError, TypeError):
                self.last_channel_utilization = float(chutil)
                self.last_chutil_at = ahora

        air_tx = dm.get("air_util_tx") if dm.get("air_util_tx") is not None else ls.get("air_util_tx")
        if air_tx is not None:
            with contextlib.suppress(ValueError, TypeError):
                self.last_air_util_tx = float(air_tx)
                self.last_air_util_at = ahora

    @staticmethod
    def _resolver_variante_broadcast(portnum: str, payload: dict[str, object]) -> str | None:
        """Determina la categoría de difusión periódica (^all) para supervisión de intervalos."""
        if portnum == "nodeinfo":
            return "nodeinfo"
        if portnum == "position":
            return "position"
        if portnum == "telemetry":
            if "environment_metrics" in payload or "power_metrics" in payload or "air_quality_metrics" in payload:
                return "environment_metrics"
            if "device_metrics" in payload or "local_stats" in payload:
                return "device_metrics"
        return None

    def _procesar_uptime(self, uptime: int, ahora: datetime, boot_uptime_s: int = 180) -> None:
        """Detecta reinicios mediante caídas de uptime_seconds o arranques menores a boot_uptime_s."""
        umbral_s = max(1, int(boot_uptime_s))
        if self.last_uptime_seconds is not None:
            # Si el uptime cae abruptamente, es un reinicio
            if uptime < self.last_uptime_seconds or (
                uptime < umbral_s
                and (not self.reboots_24h or (ahora - self.reboots_24h[-1]).total_seconds() > umbral_s)
            ):
                self.reboots_24h.append(ahora)
        elif uptime < umbral_s:
            # Primera muestra recibida con uptime de arranque reciente
            self.reboots_24h.append(ahora)

        self.last_uptime_seconds = uptime

        # Purgar reinicios con más de 24 horas
        limite_24h = ahora - timedelta(hours=24)
        while self.reboots_24h and self.reboots_24h[0] < limite_24h:
            self.reboots_24h.popleft()

    def _procesar_bateria(self, bat: int, volt: float, ahora: datetime) -> None:
        """Almacena muestras de nivel de batería y voltaje."""
        # Se ignoran lecturas inválidas (sensor no presente)
        if bat == 0 and volt == 0.0:
            return
        self.battery_samples.append((ahora, bat, volt))


@dataclass
class EstadoGateway:
    """Estado y periodicidad de publicación de un gateway en MQTT."""

    gateway_id: str
    last_seen_at: datetime = field(default_factory=lambda: datetime.now(UTC))
    last_lora_rx_at: datetime | None = None
    has_prior_traffic: bool = False
    receptions_count: int = 0
    reception_intervals: deque[float] = field(default_factory=lambda: deque(maxlen=50))
    _last_reception_time: datetime | None = None

    def registrar_latido_mqtt(self, seen_at: datetime) -> None:
        """Registra actividad MQTT propia del gateway (ej. map_report) sin alterar su última recepción LoRa."""
        if seen_at > self.last_seen_at:
            self.last_seen_at = seen_at
        if self._last_reception_time is not None:
            delta_s = (seen_at - self._last_reception_time).total_seconds()
            if delta_s > 0:
                self.reception_intervals.append(delta_s)
        self._last_reception_time = seen_at

    def registrar_recepcion(self, rx_at: datetime) -> None:
        """Registra la recepción LoRa de un paquete subido por este gateway."""
        self.last_seen_at = rx_at
        self.last_lora_rx_at = rx_at
        self.has_prior_traffic = True
        self.receptions_count += 1
        if self._last_reception_time is not None:
            delta_s = (rx_at - self._last_reception_time).total_seconds()
            if delta_s > 0:
                self.reception_intervals.append(delta_s)
        self._last_reception_time = rx_at


class EstadoMotor:
    """Almacén global en memoria de todos los nodos, pasarelas y actividad de red."""

    def __init__(self, started_at: datetime | None = None) -> None:
        """Inicializa el estado del motor."""
        self.started_at = started_at or datetime.now(UTC)
        self.nodes: dict[str, EstadoNodo] = {}
        self.gateways: dict[str, EstadoGateway] = {}
        self.known_ids_90d: dict[str, datetime] = {}
        # Muestras de nodos únicos en ventana de 2 minutos para actividad de malla
        self.mesh_recent_nodes: deque[tuple[datetime, str]] = deque(maxlen=10000)
        # Serie histórica por hora local (0..23) de nodos únicos en 2 min (7 días ≈ 420 muestras/hora)
        self.mesh_hourly_samples: dict[int, deque[int]] = {
            h: deque(maxlen=420) for h in range(24)
        }
        # Enlaces de radiofrecuencia dirigidos observados: (src_id, dst_id) -> (seen_at, snr)
        self.rf_links: dict[tuple[str, str], tuple[datetime, float]] = {}

    def obtener_o_crear_nodo(self, node_id: str, ahora: datetime) -> EstadoNodo:
        """Obtiene el estado de un nodo o lo inicializa si es nuevo."""
        if node_id not in self.nodes:
            self.nodes[node_id] = EstadoNodo(node_id=node_id, first_seen=ahora, last_seen=ahora)
            self.known_ids_90d[node_id] = ahora
        return self.nodes[node_id]

    def obtener_o_crear_gateway(self, gw_id: str, ahora: datetime) -> EstadoGateway:
        """Obtiene el estado de un gateway o lo inicializa si es nuevo."""
        if gw_id not in self.gateways:
            self.gateways[gw_id] = EstadoGateway(gateway_id=gw_id, last_seen_at=ahora)
        return self.gateways[gw_id]

    def registrar_paquete(
        self,
        pkt: PaqueteDecodificado,
        ahora: datetime | None = None,
        boot_uptime_s: int = 180,
        position_window_h: int = 24,
        packet_window_min: int = 60,
    ) -> None:
        """Actualiza el estado completo del motor con un paquete decodificado."""
        current_time = ahora or pkt.parsed_rx_first

        # 1. Nodo emisor
        nodo = self.obtener_o_crear_nodo(pkt.from_node_id, current_time)
        nodo.registrar_paquete(
            pkt,
            current_time,
            boot_uptime_s=boot_uptime_s,
            position_window_h=position_window_h,
            packet_window_min=packet_window_min,
        )
        self.known_ids_90d[pkt.from_node_id] = current_time

        # 2. Actividad MQTT propia únicamente en map_report (publicado directamente al broker)
        # No se infiere latido MQTT desde pkt.from_node.is_gateway: un paquete LoRa de un nodo
        # que fue gateway pero subido por otro gateway vecino no acredita actividad MQTT propia.
        if pkt.portnum == "map_report":
            gw_propio = self.obtener_o_crear_gateway(pkt.from_node_id, current_time)
            gw_propio.registrar_latido_mqtt(current_time)

        # 3. Gateways receptores (publicación real en nuestro broker MQTT)
        for rx in pkt.receptions:
            gw = self.obtener_o_crear_gateway(rx.gateway, current_time)
            if rx.gateway in self.nodes:
                self.nodes[rx.gateway].is_gateway = True
            gw_rx_at = current_time
            if rx.at:
                try:
                    if isinstance(rx.at, datetime):
                        gw_rx_at = rx.at
                    else:
                        gw_rx_at = datetime.fromisoformat(str(rx.at).replace("Z", "+00:00"))
                except Exception:
                    gw_rx_at = current_time
            if pkt.portnum == "map_report" or rx.gateway == pkt.from_node_id:
                gw.registrar_latido_mqtt(gw_rx_at)
            else:
                gw.registrar_recepcion(gw_rx_at)

        # 3. Registro para cálculo de ráfagas simultáneas de malla
        self.mesh_recent_nodes.append((current_time, pkt.from_node_id))

        # 4. Registrar enlaces de radiofrecuencia (rf_links) observados
        for rx in pkt.receptions:
            if rx.snr is not None:
                self.rf_links[(pkt.from_node_id, rx.gateway)] = (current_time, float(rx.snr))

        payload_dict = pkt.payload or {}
        neighbors_list = payload_dict.get("neighbors")
        if isinstance(neighbors_list, list):
            for n in neighbors_list:
                if isinstance(n, dict) and "node_id" in n and "snr" in n:
                    with contextlib.suppress(ValueError, TypeError):
                        self.rf_links[(str(n["node_id"]), pkt.from_node_id)] = (current_time, float(n["snr"]))

    def purgar_obsoletos(self, ahora: datetime, dias: int = 30) -> int:
        """Elimina nodos inactivos durante más de 'dias' días. Devuelve el número de eliminados."""
        limite = ahora - timedelta(days=dias)
        a_borrar = [node_id for node_id, nodo in self.nodes.items() if nodo.last_seen < limite]
        for node_id in a_borrar:
            del self.nodes[node_id]

        # Purgar pasarelas sin actividad MQTT durante más de 'dias' días
        gw_a_borrar = [gw_id for gw_id, gw in self.gateways.items() if gw.last_seen_at < limite]
        for gw_id in gw_a_borrar:
            del self.gateways[gw_id]

        # Purgar IDs conocidos > 90 días
        limite_90d = ahora - timedelta(days=90)
        a_borrar_90d = [node_id for node_id, dt in self.known_ids_90d.items() if dt < limite_90d]
        for node_id in a_borrar_90d:
            del self.known_ids_90d[node_id]

        return len(a_borrar)
