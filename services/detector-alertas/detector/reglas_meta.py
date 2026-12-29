"""Metadatos del catálogo de reglas generados dinámicamente desde REGISTRO_REGLAS."""

from typing import Any

import detector.reglas  # noqa: F401
from detector.motor.protocolos import REGISTRO_REGLAS

# Únicamente las reglas futuras de ampliación aún no implementadas como clase en detector/reglas/
REGLAS_FUTURAS_INACTIVAS: dict[str, dict[str, Any]] = {
    "battery-drain": {
        "nombre": "Descarga solar acelerada",
        "descripcion": "Router solar con proyección de vaciado en menos de 3 días",
        "fase": "ampliacion",
        "afecta_malla": False,
        "riesgos": ["medio"],
        "tipos": ["infraestructura"],
    },
    "tx-dropped": {
        "nombre": "Descartes de transmisión",
        "descripcion": "Cola de transmisión de router desbordada",
        "fase": "ampliacion",
        "afecta_malla": False,
        "riesgos": ["medio"],
        "tipos": ["infraestructura"],
    },
    "noise-high": {
        "nombre": "Ruido e interferencia",
        "descripcion": "Suelo de ruido elevado sobre la mediana histórica",
        "fase": "ampliacion",
        "afecta_malla": False,
        "riesgos": ["medio"],
        "tipos": ["infraestructura"],
    },
    "new-node-burst": {
        "nombre": "Ráfaga de nodos nuevos",
        "descripcion": "Aparición masiva de identificadores no vistos previamente",
        "fase": "ampliacion",
        "afecta_malla": True,
        "riesgos": ["medio"],
        "tipos": ["infraestructura"],
    },
    "mqtt-into-rf": {
        "nombre": "Re-inyección MQTT a radio",
        "descripcion": "Paquetes con bandera via_mqtt oídos por radiofrecuencia",
        "fase": "ampliacion",
        "afecta_malla": True,
        "riesgos": ["medio"],
        "tipos": ["infraestructura"],
    },
    "ok-to-mqtt-violation": {
        "nombre": "Violación de bit OK-to-MQTT",
        "descripcion": "Gateway subiendo paquetes de nodos que no han dado consentimiento",
        "fase": "ampliacion",
        "afecta_malla": False,
        "riesgos": ["medio"],
        "tipos": ["infraestructura"],
    },
    "impossible-jump": {
        "nombre": "Desplazamiento inverosímil",
        "descripcion": "Velocidad calculada entre posiciones superior a 300 km/h",
        "fase": "ampliacion",
        "afecta_malla": False,
        "riesgos": ["bajo", "medio"],
        "tipos": ["infraestructura", "clientes"],
    },
    "duplicate-pubkey": {
        "nombre": "Clave pública duplicada",
        "descripcion": "Misma clave pública Meshtastic compartida por distintos IDs",
        "fase": "ampliacion",
        "afecta_malla": True,
        "riesgos": ["alto"],
        "tipos": ["infraestructura"],
    },
    "identity-conflict": {
        "nombre": "Conflicto de identidad",
        "descripcion": "Mismo ID de nodo emitiendo con claves públicas distintas",
        "fase": "ampliacion",
        "afecta_malla": True,
        "riesgos": ["medio"],
        "tipos": ["infraestructura"],
    },
}


def construir_metadatos_reglas() -> dict[str, dict[str, Any]]:
    """Genera el diccionario completo del catálogo uniendo REGISTRO_REGLAS y reglas futuras."""
    catalogo: dict[str, dict[str, Any]] = {}
    for rule_id, cls in sorted(REGISTRO_REGLAS.items()):
        catalogo[rule_id] = {
            "nombre": cls.nombre,
            "descripcion": cls.descripcion,
            "fase": cls.fase,
            "afecta_malla": cls.afecta_malla,
            "riesgos": list(cls.riesgos),
            "tipos": list(cls.tipos),
        }
    for rule_id, meta in REGLAS_FUTURAS_INACTIVAS.items():
        if rule_id not in catalogo:
            catalogo[rule_id] = dict(meta)
    return catalogo


METADATOS_REGLAS: dict[str, dict[str, Any]] = construir_metadatos_reglas()
