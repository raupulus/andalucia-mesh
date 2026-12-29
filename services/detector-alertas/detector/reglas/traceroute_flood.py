"""Regla traceroute-flood: supervisión de lanzamientos abusivos de traceroutes."""

from datetime import timedelta
from typing import ClassVar, Literal

from pydantic import BaseModel

from detector.motor.protocolos import Alerta, AlertaAbierta, Contexto, registrar


class ConfigTracerouteFlood(BaseModel):
    """Configuración de umbrales para la regla traceroute-flood."""

    activa: bool = True
    ventana_min: int = 30
    umbral_medio: int = 10
    umbral_alto: int = 20
    resolver_min: int = 30


@registrar
class ReglaTracerouteFlood:
    """Supervisa el lanzamiento excesivo de traceroutes en ventana de 30 minutos."""

    id: ClassVar[str] = "traceroute-flood"
    nombre: ClassVar[str] = "Abuso de traceroutes"
    descripcion: ClassVar[str] = "Emisión excesiva de traceroutes en 30 min (10-19 medio, ≥ 20 alto)"
    fase: ClassVar[Literal["mvp", "ampliacion"]] = "ampliacion"
    afecta_malla: ClassVar[bool] = False
    riesgos: ClassVar[tuple[str, ...]] = ("medio", "alto")
    tipos: ClassVar[tuple[str, ...]] = ("infraestructura", "clientes")
    suscrita_a: ClassVar[frozenset[str]] = frozenset({"traceroute"})
    Config: ClassVar[type[BaseModel]] = ConfigTracerouteFlood

    def __init__(self, config: ConfigTracerouteFlood | None = None) -> None:
        """Inicializa la regla."""
        self.config = config or ConfigTracerouteFlood()

    def _cfg(self, ctx: Contexto) -> ConfigTracerouteFlood:
        """Resuelve los umbrales dinámicos desde GestorUmbrales o la configuración local."""
        if ctx.umbrales is None:
            return self.config
        g = ctx.umbrales.config.global_rules
        return ConfigTracerouteFlood(
            activa=self.config.activa,
            ventana_min=g.traceroute_flood_window_min,
            umbral_medio=g.traceroute_flood_med,
            umbral_alto=g.traceroute_flood_high,
            resolver_min=g.traceroute_flood_resolve_min,
        )

    def comprobar(self, ctx: Contexto) -> list[Alerta]:
        """Evalúa si el nodo emisor supera los umbrales de traceroutes en 30 minutos."""
        if ctx.nodo is None:
            return []

        cfg = self._cfg(ctx)
        limite = ctx.ahora - timedelta(minutes=cfg.ventana_min)
        recientes = [t for t in ctx.nodo.traceroute_timestamps_1h if t >= limite]
        cuenta = len(recientes)

        riesgo: str | None = None
        if cuenta >= cfg.umbral_alto:
            riesgo = "alto"
        elif cuenta >= cfg.umbral_medio:
            riesgo = "medio"

        if riesgo is not None:
            nombre_corto = ctx.nodo.short or ctx.nodo.node_id
            return [
                Alerta(
                    regla=self.id,
                    riesgo=riesgo,
                    mensaje=f"{nombre_corto} ha lanzado {cuenta} traceroutes en los últimos {cfg.ventana_min} min",
                    nodo=ctx.nodo.node_id,
                    datos={
                        "traceroutes_30m": cuenta,
                        "ventana_min": cfg.ventana_min,
                        "provincia": ctx.nodo.province or "FUERA",
                        "dentro_andalucia": ctx.nodo.dentro_andalucia,
                    },
                )
            ]
        return []

    def sigue_activa(self, ctx: Contexto, abierta: AlertaAbierta) -> bool:
        """Determina si la alerta sigue activa o si han pasado resolver_min sin traceroutes (o subió el umbral)."""
        nodo = ctx.estado.nodes.get(abierta.nodo)
        if nodo is None:
            return True

        cfg = self._cfg(ctx)
        c_actual = len([t for t in nodo.traceroute_timestamps_1h if t >= ctx.ahora - timedelta(minutes=cfg.ventana_min)])
        if (
            "traceroutes_30m" in abierta.datos
            and max(c_actual, int(abierta.datos["traceroutes_30m"])) < cfg.umbral_medio
        ):
            return False

        limite = ctx.ahora - timedelta(minutes=cfg.resolver_min)
        recientes = [t for t in nodo.traceroute_timestamps_1h if t >= limite]
        return len(recientes) > 0
