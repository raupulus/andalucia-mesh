"""Regla config-intervals: detección de cadencia sostenida de emisión por debajo de los mínimos del rol."""

import statistics
from datetime import timedelta
from typing import ClassVar, Literal

from pydantic import BaseModel

from detector.modelos import PaqueteDecodificado
from detector.motor.estado import EstadoNodo
from detector.motor.protocolos import Alerta, AlertaAbierta, Contexto, registrar
from detector.motor.umbrales import GestorUmbrales, UmbralesGrupo

ETIQUETAS_VARIANTE: dict[str, str] = {
    "nodeinfo": "NodeInfo",
    "device_metrics": "telemetría de dispositivo",
    "environment_metrics": "telemetría ambiental/energía",
    "position": "posición GPS",
}


class ConfigIntervals(BaseModel):
    """Configuración base para la regla config-intervals."""

    activa: bool = True
    muestras_minimas: int = 4
    resolver_h: int = 24


def _formatear_intervalo(segundos: float) -> str:
    """Formatea una duración en segundos en unidades legibles (min u h)."""
    if segundos >= 3600:
        horas = segundos / 3600.0
        return f"{horas:.1f} h" if horas % 1 else f"{int(horas)} h"
    minutos = segundos / 60.0
    if minutos >= 1:
        return f"{minutos:.0f} min"
    return f"{int(round(segundos))} s"


def _umbrales_variante(grupo: UmbralesGrupo, variante: str) -> tuple[int, int]:
    """Devuelve (intervalo_minimo_s, intervalo_recomendado_s) para la variante dada según el grupo de rol."""
    if variante == "nodeinfo":
        return (grupo.nodeinfo_interval_min_s, grupo.nodeinfo_interval_recommended_s)
    if variante == "device_metrics":
        return (grupo.telemetry_interval_min_s, grupo.telemetry_interval_recommended_s)
    if variante == "environment_metrics":
        return (grupo.environment_interval_min_s, grupo.environment_interval_recommended_s)
    if variante == "position":
        return (grupo.position_interval_min_s, grupo.position_interval_recommended_s)
    return (0, 0)


