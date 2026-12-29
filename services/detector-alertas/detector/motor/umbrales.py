"""Gestor de umbrales dinámicos centralizados en memoria RAM para el detector de alertas."""

from __future__ import annotations

import logging
from dataclasses import replace
from datetime import UTC, datetime
from typing import TYPE_CHECKING, Any

from pydantic import BaseModel, Field

if TYPE_CHECKING:
    from detector.motor.protocolos import ConfigGeneral

logger = logging.getLogger("detector.umbrales")

# Mapa canónico entre identificadores de regla y su interruptor booleano en UmbralesGlobal
REGLA_TOGGLE_ATTR: dict[str, str] = {
    "hops-high": "hops_high_enabled",
    "config-intervals": "config_intervals_enabled",
    "battery-low": "battery_low_enabled",
    "sunset-battery": "sunset_battery_enabled",
    "infra-silent": "infra_silent_enabled",
    "reboot-loop": "reboot_loop_enabled",
    "router-role": "router_role_enabled",
    "chutil-high": "chutil_high_enabled",
    "airtime-high": "airtime_high_enabled",
    "text-flood": "text_flood_enabled",
    "telemetry-burst": "telemetry_burst_enabled",
    "position-flood": "position_flood_enabled",
    "poll-abuse": "poll_abuse_enabled",
    "traceroute-flood": "traceroute_flood_enabled",
    "private-chaff": "private_chaff_enabled",
    "flood": "flood_enabled",
    "rafaga-masiva": "rafaga_masiva_enabled",
    "gateway-offline": "gateway_offline_enabled",
    "gateway-no-traffic": "gateway_no_traffic_enabled",
    "router-moving": "router_moving_enabled",
    "router-cluster": "router_cluster_enabled",
    "asymmetric-link": "asymmetric_link_enabled",
    "key-security": "key_security_enabled",
    "client-base-fw": "client_base_fw_enabled",
}


class UmbralesGrupo(BaseModel):
    """Parámetros de calibración para un grupo específico de roles Meshtastic."""

    hop_limit_recommended: int = Field(default=3, description="Saltos estándar recomendados")
    hop_limit_warning: int = Field(default=6, description="Límite a partir del cual se genera aviso")
    hop_limit_critical: int = Field(default=7, description="Límite para alerta grave")

    nodeinfo_interval_min_s: int = Field(default=43200, description="Intervalo mínimo de NodeInfo (s)")
    nodeinfo_interval_recommended_s: int = Field(default=259200, description="Intervalo recomendado de NodeInfo (s)")

    telemetry_interval_min_s: int = Field(default=3600, description="Intervalo mínimo de telemetría de dispositivo (s)")
    telemetry_interval_recommended_s: int = Field(
        default=7200, description="Intervalo recomendado de telemetría de dispositivo (s)"
    )

    environment_interval_min_s: int = Field(
        default=7200, description="Intervalo mínimo de telemetría ambiental/energía (s)"
    )
    environment_interval_recommended_s: int = Field(
        default=14400, description="Intervalo recomendado de telemetría ambiental/energía (s)"
    )

    position_interval_min_s: int = Field(default=43200, description="Intervalo mínimo de posición GPS (s)")
    position_interval_recommended_s: int = Field(
        default=259200, description="Intervalo recomendado de posición GPS (s)"
    )

    battery_warning_pct: float = Field(default=35.0, description="Umbral de batería para aviso (%)")
    battery_critical_pct: float = Field(default=15.0, description="Umbral de batería para alerta crítica (%)")
    battery_resolution_pct: float = Field(default=45.0, description="Histéresis mínima de recarga para resolver (%)")
    battery_low_days_7d: int = Field(default=2, description="Días con batería baja en 7d para aviso de diagnóstico")

    sunset_battery_min_pct: float = Field(default=0.0, description="Carga mínima al anochecer 20h (%)")

    silence_warning_h: float = Field(default=0.0, description="Horas de silencio antes de aviso")
    silence_critical_h: float = Field(default=0.0, description="Horas de silencio para riesgo alto")

    reboot_loop_count_5m: int = Field(default=3, description="Reinicios en 5 minutos para aviso")
    reboot_loop_count_10m: int = Field(default=5, description="Reinicios en 10 minutos para alerta crítica")
    reboots_weekly_warning: int = Field(
        default=7, description="Reinicios acumulados en 7 días para aviso en diagnóstico"
    )


