"""Regla infra-silent: detección de routers de infraestructura inactivos."""

from datetime import timedelta
from typing import ClassVar, Literal

from pydantic import BaseModel, Field

from detector.motor.protocolos import Alerta, AlertaAbierta, Contexto, registrar
from detector.motor.umbrales import GestorUmbrales


class ConfigMedioInfraSilent(BaseModel):
    """Parámetros de umbral medio para infra-silent."""

    minimo_h: float = 6.0
    factor_intervalo: float = 3.0


class ConfigInfraSilent(BaseModel):
    """Configuración para la regla infra-silent."""

    activa: bool = True
    medio: ConfigMedioInfraSilent = Field(default_factory=ConfigMedioInfraSilent)
    alto_h: float = 24.0


@registrar
class ReglaInfraSilent:
    """Detecta routers que dejan de emitir paquetes en base a su periodicidad habitual."""

    id: ClassVar[str] = "infra-silent"
    nombre: ClassVar[str] = "Router silente"
    descripcion: ClassVar[str] = "Router de infraestructura que deja de oírse según su intervalo típico"
    fase: ClassVar[Literal["mvp", "ampliacion"]] = "mvp"
    afecta_malla: ClassVar[bool] = False
    riesgos: ClassVar[tuple[str, ...]] = ("medio", "alto")
    tipos: ClassVar[tuple[str, ...]] = ("infraestructura",)
    suscrita_a: ClassVar[frozenset[str]] = frozenset()  # Evaluación en tick
    Config: ClassVar[type[BaseModel]] = ConfigInfraSilent

    def __init__(self, config: ConfigInfraSilent | None = None) -> None:
        """Inicializa la regla."""
        self.config = config or ConfigInfraSilent()

    def comprobar(self, ctx: Contexto) -> list[Alerta]:
        """Evalúa todos los routers registrados y genera alertas si superan los umbrales de silencio."""
        alertas: list[Alerta] = []

        gestor = ctx.umbrales or GestorUmbrales()
        umbrales_rtr = gestor.obtener_grupo("ROUTER")

        if ctx.umbrales is not None:
            silence_warn = umbrales_rtr.silence_warning_h
            silence_crit = umbrales_rtr.silence_critical_h
            if silence_warn <= 0 and silence_crit <= 0:
                return []
            min_medio_h = silence_warn
            alto_h = silence_crit
            factor_intervalo = ctx.umbrales.config.global_rules.infra_silent_interval_factor
        else:
            min_medio_h = self.config.medio.minimo_h
            alto_h = self.config.alto_h
            factor_intervalo = self.config.medio.factor_intervalo

        dias_seguimiento = getattr(ctx.general, "seguimiento_dias", 7)
        if not isinstance(dias_seguimiento, (int, float)):
            dias_seguimiento = 7
        limite_seguimiento = ctx.ahora - timedelta(days=float(dias_seguimiento))

        for nodo in ctx.estado.nodes.values():
            rol = (nodo.role or "").strip().upper()
            es_infra = ctx.es_infraestructura(nodo.node_id) or rol in ctx.bases.infra_roles
            if not es_infra:
                continue

            # Routers sin actividad durante más de seguimiento_dias dejan de vigilarse
            if nodo.last_seen < limite_seguimiento:
                continue

            # El silencio se computa desde max(último visto, arranque del detector)
            inicio_silencio = max(nodo.last_seen, ctx.estado.started_at)
            silencio_s = (ctx.ahora - inicio_silencio).total_seconds()
            silencio_h = silencio_s / 3600.0

            intervalo_s = ctx.bases.intervalo_tipico_nodo(nodo, ctx.ahora)
            if intervalo_s is not None and min_medio_h > 0:
                umbral_medio_h = max(
                    min_medio_h,
                    (factor_intervalo * intervalo_s) / 3600.0,
                )
            else:
                umbral_medio_h = min_medio_h

            riesgo: str | None = None
            umbral_aplicado: float = 0.0

            if alto_h > 0 and silencio_h >= alto_h:
                riesgo = "alto"
                umbral_aplicado = alto_h
            elif min_medio_h > 0 and silencio_h >= umbral_medio_h:
                riesgo = "medio"
                umbral_aplicado = umbral_medio_h

            if riesgo is not None:
                nombre_corto = nodo.short or nodo.node_id
                alertas.append(
                    Alerta(
                        regla=self.id,
                        riesgo=riesgo,
                        mensaje=f"{nombre_corto} no se oye desde hace {round(silencio_h, 1)} h",
                        nodo=nodo.node_id,
                        datos={
                            "ultimo_visto": nodo.last_seen.isoformat(),
                            "silencio_h": round(silencio_h, 1),
                            "intervalo_tipico_s": round(intervalo_s, 1) if intervalo_s else None,
                            "umbral_h": round(umbral_aplicado, 1),
                        },
                    )
                )

        return alertas

    def sigue_activa(self, ctx: Contexto, abierta: AlertaAbierta) -> bool:
        """La alerta se resuelve cuando el router emite de nuevo o si el umbral se elevó por encima del silencio."""
        nodo = ctx.estado.nodes.get(abierta.nodo)
        if nodo is None:
            return False
        if nodo.last_seen > abierta.abierta_en:
            return False

        gestor = ctx.umbrales or GestorUmbrales()
        umbrales_rtr = gestor.obtener_grupo("ROUTER")
        if ctx.umbrales is not None:
            min_medio_h = umbrales_rtr.silence_warning_h
            alto_h = umbrales_rtr.silence_critical_h
            if min_medio_h <= 0 and alto_h <= 0:
                return False
            factor_intervalo = ctx.umbrales.config.global_rules.infra_silent_interval_factor
        else:
            min_medio_h = self.config.medio.minimo_h
            alto_h = self.config.alto_h
            factor_intervalo = self.config.medio.factor_intervalo

        inicio_silencio = max(nodo.last_seen, ctx.estado.started_at)
        silencio_h = (ctx.ahora - inicio_silencio).total_seconds() / 3600.0
        intervalo_s = ctx.bases.intervalo_tipico_nodo(nodo, ctx.ahora)
        if intervalo_s is not None and min_medio_h > 0:
            umbral_medio_h = max(min_medio_h, (factor_intervalo * intervalo_s) / 3600.0)
        else:
            umbral_medio_h = min_medio_h

        umbrales_activos = [u for u in (umbral_medio_h, alto_h) if u > 0]
        if not umbrales_activos:
            return False
        return silencio_h >= min(umbrales_activos)
