"""Pruebas de contrato del catálogo de alertas (/alerts/catalog) y semáforos dinámicos en /status."""

import asyncio
from typing import Any
from unittest.mock import AsyncMock, MagicMock

import pytest

from nucleo.catalogo import GestorCatalogo
from nucleo.comandos import GestorComandos
from nucleo.config import ConfiguracionBots


def test_configuracion_defecto_agnostica_y_red_interna() -> None:
    """Comprueba que los valores por defecto de configuración sean agnósticos y usen la red interna Docker."""
    config = ConfiguracionBots(
        db_name="test",
        db_user="test",
        db_password="secret",
    )
    assert config.project_domain == "mesh.example.org"
    assert config.portal_api_url == "http://portal:8080/api/v1"


@pytest.mark.asyncio
async def test_catalogo_recarga_formato_canonico_portal_items_rule_id() -> None:
    """Verifica que GestorCatalogo cargue el contrato real de /api/v1/alerts/catalog (items + rule_id)."""
    payload_portal: dict[str, Any] = {
        "generated_at": "2026-12-29T12:00:00Z",
        "stale": False,
        "count": 2,
        "risks": [
            {"id": "bajo", "name": "Bajo", "description": "Aviso informativo"},
            {"id": "medio", "name": "Medio", "description": "Riesgo moderado"},
            {"id": "alto", "name": "Alto", "description": "Fallo crítico"},
        ],
        "types": [
            {"id": "infraestructura", "name": "Infraestructura", "description": "Routers y malla"},
            {"id": "clientes", "name": "Clientes", "description": "Nodos cliente"},
        ],
        "items": [
            {
                "rule_id": "reboot-loop",
                "name": "Bucle de reinicio",
                "description": "Reinicios repetidos en 60 minutos",
                "risks": ["medio", "alto"],
                "types": ["infraestructura", "clientes"],
            },
            {
                "rule_id": "battery-low",
                "name": "Batería baja",
                "description": "Nivel de carga reducido",
                "risks": ["medio", "alto"],
                "types": ["infraestructura", "clientes"],
            },
        ],
    }

    cliente_portal = MagicMock()
    cliente_portal.obtener_catalogo = AsyncMock(return_value=payload_portal)

    catalogo = GestorCatalogo(cliente_portal)
    ok = await catalogo.recargar()

    assert ok is True
    assert len(catalogo.reglas) == 2
    assert catalogo.nombre_regla("reboot-loop") == "Bucle de reinicio"
    assert catalogo.nombre_regla("battery-low") == "Batería baja"
    assert catalogo.nombre_regla("regla-futura") == "regla-futura"
    assert catalogo.tiene_elementos_conocidos("reboot-loop", "alto", "infraestructura") is True
    assert catalogo.tiene_elementos_conocidos("regla-futura", "alto", "infraestructura") is False


@pytest.mark.asyncio
async def test_catalogo_dispara_recarga_en_segundo_plano_ante_regla_desconocida() -> None:
    """Verifica que una regla nueva no conocida dispare una recarga asíncrona con enfriamiento."""
    cliente_portal = MagicMock()
    cliente_portal.obtener_catalogo = AsyncMock(
        return_value={
            "risks": [{"id": "alto", "name": "Alto"}],
            "types": [{"id": "infraestructura", "name": "Infraestructura"}],
            "items": [{"rule_id": "regla-nueva-25", "name": "Nueva regla escalable"}],
        }
    )

    catalogo = GestorCatalogo(cliente_portal)
    assert catalogo.tiene_elementos_conocidos("regla-nueva-25", "alto", "infraestructura") is False

    catalogo.solicitar_recarga_en_segundo_plano()
    # Una segunda solicitud inmediata dentro de los 60 s de enfriamiento no duplica peticiones
    catalogo.solicitar_recarga_en_segundo_plano()
    await asyncio.sleep(0.05)

    assert cliente_portal.obtener_catalogo.await_count == 1
    assert catalogo.nombre_regla("regla-nueva-25") == "Nueva regla escalable"
    await catalogo.detener()


@pytest.mark.asyncio
async def test_status_respeta_umbrales_y_niveles_dinamicos_del_portal() -> None:
    """Verifica que /status aplique los semáforos dinámicos del portal en lugar de 20/40 fijos."""
    config = ConfiguracionBots(
        db_name="test",
        db_user="test",
        db_password="secret",
        tz="Europe/Madrid",
    )
    resumen_personalizado: dict[str, Any] = {
        "generated_at": "2026-12-29T12:00:00Z",
        "nodes_active_24h": 120,
        "nodes_active_7d": 210,
        "routers_active_24h": 18,
        "gateways_publishing": 6,
        "channel_utilization": {
            "andalucia_avg": 18.5,
            "thresholds": {
                "chutil_low_pct": 10.0,
                "chutil_high_pct": 25.0,
            },
            "provinces": [
                # Con 20/40 fijos sería naranja (28 %), pero con chutil_high_pct=25 es rojo
                {"code": "ES-CA", "avg": 28.0},
                # Con 20/40 fijos sería verde (15 %), pero con chutil_low_pct=10 es naranja
                {"code": "ES-SE", "avg": 15.0},
                # Con level explícito del portal ('green' y el canónico 'nodata') se respeta directamente
                {"code": "ES-MA", "avg": 8.5, "level": "green"},
                {"code": "ES-H", "avg": None, "level": "nodata"},
                {"code": "ES-JA", "avg": 12.0, "level": "nodata"},
            ],
        },
        "alerts_open": {
            "by_risk": {"bajo": 0, "medio": 1, "alto": 2},
            "by_type": {"infraestructura": 2, "clientes": 1},
        },
    }

    cliente_portal = MagicMock()
    cliente_portal.obtener_resumen = AsyncMock(return_value=resumen_personalizado)
    catalogo = GestorCatalogo(cliente_portal)
    comandos = GestorComandos(config, cliente_portal, catalogo, MagicMock())

    texto = await comandos.ejecutar_status()

    assert "🔴 Cádiz 28,0 %" in texto
    assert "🟠 Sevilla 15,0 %" in texto
    assert "🟢 Málaga 8,5 %" in texto
    assert "⚪ Huelva sin datos" in texto
    assert "⚪ Jaén sin datos" in texto
    assert "https://mesh.example.org" in texto