class UmbralesGlobal(BaseModel):
    """Parámetros globales, interruptores, ventanas e histéresis de las 23 reglas operativas."""

    # 1. Motor general y ciclo de vida
    tracking_window_days: int = Field(default=7, description="Ventana de seguimiento de routers y gateways (días)")
    min_history_h: int = Field(default=24, description="Historia mínima para líneas base dinámicas (horas)")
    reopen_window_min: int = Field(default=60, description="Ventana de reapertura con mismo ID (minutos)")
    downgrade_update_min: int = Field(default=15, description="Intervalo mínimo para actualizaciones a la baja (min)")

    # 2. Interruptores y parámetros comunes de reglas por rol
    hops_high_enabled: int = Field(default=1, description="Activar regla hops-high (1/0)")
    hops_high_resolve_packets: int = Field(default=2, description="Paquetes válidos consecutivos para resolver saltos")

    config_intervals_enabled: int = Field(default=1, description="Activar regla config-intervals (1/0)")
    config_intervals_min_samples: int = Field(
        default=4, description="Intervalos broadcast consecutivos mínimos para evaluar cadencia sostenida"
    )
    config_intervals_resolve_h: int = Field(
        default=24, description="Plazo máximo de resolución sin cadencia agresiva (horas)"
    )

    battery_low_enabled: int = Field(default=1, description="Activar regla battery-low (1/0)")
    battery_low_min_samples: int = Field(default=2, description="Muestras consecutivas mínimas de batería baja")

    sunset_battery_enabled: int = Field(default=1, description="Activar regla sunset-battery (1/0)")
    sunset_battery_hour: int = Field(default=20, description="Hora local peninsular de evaluación nocturna (0-23)")

    infra_silent_enabled: int = Field(default=1, description="Activar regla infra-silent (1/0)")
    infra_silent_interval_factor: float = Field(
        default=3.0, description="Multiplicador sobre el intervalo típico antes de alertar silencio"
    )

    reboot_loop_enabled: int = Field(default=1, description="Activar regla reboot-loop (1/0)")
    reboot_loop_window_med_min: int = Field(default=5, description="Ventana corta de bucle de reinicio (minutos)")
    reboot_loop_window_high_min: int = Field(default=10, description="Ventana crítica de bucle de reinicio (minutos)")
    reboot_loop_resolve_min: int = Field(default=30, description="Minutos sin reinicios para resolver bucle")
    reboot_loop_boot_uptime_s: int = Field(default=180, description="Uptime máximo considerado arranque reciente (s)")

    router_role_enabled: int = Field(default=1, description="Activar regla router-role (1/0)")

    # 3. Canal LoRa y tiempo de aire
    chutil_high_enabled: int = Field(default=1, description="Activar regla chutil-high (1/0)")
    chutil_low_pct: float = Field(default=20.0, description="Ocupación de canal para riesgo bajo (%)")
    chutil_med_pct: float = Field(default=30.0, description="Ocupación de canal para riesgo medio (%)")
    chutil_high_pct: float = Field(default=40.0, description="Ocupación de canal para riesgo alto (%)")
    chutil_resolve_pct: float = Field(default=18.0, description="Histéresis de ocupación de canal para resolver (%)")
    chutil_weight_routers: float = Field(default=0.6, description="Peso de routers en saturación provincial (0-1)")
    chutil_weight_clients: float = Field(default=0.4, description="Peso de clientes en saturación provincial (0-1)")

    airtime_high_enabled: int = Field(default=1, description="Activar regla airtime-high (1/0)")
    airtime_low_pct: float = Field(default=4.0, description="Tiempo de aire TX propio para riesgo bajo (%)")
    airtime_med_pct: float = Field(default=6.0, description="Tiempo de aire TX propio para riesgo medio (%)")
    airtime_high_pct: float = Field(default=8.0, description="Tiempo de aire TX propio para riesgo alto (%)")
    airtime_resolve_pct: float = Field(default=3.0, description="Histéresis de tiempo de aire TX para resolver (%)")

    # 4. Anti-spam, inundaciones y ráfagas
    text_flood_enabled: int = Field(default=1, description="Activar regla text-flood (1/0)")
    text_flood_window_s: int = Field(default=60, description="Ventana de evaluación de mensajes de texto (s)")
    text_flood_low: int = Field(default=5, description="Mensajes en ventana para superar hacia riesgo bajo (> N)")
    text_flood_med: int = Field(default=6, description="Mensajes en ventana para riesgo medio (>= N)")
    text_flood_high: int = Field(default=10, description="Mensajes en ventana para superar hacia riesgo alto (> N)")
    text_flood_resolve_min: int = Field(default=5, description="Minutos de calma para resolver text-flood")

    telemetry_burst_enabled: int = Field(default=1, description="Activar regla telemetry-burst (1/0)")
    telemetry_burst_1m_low: int = Field(default=2, description="Emisiones en 1 minuto para riesgo bajo (>= N)")
    telemetry_burst_1h_high: int = Field(default=50, description="Emisiones en 1 hora para riesgo alto (> N)")
    telemetry_burst_resolve_min: int = Field(default=15, description="Minutos de calma para resolver telemetry-burst")

    position_flood_enabled: int = Field(default=1, description="Activar regla position-flood (1/0)")
    position_flood_5m_low: int = Field(default=4, description="Balizas GPS en 5 min para riesgo bajo (>= N)")
    position_flood_10m_med: int = Field(default=8, description="Balizas GPS en 10 min para riesgo medio (>= N)")
    position_flood_15m_high: int = Field(default=20, description="Balizas GPS en 15 min para riesgo alto (>= N)")
    position_flood_resolve_min: int = Field(default=30, description="Minutos de calma para resolver position-flood")

    poll_abuse_enabled: int = Field(default=1, description="Activar regla poll-abuse (1/0)")
    poll_abuse_window_min: int = Field(default=15, description="Ventana de evaluación de sondeos broadcast (min)")
    poll_abuse_low: int = Field(default=1, description="Sondeos broadcast para riesgo bajo (>= N)")
    poll_abuse_med: int = Field(default=3, description="Sondeos broadcast para riesgo medio (>= N)")
    poll_abuse_high: int = Field(default=5, description="Sondeos broadcast para riesgo alto (>= N)")
    poll_abuse_resolve_min: int = Field(default=30, description="Minutos sin sondeos para resolver poll-abuse")

    traceroute_flood_enabled: int = Field(default=1, description="Activar regla traceroute-flood (1/0)")
    traceroute_flood_window_min: int = Field(default=30, description="Ventana de evaluación de traceroutes (min)")
    traceroute_flood_med: int = Field(default=10, description="Traceroutes en ventana para riesgo medio (>= N)")
    traceroute_flood_high: int = Field(default=20, description="Traceroutes en ventana para riesgo alto (>= N)")
    traceroute_flood_resolve_min: int = Field(default=30, description="Minutos sin traceroutes para resolver")

    private_chaff_enabled: int = Field(default=1, description="Activar regla private-chaff (1/0)")
    private_chaff_10m_med: int = Field(default=10, description="Paquetes privados en 10 min para riesgo medio (> N)")
    private_chaff_1h_med: int = Field(default=30, description="Paquetes privados en 1 hora para riesgo medio (> N)")
    private_chaff_1h_high: int = Field(default=60, description="Paquetes privados en 1 hora para riesgo alto (> N)")
    private_chaff_resolve_min: int = Field(default=30, description="Minutos de calma para resolver private-chaff")

    flood_enabled: int = Field(default=1, description="Activar regla flood (1/0)")
    flood_window_min: int = Field(default=10, description="Ventana móvil de evaluación de inundación (min)")
    flood_med_min: int = Field(default=30, description="Mínimo absoluto de paquetes en ventana para riesgo medio")
    flood_med_factor: float = Field(default=5.0, description="Multiplicador sobre ritmo basal para riesgo medio")
    flood_high_min: int = Field(default=100, description="Mínimo absoluto de paquetes en ventana para riesgo alto")
    flood_high_factor: float = Field(default=15.0, description="Multiplicador sobre ritmo basal para riesgo alto")
    flood_resolve_min: int = Field(default=30, description="Minutos bajo el umbral para resolver flood")

    rafaga_masiva_enabled: int = Field(default=1, description="Activar regla rafaga-masiva (1/0)")
    rafaga_masiva_window_s: int = Field(default=120, description="Ventana de coincidencia simultánea de nodos (s)")
    rafaga_masiva_min_nodes: int = Field(default=50, description="Mínimo absoluto de nodos simultáneos")
    rafaga_masiva_baseline_factor: float = Field(
        default=5.0, description="Multiplicador sobre línea base horaria para ráfaga masiva"
    )
    rafaga_masiva_resolve_min: int = Field(default=15, description="Minutos bajo el umbral para resolver ráfaga")

    # 5. Gateways, topología RF y seguridad
    gateway_offline_enabled: int = Field(default=1, description="Activar regla gateway-offline (1/0)")
    gateway_offline_med_min: float = Field(default=15.0, description="Silencio mínimo de gateway para riesgo medio (m)")
    gateway_offline_factor: float = Field(
        default=3.0, description="Multiplicador sobre intervalo típico del gateway"
    )
    gateway_offline_high_min: float = Field(default=120.0, description="Silencio de gateway para riesgo alto (min)")

    gateway_no_traffic_enabled: int = Field(default=1, description="Activar regla gateway-no-traffic (1/0)")
    gateway_no_traffic_min: float = Field(
        default=60.0, description="Minutos sin recepciones LoRa en pasarela activa para aviso"
    )

    router_moving_enabled: int = Field(default=1, description="Activar regla router-moving (1/0)")
    router_moving_km: float = Field(default=5.0, description="Desplazamiento máximo admisible de un router (km)")
    router_moving_window_h: int = Field(default=24, description="Ventana temporal de movilidad de router (horas)")
    router_moving_resolve_km: float = Field(default=3.0, description="Histéresis de dispersión para resolver (km)")

    router_cluster_enabled: int = Field(default=1, description="Activar regla router-cluster (1/0)")
    router_cluster_min_routers: int = Field(default=3, description="Routers vecinos directos para alertar clúster")
    router_cluster_window_h: int = Field(default=24, description="Ventana temporal de vecindad RF (horas)")
    router_cluster_resolve_routers: int = Field(default=2, description="Umbral de vecinos para resolver clúster (< N)")

    asymmetric_link_enabled: int = Field(default=1, description="Activar regla asymmetric-link (1/0)")
    asymmetric_link_delta_db: float = Field(default=6.0, description="Diferencia de SNR bidireccional para alerta (dB)")
    asymmetric_link_window_h: int = Field(default=24, description="Ventana temporal de observación del enlace (horas)")
    asymmetric_link_resolve_db: float = Field(default=4.0, description="Histéresis de diferencia SNR para resolver (dB)")

    key_security_enabled: int = Field(default=1, description="Activar regla key-security (1/0)")
    key_security_min_unique_bytes: int = Field(default=16, description="Bytes únicos mínimos sobre 32 en clave pública")
    key_security_resolve_h: int = Field(default=24, description="Horas sin incidencias para resolver cambio de clave")

    client_base_fw_enabled: int = Field(default=1, description="Activar regla client-base-fw (1/0)")
    client_base_fw_min_major: int = Field(default=2, description="Versión mayor mínima afectada en CLIENT_BASE")
    client_base_fw_min_minor: int = Field(default=7, description="Versión menor mínima afectada en CLIENT_BASE")
    client_base_fw_min_patch: int = Field(default=17, description="Parche mínimo afectado en CLIENT_BASE")


