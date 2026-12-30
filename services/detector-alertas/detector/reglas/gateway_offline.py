"""Regla gateway-offline: detección de pasarelas MQTT inactivas."""

from datetime import timedelta
from typing import ClassVar, Literal

from pydantic import BaseModel, Field

from detector.motor.protocolos import Alerta, AlertaAbierta, Contexto, registrar


class ConfigMedioGatewayOffline(BaseModel):
    """Parámetros de umbral medio para gateway-offline."""

    minimo_min: float = 15.0
    factor_intervalo: float = 3.0


class ConfigGatewayOffline(BaseModel):
    """Configuración para la regla gateway-offline."""

    activa: bool = True
    medio: ConfigMedioGatewayOffline = Field(default_factory=ConfigMedioGatewayOffline)
    alto_min: float = 120.0


@registrar
class ReglaGatewayOffline:
    """Detecta pasarelas MQTT que dejan de reportar paquetes según su periodicidad habitual."""

    id: ClassVar[str] = "gateway-offline"
    nombre: ClassVar[str] = "Gateway desconectado"
    descripcion: ClassVar[str] = "Pasarela que deja de publicar recepciones en el broker MQTT"
    fase: ClassVar[Literal["mvp", "ampliacion"]] = "mvp"
    afecta_malla: ClassVar[bool] = False
    riesgos: ClassVar[tuple[str, ...]] = ("medio", "alto")
    tipos: ClassVar[tuple[str, ...]] = ("infraestructura",)
    suscrita_a: ClassVar[frozenset[str]] = frozenset()  # Evaluación en tick
    Config: ClassVar[type[BaseModel]] = ConfigGatewayOffline

    def __init__(self, config: ConfigGatewayOffline | None = None) -> None:
        """Inicializa la regla."""
        self.config = config or ConfigGatewayOffline()

    def _cfg(self, ctx: Contexto) -> ConfigGatewayOffline:
        """Resuelve los umbrales dinámicos desde GestorUmbrales o la configuración local."""
        if ctx.umbrales is None:
            return self.config
        g = ctx.umbrales.config.global_rules
        return ConfigGatewayOffline(
            activa=self.config.activa,
            medio=ConfigMedioGatewayOffline(
                minimo_min=g.gateway_offline_med_min,
                factor_intervalo=g.gateway_offline_factor,
            ),
            alto_min=g.gateway_offline_high_min,
        )

    def comprobar(self, ctx: Contexto) -> list[Alerta]:
        """Evalúa todos los gateways conocidos y genera alertas si superan el tiempo de silencio."""
        cfg = self._cfg(ctx)
        alertas: list[Alerta] = []
        dias_seguimiento = getattr(ctx.general, "seguimiento_dias", 7)
        if not isinstance(dias_seguimiento, (int, float)):
            dias_seguimiento = 7
        limite_seguimiento = ctx.ahora - timedelta(days=float(dias_seguimiento))

        for gw in ctx.estado.gateways.values():
            # Pasarelas sin actividad durante más de seguimiento_dias dejan de vigilarse
            if gw.last_seen_at < limite_seguimiento:
                continue

            inicio_silencio = max(gw.last_seen_at, ctx.estado.started_at)
            silencio_s = (ctx.ahora - inicio_silencio).total_seconds()
            silencio_min = silencio_s / 60.0

            intervalo_s = ctx.bases.intervalo_tipico_gateway(gw, ctx.ahora)
            if intervalo_s is not None:
                umbral_medio_min = max(
                    cfg.medio.minimo_min,
                    (cfg.medio.factor_intervalo * intervalo_s) / 60.0,
                )
            else:
                umbral_medio_min = cfg.medio.minimo_min

            riesgo: str | None = None
            umbral_aplicado: float = 0.0

            if silencio_min >= cfg.alto_min:
                riesgo = "alto"
                umbral_aplicado = cfg.alto_min
            elif silencio_min >= umbral_medio_min:
                riesgo = "medio"
                umbral_aplicado = umbral_medio_min

            if riesgo is not None:
                nodo_info = ctx.estado.nodes.get(gw.gateway_id)
                nombre_corto = (nodo_info.short if nodo_info else None) or gw.gateway_id
                alertas.append(
                    Alerta(
                        regla=self.id,
                        riesgo=riesgo,
                        mensaje=f"El gateway {nombre_corto} no publica desde hace {round(silencio_min, 1)} min",
                        nodo=gw.gateway_id,
                        datos={
                            "ultimo_mensaje": gw.last_seen_at.isoformat(),
                            "silencio_min": round(silencio_min, 1),
                            "intervalo_tipico_s": round(intervalo_s, 1) if intervalo_s else None,
                            "umbral_min": round(umbral_aplicado, 1),
                        },
                    )
                )

        return alertas

    def sigue_activa(self, ctx: Contexto, abierta: AlertaAbierta) -> bool:
        """La alerta se resuelve al reconectar, al superar seguimiento_dias o si se relaja el umbral."""
        gw = ctx.estado.gateways.get(abierta.nodo)
        if gw is None:
            return False
        if gw.last_seen_at > abierta.abierta_en:
            return False

        # Pasarelas sin actividad MQTT durante más de seguimiento_dias dejan de vigilarse
        dias_seguimiento = getattr(ctx.general, "seguimiento_dias", 7)
        if not isinstance(dias_seguimiento, (int, float)):
            dias_seguimiento = 7
        limite_seguimiento = ctx.ahora - timedelta(days=float(dias_seguimiento))
        if gw.last_seen_at < limite_seguimiento:
            return False

        cfg = self._cfg(ctx)
        inicio_silencio = max(gw.last_seen_at, ctx.estado.started_at)
        silencio_min = (ctx.ahora - inicio_silencio).total_seconds() / 60.0
        intervalo_s = ctx.bases.intervalo_tipico_gateway(gw, ctx.ahora)
        umbral_medio_min = (
            max(cfg.medio.minimo_min, (cfg.medio.factor_intervalo * intervalo_s) / 60.0)
            if intervalo_s is not None
            else cfg.medio.minimo_min
        )
        umbral_minimo = min(umbral_medio_min, cfg.alto_min)
        return silencio_min >= umbral_minimo