@registrar
class ReglaConfigIntervals:
    """Supervisa que los nodos respeten los intervalos mínimos de difusión por rol en la malla."""

    id: ClassVar[str] = "config-intervals"
    nombre: ClassVar[str] = "Intervalos de emisión agresivos"
    descripcion: ClassVar[str] = (
        "Cadencia sostenida de difusión broadcast (NodeInfo, telemetría o posición) por debajo del mínimo para su rol"
    )
    fase: ClassVar[Literal["mvp", "ampliacion"]] = "ampliacion"
    afecta_malla: ClassVar[bool] = False
    riesgos: ClassVar[tuple[str, ...]] = ("bajo", "medio")
    tipos: ClassVar[tuple[str, ...]] = ("infraestructura", "clientes")
    suscrita_a: ClassVar[frozenset[str]] = frozenset({"telemetry", "nodeinfo", "position"})
    Config: ClassVar[type[BaseModel]] = ConfigIntervals

    def __init__(self, config: ConfigIntervals | None = None) -> None:
        """Inicializa la regla con su configuración."""
        self.config = config or ConfigIntervals()

    def _parametros_globales(self, ctx: Contexto) -> tuple[int, int]:
        """Obtiene (muestras_minimas, resolver_h) desde GestorUmbrales o configuración local."""
        if ctx.umbrales is not None:
            g = ctx.umbrales.config.global_rules
            return (max(2, g.config_intervals_min_samples), max(1, g.config_intervals_resolve_h))
        return (max(2, self.config.muestras_minimas), max(1, self.config.resolver_h))

    def _evaluar_variante_nodo(
        self,
        nodo: EstadoNodo,
        variante: str,
        grupo: UmbralesGrupo,
        min_muestras: int,
        resolver_h: int,
        ctx: Contexto,
    ) -> tuple[float, int, int, int] | None:
        """Evalúa si una variante presenta cadencia sostenida inferior al mínimo permitido.

        Devuelve (mediana_s, min_s, rec_s, num_intervalos) si incumple, o None si es válida.
        """
        min_s, rec_s = _umbrales_variante(grupo, variante)
        if min_s <= 0:
            return None

        dq = nodo.broadcast_variant_timestamps.get(variante)
        if not dq or len(dq) < min_muestras + 1:
            return None

        limite_ventana = ctx.ahora - timedelta(hours=resolver_h)
        recientes = [ts for ts in dq if ts >= limite_ventana]
        if len(recientes) < min_muestras + 1:
            return None

        ultimos = recientes[-(min_muestras + 1) :]
        deltas = [
            (ultimos[i] - ultimos[i - 1]).total_seconds()
            for i in range(1, len(ultimos))
            if (ultimos[i] - ultimos[i - 1]).total_seconds() > 0
        ]
        if len(deltas) < min_muestras:
            return None

        # Si el último intervalo observado o el silencio actual ya superan el mínimo permitido, no hay cadencia agresiva
        silencio_actual_s = (ctx.ahora - ultimos[-1]).total_seconds()
        if deltas[-1] >= min_s or silencio_actual_s >= max(min_s * 1.25, 1800.0):
            return None

        mediana_s = float(statistics.median(deltas))
        if mediana_s < min_s:
            return (mediana_s, min_s, rec_s, len(deltas))
        return None

    def comprobar(self, ctx: Contexto) -> list[Alerta]:
        """Comprueba si el paquete broadcast actual confirma una cadencia sostenida excesiva."""
        if ctx.nodo is None or not isinstance(ctx.evento, PaqueteDecodificado):
            return []

        if ctx.evento.to not in ("^all", "ffffffff", "*"):
            return []

        payload = ctx.evento.payload or {}
        variante = EstadoNodo._resolver_variante_broadcast(ctx.evento.portnum, payload)
        if variante is None:
            return []

        gestor = ctx.umbrales or GestorUmbrales()
        es_infra = ctx.es_infraestructura(ctx.nodo.node_id)
        rol_eval = "ROUTER" if es_infra else ctx.nodo.role
        grupo = gestor.obtener_grupo(rol_eval)
        min_muestras, resolver_h = self._parametros_globales(ctx)

        resultado = self._evaluar_variante_nodo(
            nodo=ctx.nodo,
            variante=variante,
            grupo=grupo,
            min_muestras=min_muestras,
            resolver_h=resolver_h,
            ctx=ctx,
        )
        if resultado is None:
            return []

        mediana_s, min_s, rec_s, num_intervalos = resultado
        riesgo = "medio" if mediana_s < (min_s / 4.0) else "bajo"
        etiqueta = ETIQUETAS_VARIANTE.get(variante, variante)
        nombre_corto = ctx.nodo.short or ctx.nodo.node_id

        return [
            Alerta(
                regla=self.id,
                riesgo=riesgo,
                mensaje=(
                    f"{nombre_corto} difunde {etiqueta} cada {_formatear_intervalo(mediana_s)} "
                    f"(mínimo {_formatear_intervalo(min_s)}, recomendado {_formatear_intervalo(rec_s)})"
                ),
                nodo=ctx.nodo.node_id,
                datos={
                    "variante": variante,
                    "mediana_s": round(mediana_s, 1),
                    "minimo_s": min_s,
                    "recomendado_s": rec_s,
                    "muestras": num_intervalos,
                    "rol": ctx.nodo.role,
                    "provincia": ctx.nodo.province or "FUERA",
                    "dentro_andalucia": ctx.nodo.dentro_andalucia,
                },
            )
        ]

    def sigue_activa(self, ctx: Contexto, abierta: AlertaAbierta) -> bool:
        """Determina si alguna variante del nodo mantiene aún una cadencia inferior al mínimo de su rol."""
        nodo = ctx.estado.nodes.get(abierta.nodo)
        if nodo is None:
            return False

        min_muestras, resolver_h = self._parametros_globales(ctx)
        if (ctx.ahora - abierta.evidencia_en).total_seconds() >= resolver_h * 3600:
            return False

        gestor = ctx.umbrales or GestorUmbrales()
        es_infra = ctx.es_infraestructura(nodo.node_id)
        rol_eval = "ROUTER" if es_infra else nodo.role
        grupo = gestor.obtener_grupo(rol_eval)

        for variante in ETIQUETAS_VARIANTE:
            if (
                self._evaluar_variante_nodo(
                    nodo=nodo,
                    variante=variante,
                    grupo=grupo,
                    min_muestras=min_muestras,
                    resolver_h=resolver_h,
                    ctx=ctx,
                )
                is not None
            ):
                return True

        return False