def _default_router() -> UmbralesGrupo:
    """Construye los umbrales calibrados por defecto para el grupo 'router'."""
    return UmbralesGrupo(
        hop_limit_recommended=3,
        hop_limit_warning=5,
        hop_limit_critical=7,
        nodeinfo_interval_min_s=86400,
        nodeinfo_interval_recommended_s=259200,
        telemetry_interval_min_s=7200,
        telemetry_interval_recommended_s=14400,
        environment_interval_min_s=14400,
        environment_interval_recommended_s=14400,
        position_interval_min_s=86400,
        position_interval_recommended_s=259200,
        battery_warning_pct=60.0,
        battery_critical_pct=40.0,
        battery_resolution_pct=70.0,
        battery_low_days_7d=2,
        sunset_battery_min_pct=60.0,
        silence_warning_h=6.0,
        silence_critical_h=24.0,
        reboot_loop_count_5m=3,
        reboot_loop_count_10m=5,
        reboots_weekly_warning=5,
    )


def _default_client() -> UmbralesGrupo:
    """Construye los umbrales calibrados por defecto para el grupo 'client'."""
    return UmbralesGrupo(
        hop_limit_recommended=3,
        hop_limit_warning=6,
        hop_limit_critical=7,
        nodeinfo_interval_min_s=43200,
        nodeinfo_interval_recommended_s=259200,
        telemetry_interval_min_s=3600,
        telemetry_interval_recommended_s=7200,
        environment_interval_min_s=7200,
        environment_interval_recommended_s=14400,
        position_interval_min_s=43200,
        position_interval_recommended_s=259200,
        battery_warning_pct=35.0,
        battery_critical_pct=15.0,
        battery_resolution_pct=45.0,
        battery_low_days_7d=2,
        sunset_battery_min_pct=0.0,
        silence_warning_h=0.0,
        silence_critical_h=0.0,
        reboot_loop_count_5m=3,
        reboot_loop_count_10m=5,
        reboots_weekly_warning=7,
    )


