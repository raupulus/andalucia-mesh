"""Regla private-chaff: detección de tráfico cifrado privado o de sensores saturando la malla pública."""

from datetime import timedelta
from typing import ClassVar, Literal

from pydantic import BaseModel

from detector.motor.protocolos import Alerta, AlertaAbierta, Contexto, registrar


class ConfigPrivateChaff(BaseModel):
    """Configuración de umbrales para la regla private-chaff."""

    activa: bool = True
    ventana_10m_min: int = 10
    umbral_10m_medio: int = 10
    ventana_1h_min: int = 60
    umbral_1h_medio: int = 30
    umbral_1h_alto: int = 60
    resolver_min: int = 30


@registrar
class ReglaPrivateChaff:
    """Supervisa paquetes no descifrados o canales privados ('other') que saturan la red LoRa compartida."""

    id: ClassVar[str] = "private-chaff"
    nombre: ClassVar[str] = "Tráfico cifrado privado en malla pública"
    descripcion: ClassVar[str] = "Paquetes privados o de sensores saturando repetidamente la red LoRa pública"
    fase: ClassVar[Literal["mvp", "ampliacion"]] = "ampliacion"
    afecta_malla: ClassVar[bool] = False
    riesgos: ClassVar[tuple[str, ...]] = ("medio", "alto")
    tipos: ClassVar[tuple[str, ...]] = ("infraestructura", "clientes")
    suscrita_a: ClassVar[frozenset[str]] = frozenset({"other"})
    Config: ClassVar[type[BaseModel]] = ConfigPrivateChaff

    def __init__(self, config: ConfigPrivateChaff | None = None) -> None:
        """Inicializa la regla."""
        self.config = config or ConfigPrivateChaff()

    def _cfg(self, ctx: Contexto) -> ConfigPrivateChaff:
        """Resuelve los umbrales dinámicos desde GestorUmbrales o la configuración local."""
        if ctx.umbrales is None:
            return self.config
        g = ctx.umbrales.config.global_rules
        return ConfigPrivateChaff(
            activa=self.config.activa,
            ventana_10m_min=self.config.ventana_10m_min,
            umbral_10m_medio=g.private_chaff_10m_med,
            ventana_1h_min=self.config.ventana_1h_min,
            umbral_1h_medio=g.private_chaff_1h_med,
            umbral_1h_alto=g.private_chaff_1h_high,
            resolver_min=g.private_chaff_resolve_min,
        )

    def comprobar(self, ctx: Contexto) -> list[Alerta]:
        """Evalúa si el nodo emite volumen excesivo de paquetes encriptados privados."""
        if ctx.nodo is None:
            return []

        cfg = self._cfg(ctx)
        limite_10m = ctx.ahora - timedelta(minutes=cfg.ventana_10m_min)
        limite_1h = ctx.ahora - timedelta(minutes=cfg.ventana_1h_min)

        recientes_10m = [t for t in ctx.nodo.private_chaff_1h if t >= limite_10m]
        recientes_1h = [t for t in ctx.nodo.private_chaff_1h if t >= limite_1h]

        cuenta_10m = len(recientes_10m)
        cuenta_1h = len(recientes_1h)

        riesgo: str | None = None
        if cuenta_1h > cfg.umbral_1h_alto:
            riesgo = "alto"
        elif cuenta_10m > cfg.umbral_10m_medio or cuenta_1h > cfg.umbral_1h_medio:
            riesgo = "medio"

        if riesgo is not None:
            nombre_corto = ctx.nodo.short or ctx.nodo.node_id
            return [
                Alerta(
                    regla=self.id,
                    riesgo=riesgo,
                    mensaje=f"{nombre_corto} emite tráfico privado o sensorizado intensivo ({cuenta_10m} en 10 min, {cuenta_1h}/h)",
                    nodo=ctx.nodo.node_id,
                    datos={
                        "paquetes_10m": cuenta_10m,
                        "paquetes_1h": cuenta_1h,
                        "provincia": ctx.nodo.province or "FUERA",
                        "dentro_andalucia": ctx.nodo.dentro_andalucia,
                    },
                )
            ]
        return []

    def sigue_activa(self, ctx: Contexto, abierta: AlertaAbierta) -> bool:
        """Determina si la alerta sigue activa o si el tráfico privado ha cesado (o se relajó el umbral)."""
        nodo = ctx.estado.nodes.get(abierta.nodo)
        if nodo is None:
            return True

        cfg = self._cfg(ctx)
        c10 = len([t for t in nodo.private_chaff_1h if t >= ctx.ahora - timedelta(minutes=cfg.ventana_10m_min)])
        c1h = len([t for t in nodo.private_chaff_1h if t >= ctx.ahora - timedelta(minutes=cfg.ventana_1h_min)])
        if (
            "paquetes_1h" in abierta.datos
            and max(c10, int(abierta.datos.get("paquetes_10m", 0))) <= cfg.umbral_10m_medio
            and max(c1h, int(abierta.datos.get("paquetes_1h", 0))) <= cfg.umbral_1h_medio
            and max(c1h, int(abierta.datos.get("paquetes_1h", 0))) <= cfg.umbral_1h_alto
        ):
            return False

        limite = ctx.ahora - timedelta(minutes=cfg.resolver_min)
        recientes = [t for t in nodo.private_chaff_1h if t >= limite]
        return len(recientes) > 5
