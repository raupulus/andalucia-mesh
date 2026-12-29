"""Regla rafaga-masiva: detección de emisión simultánea masiva en la malla."""

from typing import ClassVar, Literal

from pydantic import BaseModel

from detector.motor.protocolos import Alerta, AlertaAbierta, Contexto, registrar


class ConfigRafagaMasiva(BaseModel):
    """Configuración para la regla rafaga-masiva."""

    activa: bool = True
    ventana_s: int = 120
    nodos_minimos: int = 50
    factor_linea_base: float = 5.0
    resolver_min: int = 15


@registrar
class ReglaRafagaMasiva:
    """Detecta ráfagas colectivas donde un número anómalo de nodos emite en un corto intervalo."""

    id: ClassVar[str] = "rafaga-masiva"
    nombre: ClassVar[str] = "Ráfaga masiva simultánea"
    descripcion: ClassVar[str] = "Múltiples nodos emitiendo de forma sincronizada en la malla"
    fase: ClassVar[Literal["mvp", "ampliacion"]] = "mvp"
    afecta_malla: ClassVar[bool] = True
    riesgos: ClassVar[tuple[str, ...]] = ("alto",)
    tipos: ClassVar[tuple[str, ...]] = ("infraestructura",)
    suscrita_a: ClassVar[frozenset[str]] = frozenset({"all"})
    Config: ClassVar[type[BaseModel]] = ConfigRafagaMasiva

    def __init__(self, config: ConfigRafagaMasiva | None = None) -> None:
        """Inicializa la regla."""
        self.config = config or ConfigRafagaMasiva()

    def _cfg(self, ctx: Contexto) -> ConfigRafagaMasiva:
        """Resuelve los umbrales dinámicos desde GestorUmbrales o la configuración local."""
        if ctx.umbrales is None:
            return self.config
        g = ctx.umbrales.config.global_rules
        return ConfigRafagaMasiva(
            activa=self.config.activa,
            ventana_s=g.rafaga_masiva_window_s,
            nodos_minimos=g.rafaga_masiva_min_nodes,
            factor_linea_base=g.rafaga_masiva_baseline_factor,
            resolver_min=g.rafaga_masiva_resolve_min,
        )

    def comprobar(self, ctx: Contexto) -> list[Alerta]:
        """Evalúa el recuento de nodos únicos observados en los últimos 120 segundos."""
        cfg = self._cfg(ctx)
        total_nodos, lista_nodos = ctx.bases.actividad_malla_reciente(
            ctx.estado,
            ctx.ahora,
            ventana_s=cfg.ventana_s,
        )

        # Línea base histórica aprendida en la misma franja horaria (o 10.0 nominal sin historia)
        base = ctx.bases.base_actividad_malla(ctx.estado, ctx.ahora)
        umbral = max(cfg.nodos_minimos, int(cfg.factor_linea_base * base))

        if total_nodos >= umbral:
            lista_recortada = tuple(lista_nodos[: ctx.general.nodos_max_lista])
            return [
                Alerta(
                    regla=self.id,
                    riesgo="alto",
                    mensaje=f"{total_nodos} nodos han emitido a la vez en {cfg.ventana_s} s",
                    nodo="all",
                    nodos=lista_recortada,
                    datos={
                        "nodos_total": total_nodos,
                        "ventana_s": cfg.ventana_s,
                        "base": base,
                        "umbral": umbral,
                    },
                )
            ]

        return []

    def sigue_activa(self, ctx: Contexto, abierta: AlertaAbierta) -> bool:
        """La alerta se resuelve tras resolver_min bajo el umbral de nodos simultáneos (o al elevar el mínimo)."""
        cfg = self._cfg(ctx)
        total_nodos, _ = ctx.bases.actividad_malla_reciente(
            ctx.estado,
            ctx.ahora,
            ventana_s=cfg.ventana_s,
        )
        if (
            "nodos_total" in abierta.datos
            and int(abierta.datos["nodos_total"]) < cfg.nodos_minimos
            and total_nodos < cfg.nodos_minimos
        ):
            return False

        return not (
            total_nodos < cfg.nodos_minimos
            and (ctx.ahora - abierta.evidencia_en).total_seconds() >= cfg.resolver_min * 60
        )