def _default_client_mute() -> UmbralesGrupo:
    """Construye los umbrales calibrados por defecto para el grupo 'client_mute'."""
    return UmbralesGrupo(
        hop_limit_recommended=3,
        hop_limit_warning=6,
        hop_limit_critical=7,
        nodeinfo_interval_min_s=21600,
        nodeinfo_interval_recommended_s=86400,
        telemetry_interval_min_s=1800,
        telemetry_interval_recommended_s=3600,
        environment_interval_min_s=3600,
        environment_interval_recommended_s=14400,
        position_interval_min_s=3600,
        position_interval_recommended_s=21600,
        battery_warning_pct=25.0,
        battery_critical_pct=10.0,
        battery_resolution_pct=30.0,
        battery_low_days_7d=3,
        sunset_battery_min_pct=0.0,
        silence_warning_h=0.0,
        silence_critical_h=0.0,
        reboot_loop_count_5m=4,
        reboot_loop_count_10m=6,
        reboots_weekly_warning=10,
    )


class UmbralesConfig(BaseModel):
    """Estructura completa de configuración de umbrales por rol y reglas globales."""

    router: UmbralesGrupo = Field(default_factory=_default_router)
    client: UmbralesGrupo = Field(default_factory=_default_client)
    client_mute: UmbralesGrupo = Field(default_factory=_default_client_mute)
    global_rules: UmbralesGlobal = Field(default_factory=UmbralesGlobal)
    version: int = Field(default=0)
    actualizado_en: datetime = Field(default_factory=lambda: datetime(1970, 1, 1, tzinfo=UTC))

    @classmethod
    def por_defecto(cls) -> UmbralesConfig:
        """Genera la configuración con la matriz de calibración estándar de Andalucía Mesh."""
        return cls()


