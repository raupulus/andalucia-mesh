"""Regla router-role: detección de routers no coordinados en Andalucía."""

from typing import ClassVar, Literal

from pydantic import BaseModel, Field

from detector.motor.protocolos import Alerta, AlertaAbierta, Contexto, registrar


class ConfigRouterRole(BaseModel):
    """Configuración de umbrales para la regla router-role."""

    activa: bool = True
    routers_coordinados: list[str] = Field(default_factory=list)


@registrar
class ReglaRouterRole:
    """Supervisa nodos con rol ROUTER en Andalucía que no figuren en la coordinación oficial."""

    id: ClassVar[str] = "router-role"
    nombre: ClassVar[str] = "Router no coordinado"
    descripcion: ClassVar[str] = "Nodo con rol ROUTER en Andalucía sin coordinación previa con la comunidad"
    fase: ClassVar[Literal["mvp", "ampliacion"]] = "ampliacion"
    afecta_malla: ClassVar[bool] = False
    riesgos: ClassVar[tuple[str, ...]] = ("medio",)
    tipos: ClassVar[tuple[str, ...]] = ("infraestructura",)
    suscrita_a: ClassVar[frozenset[str]] = frozenset({"nodeinfo", "telemetry"})
    Config: ClassVar[type[BaseModel]] = ConfigRouterRole

    def __init__(self, config: ConfigRouterRole | None = None) -> None:
        """Inicializa la regla."""
        self.config = config or ConfigRouterRole()

    def _obtener_coordinados(self, ctx: Contexto) -> set[str]:
        """Combina los routers configurados en YAML con los reconocidos y sincronizados desde el panel."""
        coordinados = {
            f"!{r.strip().lstrip('!').lower()}"
            for r in self.config.routers_coordinados
            if r.strip()
        }
        if ctx.umbrales is not None and ctx.umbrales.routers_coordinados:
            coordinados |= set(ctx.umbrales.routers_coordinados)
        return coordinados

    def comprobar(self, ctx: Contexto) -> list[Alerta]:
        """Evalúa si un nodo emite como ROUTER en Andalucía sin estar en la lista de reconocidos."""
        if ctx.nodo is None:
            return []

        rol = (ctx.nodo.role or "").strip().upper()
        if rol not in ("ROUTER", "ROUTER_LATE", "REPEATER"):
            return []

        # Regla geográfica estricta: Descartar nodos fuera de Andalucía
        if not ctx.nodo.dentro_andalucia or ctx.nodo.province == "FUERA":
            return []

        coordinados = self._obtener_coordinados(ctx)
        # Evitar falsos positivos en el arranque del demonio antes de la primera sincronización con el Portal
        if (
            not coordinados
            and ctx.umbrales is not None
            and ctx.umbrales.esperando_sincronizacion_inicial
            and (ctx.ahora - ctx.estado.started_at).total_seconds() < 120
        ):
            return []

        nodo_id_norm = f"!{ctx.nodo.node_id.strip().lstrip('!').lower()}"
        if nodo_id_norm in coordinados:
            return []

        nombre_corto = ctx.nodo.short or ctx.nodo.node_id
        return [
            Alerta(
                regla=self.id,
                riesgo="medio",
                tipo="infraestructura",
                mensaje=f"{nombre_corto} tiene rol {rol} en {ctx.nodo.province} sin estar coordinado en Andalucía Mesh",
                nodo=ctx.nodo.node_id,
                datos={
                    "rol": rol,
                    "provincia": ctx.nodo.province,
                    "dentro_andalucia": True,
                    "coordinado": False,
                },
            )
        ]

    def sigue_activa(self, ctx: Contexto, abierta: AlertaAbierta) -> bool:
        """Determina si la alerta sigue activa o si el nodo se ha coordinado o cambiado de rol."""
        coordinados = self._obtener_coordinados(ctx)
        abierta_id_norm = f"!{abierta.nodo.strip().lstrip('!').lower()}"
        if abierta_id_norm in coordinados:
            return False

        nodo = ctx.estado.nodes.get(abierta.nodo)
        if nodo is None:
            return True

        rol = (nodo.role or "").strip().upper()
        if rol not in ("ROUTER", "ROUTER_LATE", "REPEATER"):
            return False

        if not nodo.dentro_andalucia or nodo.province == "FUERA":
            return False

        return abierta_id_norm not in coordinados
