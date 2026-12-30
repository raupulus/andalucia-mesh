"""Regla gateway-no-traffic: pasarela con transceptor LoRa sordo o bloqueado."""

from datetime import timedelta
from typing import ClassVar, Literal

from pydantic import BaseModel

from detector.motor.protocolos import Alerta, AlertaAbierta, Contexto, registrar


class ConfigGatewayNoTraffic(BaseModel):
    """Configuración para la regla gateway-no-traffic."""

    activa: bool = True
    ventana_s: int = 3600  # 1 hora
    umbral_min: float = 60.0


@registrar
class ReglaGatewayNoTraffic:
    """Detecta pasarelas conectadas que no reciben tráfico LoRa por posible bloqueo del chip de radio."""

    id: ClassVar[str] = "gateway-no-traffic"
    nombre: ClassVar[str] = "Pasarela sin tráfico LoRa"
    descripcion: ClassVar[str] = "Pasarela conectada pero sin recepciones LoRa durante más de 1 hora (radio sorda)"
    fase: ClassVar[Literal["mvp", "ampliacion"]] = "ampliacion"
    afecta_malla: ClassVar[bool] = False
    riesgos: ClassVar[tuple[str, ...]] = ("bajo",)
    tipos: ClassVar[tuple[str, ...]] = ("infraestructura",)
    suscrita_a: ClassVar[frozenset[str]] = frozenset()  # Evaluación en tick
    Config: ClassVar[type[BaseModel]] = ConfigGatewayNoTraffic

    def __init__(self, config: ConfigGatewayNoTraffic | None = None) -> None:
        """Inicializa la regla con su configuración."""
        self.config = config or ConfigGatewayNoTraffic()

    def _cfg(self, ctx: Contexto) -> ConfigGatewayNoTraffic:
        """Resuelve los umbrales dinámicos desde GestorUmbrales o la configuración local."""
        if ctx.umbrales is None:
            return self.config
        g = ctx.umbrales.config.global_rules
        return ConfigGatewayNoTraffic(
            activa=self.config.activa,
            ventana_s=int(round(g.gateway_no_traffic_min * 60)),
            umbral_min=g.gateway_no_traffic_min,
        )

    def comprobar(self, ctx: Contexto) -> list[Alerta]:
        """Evalúa pasarelas con historial de recepciones que lleven más de 1 hora sin tráfico LoRa."""
        cfg = self._cfg(ctx)
        alertas: list[Alerta] = []
        dias_seguimiento = getattr(ctx.general, "seguimiento_dias", 7)
        if not isinstance(dias_seguimiento, (int, float)):
            dias_seguimiento = 7
        limite_seguimiento = ctx.ahora - timedelta(days=float(dias_seguimiento))

        for gw in ctx.estado.gateways.values():
            if not gw.has_prior_traffic or gw.last_lora_rx_at is None:
                continue

            # Pasarelas sin actividad durante más de seguimiento_dias dejan de vigilarse
            if gw.last_lora_rx_at < limite_seguimiento:
                continue

            silencio_s = (ctx.ahora - gw.last_lora_rx_at).total_seconds()
            silencio_min = silencio_s / 60.0

            # Si la pasarela tampoco ha dado señales de vida por MQTT desde su última recepción LoRa
            # (es decir, está completamente desconectada), la incidencia corresponde a gateway-offline.
            umbral_offline_s = (
                ctx.umbrales.config.global_rules.gateway_offline_med_min * 60.0
                if ctx.umbrales is not None
                else 900.0
            )
            silencio_mqtt_s = (ctx.ahora - gw.last_seen_at).total_seconds()
            if gw.last_seen_at <= gw.last_lora_rx_at and silencio_mqtt_s >= umbral_offline_s:
                continue

            if silencio_s >= cfg.ventana_s:
                nodo_info = ctx.estado.nodes.get(gw.gateway_id)
                nombre_corto = (nodo_info.short if nodo_info else None) or gw.gateway_id

                alertas.append(
                    Alerta(
                        regla=self.id,
                        riesgo="bajo",
                        mensaje=(
                            f"El gateway {nombre_corto} no recibe tráfico LoRa desde hace "
                            f"{round(silencio_min, 1)} min (posible radio bloqueada)"
                        ),
                        nodo=gw.gateway_id,
                        datos={
                            "ultimo_paquete": gw.last_lora_rx_at.isoformat(),
                            "silencio_min": round(silencio_min, 1),
                            "umbral_min": cfg.umbral_min,
                        },
                        tipo="infraestructura",
                    )
                )

        return alertas

    def sigue_activa(self, ctx: Contexto, abierta: AlertaAbierta) -> bool:
        """La alerta se resuelve al recibir tráfico LoRa, superar seguimiento_dias o relajar el umbral."""
        gw = ctx.estado.gateways.get(abierta.nodo)
        if gw is None or gw.last_lora_rx_at is None:
            return False
        if gw.last_lora_rx_at > abierta.abierta_en:
            return False

        dias_seguimiento = getattr(ctx.general, "seguimiento_dias", 7)
        if not isinstance(dias_seguimiento, (int, float)):
            dias_seguimiento = 7
        limite_seguimiento = ctx.ahora - timedelta(days=float(dias_seguimiento))
        if gw.last_lora_rx_at < limite_seguimiento:
            return False

        cfg = self._cfg(ctx)
        if cfg.ventana_s <= 0:
            return False
        return (ctx.ahora - gw.last_lora_rx_at).total_seconds() >= cfg.ventana_s