def _sanear_actualizacion_modelo(modelo_actual: BaseModel, crudos: dict[str, Any]) -> dict[str, Any]:
    """Convierte valores float procedentes de PostgreSQL/JSON a los tipos declarados en el modelo Pydantic."""
    limpios: dict[str, Any] = {}
    campos = type(modelo_actual).model_fields
    for clave, valor in crudos.items():
        if clave not in campos or valor is None:
            continue
        anotacion = campos[clave].annotation
        if anotacion is int:
            limpios[clave] = int(round(float(valor)))
        elif anotacion is float:
            limpios[clave] = float(valor)
        else:
            limpios[clave] = valor
    return limpios


class GestorUmbrales:
    """Mantiene en memoria RAM los umbrales de detección y coordina recargas atómicas."""

    def __init__(self, config: UmbralesConfig | None = None) -> None:
        """Inicializa el gestor con la configuración proporcionada o los valores calibrados por defecto."""
        self.config: UmbralesConfig = config or UmbralesConfig.por_defecto()
        self.version: int = self.config.version
        self.ultima_recarga: datetime = self.config.actualizado_en
        self.ultima_recarga_en: datetime = self.config.actualizado_en
        self.routers_coordinados: frozenset[str] = frozenset()
        self.esperando_sincronizacion_inicial: bool = False

    @staticmethod
    def normalizar_node_id(node_id: str) -> str:
        """Normaliza un identificador de nodo al formato canónico en minúsculas '!xxxxxxxx'."""
        limpio = node_id.strip().lstrip("!").lower()
        return f"!{limpio}" if limpio else ""

    @staticmethod
    def resolver_grupo(rol: str | None) -> str:
        """Determina el identificador de grupo para un rol de Meshtastic.

        - Grupo 1 ('router'): ROUTER, ROUTER_LATE, REPEATER.
        - Grupo 2 ('client'): CLIENT, CLIENT_HIDDEN, CLIENT_BASE.
        - Grupo 3 ('client_mute'): CLIENT_MUTE y resto de roles auxiliares (TRACKER, LOST_AND_FOUND, etc.).
        """
        if not rol:
            return "client_mute"

        rol_limpio = rol.strip().upper()
        if rol_limpio in ("ROUTER", "ROUTER_LATE", "REPEATER"):
            return "router"
        if rol_limpio in ("CLIENT", "CLIENT_HIDDEN", "CLIENT_BASE"):
            return "client"
        return "client_mute"

    def obtener_grupo(self, rol: str | None) -> UmbralesGrupo:
        """Devuelve los parámetros de umbral del grupo al que pertenece el rol indicado."""
        grupo = self.resolver_grupo(rol)
        if grupo == "router":
            return self.config.router
        if grupo == "client":
            return self.config.client
        return self.config.client_mute

    def regla_activa(self, rule_id: str) -> bool:
        """Indica si una regla operativa está habilitada dinámicamente en la matriz global."""
        attr = REGLA_TOGGLE_ATTR.get(rule_id, f"{rule_id.replace('-', '_')}_enabled")
        if not hasattr(self.config.global_rules, attr):
            return True
        val = getattr(self.config.global_rules, attr, 1)
        return int(round(float(val))) != 0

    def aplicar_a_general(self, base: ConfigGeneral) -> ConfigGeneral:
        """Combina la configuración general base con las ventanas dinámicas calibradas en RAM."""
        g = self.config.global_rules
        return replace(
            base,
            seguimiento_dias=max(1, int(g.tracking_window_days)),
            historia_minima_h=max(1, int(g.min_history_h)),
            reapertura_min=max(0, int(g.reopen_window_min)),
            actualizacion_min=max(1, int(g.downgrade_update_min)),
        )

    def actualizar_desde_dict(self, datos: dict[str, Any]) -> int:
        """Sustituye atómicamente la configuración en memoria RAM a partir de un diccionario."""
        ahora = datetime.now(UTC)
        version = int(datos.get("version", ahora.timestamp()))

        fuente_umbrales = datos.get("umbrales", datos)

        router_datos = _sanear_actualizacion_modelo(self.config.router, fuente_umbrales.get("router", {}))
        client_datos = _sanear_actualizacion_modelo(self.config.client, fuente_umbrales.get("client", {}))
        client_mute_datos = _sanear_actualizacion_modelo(
            self.config.client_mute, fuente_umbrales.get("client_mute", {})
        )
        global_crudos = fuente_umbrales.get("global", fuente_umbrales.get("global_rules", {}))
        global_datos = _sanear_actualizacion_modelo(self.config.global_rules, global_crudos)

        router_grupo = self.config.router.model_copy(update=router_datos)
        client_grupo = self.config.client.model_copy(update=client_datos)
        client_mute_grupo = self.config.client_mute.model_copy(update=client_mute_datos)
        global_grupo = self.config.global_rules.model_copy(update=global_datos)

        version_dt = datetime.fromtimestamp(version, tz=UTC) if version > 0 else ahora

        nueva_config = UmbralesConfig(
            router=router_grupo,
            client=client_grupo,
            client_mute=client_mute_grupo,
            global_rules=global_grupo,
            version=version,
            actualizado_en=version_dt,
        )

        # Actualizar lista de routers conocidos/gestionados en Andalucía si viene en la carga
        if "routers_coordinados" in datos and isinstance(datos["routers_coordinados"], (list, tuple, set, frozenset)):
            normalizados = {
                self.normalizar_node_id(str(nid))
                for nid in datos["routers_coordinados"]
                if str(nid).strip()
            }
            self.routers_coordinados = frozenset(n for n in normalizados if n)

        # Asignación atómica de puntero en memoria (preservando la versión exacta de origen)
        self.config = nueva_config
        self.version = version
        self.ultima_recarga = version_dt
        self.ultima_recarga_en = ahora
        self.esperando_sincronizacion_inicial = False

        logger.info(
            "Umbrales en RAM actualizados atómicamente a versión %d (%d routers reconocidos, recargado en %s)",
            version,
            len(self.routers_coordinados),
            ahora.isoformat(),
        )
        return version

    async def verificar_y_recargar_db(self, pool: Any) -> bool:
        """Comprueba de forma periódica si la base de datos contiene una versión más reciente.

        En caso de indisponibilidad de la base de datos o ausencia de la tabla,
        mantiene de forma segura los umbrales en memoria RAM sin interrumpir el servicio.
        """
        if not pool:
            return False

        query = """
        SELECT role_group, parameter, value_numeric, updated_at
        FROM alert_thresholds;
        """
        try:
            async with pool.acquire() as conn:
                filas = await conn.fetch(query)

            if not filas:
                return False

            max_updated_at: datetime | None = None
            agrupados: dict[str, dict[str, float]] = {
                "router": {},
                "client": {},
                "client_mute": {},
                "global": {},
            }

            for f in filas:
                grp = str(f["role_group"])
                param = str(f["parameter"])
                val = float(f["value_numeric"])
                up_at = f["updated_at"]

                if up_at and (max_updated_at is None or up_at > max_updated_at):
                    max_updated_at = up_at

                if grp in agrupados:
                    agrupados[grp][param] = val

            # Si la marca de tiempo de DB es posterior a la última recarga, actualizar
            if max_updated_at and max_updated_at > self.ultima_recarga:
                v = int(max_updated_at.timestamp())
                self.actualizar_desde_dict({"version": v, "umbrales": agrupados})
                logger.info("Umbrales sincronizados desde base de datos vía fallback periódico (v%d)", v)
                return True

            return False
        except Exception as e:
            logger.debug("Sondeo periódico de umbrales omitido (DB no accesible o tabla inexistente): %s", e)
            return False

    async def verificar_y_recargar_routers_db(self, pool: Any) -> bool:
        """Restaura o sincroniza desde PostgreSQL la lista de routers reconocidos en Andalucía."""
        if not pool:
            return False

        query = """
        SELECT node_id
        FROM coordinated_routers_sync;
        """
        try:
            async with pool.acquire() as conn:
                filas = await conn.fetch(query)

            normalizados = frozenset(
                nid
                for nid in (self.normalizar_node_id(str(f["node_id"])) for f in filas)
                if nid
            )
            if normalizados:
                self.esperando_sincronizacion_inicial = False
            if normalizados != self.routers_coordinados:
                self.routers_coordinados = normalizados
                logger.info(
                    "Routers reconocidos en Andalucía sincronizados desde DB (%d nodos)",
                    len(self.routers_coordinados),
                )
                return True

            return False
        except Exception as e:
            logger.debug("Sondeo de routers coordinados omitido (DB no accesible o tabla inexistente): %s", e)
            return False
