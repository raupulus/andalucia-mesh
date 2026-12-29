"""Regla airtime-high: supervisión del ciclo de trabajo de transmisión propio."""

from typing import ClassVar, Literal

from pydantic import BaseModel

from detector.modelos import PaqueteDecodificado
from detector.motor.protocolos import Alerta, AlertaAbierta, Contexto, registrar


class ConfigAirtimeHigh(BaseModel):
    """Configuración de umbrales para la regla airtime-high."""

    activa: bool = True
    bajo: float = 4.0
    medio: float = 6.0
    alto: float = 8.0
    resolver: float = 3.0


@registrar
class ReglaAirtimeHigh:
    """Supervisa el porcentaje de tiempo de aire propio empleado por un nodo."""

    id: ClassVar[str] = "airtime-high"
    nombre: ClassVar[str] = "Uso de tiempo de aire excesivo"
    descripcion: ClassVar[str] = (
        "Tiempo de aire propio por encima de límites operativos (bajo > 4 %, medio > 6 %, alto > 8 %)"
    )
    fase: ClassVar[Literal["mvp", "ampliacion"]] = "ampliacion"
    afecta_malla: ClassVar[bool] = False
    riesgos: ClassVar[tuple[str, ...]] = ("bajo", "medio", "alto")
    tipos: ClassVar[tuple[str, ...]] = ("infraestructura", "clientes")
    suscrita_a: ClassVar[frozenset[str]] = frozenset({"telemetry"})
    Config: ClassVar[type[BaseModel]] = ConfigAirtimeHigh

    def __init__(self, config: ConfigAirtimeHigh | None = None) -> None:
        """Inicializa la regla con su configuración."""
        self.config = config or ConfigAirtimeHigh()

    def _cfg(self, ctx: Contexto) -> ConfigAirtimeHigh:
        """Resuelve los umbrales dinámicos desde GestorUmbrales o la configuración local."""
        if ctx.umbrales is None:
            return self.config
        g = ctx.umbrales.config.global_rules
        return ConfigAirtimeHigh(
            activa=self.config.activa,
            bajo=g.airtime_low_pct,
            medio=g.airtime_med_pct,
            alto=g.airtime_high_pct,
            resolver=g.airtime_resolve_pct,
        )

    def comprobar(self, ctx: Contexto) -> list[Alerta]:
        """Evalúa si la métrica air_util_tx del nodo supera los umbrales configurados."""
        if ctx.nodo is None or not isinstance(ctx.evento, PaqueteDecodificado):
            return []

        cfg = self._cfg(ctx)
        payload = ctx.evento.payload or {}
        dm = payload.get("device_metrics") or {}
        ls = payload.get("local_stats") or {}

        air_val_raw = dm.get("air_util_tx") if dm.get("air_util_tx") is not None else ls.get("air_util_tx")
        if air_val_raw is None:
            return []

        try:
            air_val = float(air_val_raw)
        except (ValueError, TypeError):
            return []

        riesgo: str | None = None
        umbral_aplicado: float = 0.0

        if air_val > cfg.alto:
            riesgo = "alto"
            umbral_aplicado = cfg.alto
        elif air_val > cfg.medio:
            riesgo = "medio"
            umbral_aplicado = cfg.medio
        elif air_val > cfg.bajo:
            riesgo = "bajo"
            umbral_aplicado = cfg.bajo
        else:
            return []

        nombre_corto = ctx.nodo.short or ctx.nodo.node_id
        return [
            Alerta(
                regla=self.id,
                riesgo=riesgo,
                mensaje=f"{nombre_corto} supera el límite de ocupación de transmisión: {round(air_val, 1)}% de tiempo de aire",
                nodo=ctx.nodo.node_id,
                datos={
                    "air_util_tx": round(air_val, 2),
                    "umbral": umbral_aplicado,
                    "rol": ctx.nodo.role,
                },
            )
        ]

    def sigue_activa(self, ctx: Contexto, abierta: AlertaAbierta) -> bool:
        """Determina si la alerta sigue activa o si el tiempo de aire ha descendido."""
        nodo = ctx.estado.nodes.get(abierta.nodo)
        if nodo is None:
            return False

        cfg = self._cfg(ctx)
        if isinstance(ctx.evento, PaqueteDecodificado) and ctx.evento.from_node_id == abierta.nodo:
            payload = ctx.evento.payload or {}
            dm = payload.get("device_metrics") or {}
            ls = payload.get("local_stats") or {}
            air_val_raw = dm.get("air_util_tx") if dm.get("air_util_tx") is not None else ls.get("air_util_tx")
            if air_val_raw is not None:
                try:
                    if float(air_val_raw) <= cfg.resolver:
                        return False
                except (ValueError, TypeError):
                    pass

        # Evaluar también en Tick o tras recargar umbrales usando la última lectura conocida
        ultimo_air = nodo.last_air_util_tx
        if ultimo_air is None and "air_util_tx" in abierta.datos:
            try:
                ultimo_air = float(abierta.datos["air_util_tx"])
            except (ValueError, TypeError):
                ultimo_air = None
        if ultimo_air is not None and ultimo_air <= cfg.resolver:
            return False

        # Si han pasado más de 60 minutos sin nuevas muestras por encima del umbral, se resuelve
        return (ctx.ahora - abierta.actualizada_en).total_seconds() <= 3600
