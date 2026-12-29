"""Paquete de reglas de supervisión del Detector de Alertas con autodescubrimiento."""

import importlib
import pkgutil

from detector.reglas.airtime_high import ReglaAirtimeHigh
from detector.reglas.asymmetric_link import ReglaAsymmetricLink
from detector.reglas.battery_low import ReglaBatteryLow
from detector.reglas.chutil_high import ReglaChutilHigh
from detector.reglas.client_base_fw import ReglaClientBaseFw
from detector.reglas.config_intervals import ReglaConfigIntervals
from detector.reglas.flood import ReglaFlood
from detector.reglas.gateway_no_traffic import ReglaGatewayNoTraffic
from detector.reglas.gateway_offline import ReglaGatewayOffline
from detector.reglas.hops_high import ReglaHopsHigh
from detector.reglas.infra_silent import ReglaInfraSilent
from detector.reglas.key_security import ReglaKeySecurity
from detector.reglas.poll_abuse import ReglaPollAbuse
from detector.reglas.position_flood import ReglaPositionFlood
from detector.reglas.private_chaff import ReglaPrivateChaff
from detector.reglas.rafaga_masiva import ReglaRafagaMasiva
from detector.reglas.reboot_loop import ReglaRebootLoop
from detector.reglas.router_cluster import ReglaRouterCluster
from detector.reglas.router_moving import ReglaRouterMoving
from detector.reglas.router_role import ReglaRouterRole
from detector.reglas.sunset_battery import ReglaSunsetBattery
from detector.reglas.telemetry_burst import ReglaTelemetryBurst
from detector.reglas.text_flood import ReglaTextFlood
from detector.reglas.traceroute_flood import ReglaTracerouteFlood


def _autodescubrir_reglas() -> None:
    """Importa dinámicamente cualquier submódulo en detector/reglas/ para ejecutar @registrar (TR-07)."""
    for mod_info in pkgutil.iter_modules(__path__):
        if not mod_info.name.startswith("_"):
            importlib.import_module(f"{__name__}.{mod_info.name}")


_autodescubrir_reglas()

__all__ = [
    "ReglaAirtimeHigh",
    "ReglaAsymmetricLink",
    "ReglaBatteryLow",
    "ReglaChutilHigh",
    "ReglaClientBaseFw",
    "ReglaConfigIntervals",
    "ReglaFlood",
    "ReglaGatewayNoTraffic",
    "ReglaGatewayOffline",
    "ReglaHopsHigh",
    "ReglaInfraSilent",
    "ReglaKeySecurity",
    "ReglaPollAbuse",
    "ReglaPositionFlood",
    "ReglaPrivateChaff",
    "ReglaRafagaMasiva",
    "ReglaRebootLoop",
    "ReglaRouterCluster",
    "ReglaRouterMoving",
    "ReglaRouterRole",
    "ReglaSunsetBattery",
    "ReglaTelemetryBurst",
    "ReglaTextFlood",
    "ReglaTracerouteFlood",
]

