"""Pruebas de contrato arquitectónico, integridad de snapshots y reevaluación en caliente."""

from dataclasses import fields
from datetime import UTC, datetime, timedelta
from unittest.mock import AsyncMock

import pytest
import yaml

import detector.reglas  # noqa: F401
from detector.config import Settings
from detector.modelos import PaqueteDecodificado
from detector.motor.estado import EstadoGateway, EstadoMotor, EstadoNodo
from detector.motor.instantaneas import GestorInstantaneas
from detector.motor.motor import MotorAlertas
from detector.motor.protocolos import REGISTRO_REGLAS, regla_toggle_attr
from detector.motor.umbrales import UmbralesConfig, UmbralesGlobal
from detector.persistencia import GestorPersistencia
from detector.reglas_meta import METADATOS_REGLAS


def test_contrato_paridad_reglas_metadatos_y_umbrales() -> None:
    """Verifica paridad 1-a-1 entre REGISTRO_REGLAS, reglas.yaml, METADATOS_REGLAS y UmbralesGlobal."""
    settings = Settings()
    with open(settings.resolve_reglas_path(), encoding="utf-8") as f:
        reglas_yaml = yaml.safe_load(f) or {}

    activas_yaml = {
        k
        for k, v in reglas_yaml.items()
        if k not in ("general", "silencios") and isinstance(v, dict) and v.get("activa", False)
    }

    assert set(REGISTRO_REGLAS.keys()) == activas_yaml
    assert UmbralesConfig() == UmbralesConfig.por_defecto()

    campos_global = set(UmbralesGlobal.model_fields.keys())

    for rule_id, cls in REGISTRO_REGLAS.items():
        assert rule_id in METADATOS_REGLAS
        meta = METADATOS_REGLAS[rule_id]
        assert meta["fase"] == cls.fase
        assert meta["afecta_malla"] == cls.afecta_malla
        assert meta["riesgos"] == list(cls.riesgos)
        assert meta["tipos"] == list(cls.tipos)
        # Ninguna regla que declare poder clasificar como 'clientes' debe forzar afecta_malla=True
        if "clientes" in cls.tipos:
            assert cls.afecta_malla is False, f"{rule_id} tiene afecta_malla=True e impide tipo='clientes'"
        toggle = regla_toggle_attr(rule_id)
        assert toggle in campos_global, f"Falta {toggle} en UmbralesGlobal para {rule_id}"


def test_contrato_integridad_total_instantaneas_y_sin_cierre_espurio() -> None:
    """Comprueba que GestorInstantaneas preserva todos los atributos de Estado* y evita cierres espurios."""
    t0 = datetime(2026, 12, 29, 12, 0, 0, tzinfo=UTC)
    estado = EstadoMotor(started_at=t0 - timedelta(hours=48))

    nodo = estado.obtener_o_crear_nodo("!aabbccdd", t0 - timedelta(hours=10))
    nodo.short = "CB01"
    nodo.long = "Cliente Base Prueba"
    nodo.role = "CLIENT_BASE"
    nodo.hw = "HELTEC_V3"
    nodo.firmware = "2.7.19"
    nodo.is_gateway = False
    nodo.province = "ES-SE"
    nodo.last_seen = t0
    nodo.public_key = "AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA="
    nodo.previous_keys = ["BBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBB="]
    nodo.last_key_change_at = t0 - timedelta(minutes=5)
    nodo.positions_24h.append((t0, 37.38, -5.99))
    nodo.direct_neighbors["!11223344"] = (t0, 8.5)
    nodo.last_uptime_seconds = 95
    nodo.reboots_24h.append(t0 - timedelta(minutes=2))
    nodo.nodeinfo_timestamps_1h.append(t0 - timedelta(minutes=2))
    nodo.battery_samples.append((t0, 30, 3.65))
    nodo.packet_timestamps_10m.append(t0)
    nodo.hourly_packets[int(t0.timestamp() // 3600)] = 12
    for i in range(7):
        nodo.text_messages_10m.append(t0 - timedelta(seconds=i * 5))
    nodo.telemetry_emissions_1h.append((t0, "device_metrics"))
    nodo.traceroute_timestamps_1h.append(t0)
    nodo.broadcast_polls_1h.append((t0, "telemetry"))
    nodo.private_chaff_1h.append(t0)
    nodo.position_timestamps_1h.append(t0)
    nodo.intervals.append(120.0)
    nodo._last_packet_time = t0
    nodo.hop_starts.append(6)
    nodo.all_emissions.append((t0, "nodeinfo"))
    nodo.broadcast_variant_timestamps.setdefault("nodeinfo", nodo.reboots_24h.__class__(maxlen=100)).append(t0)
    nodo.last_channel_utilization = 25.0
    nodo.last_chutil_at = t0
    nodo.last_air_util_tx = 9.2
    nodo.last_air_util_at = t0

    gw = estado.obtener_o_crear_gateway("!00112233", t0)
    gw.last_lora_rx_at = t0 - timedelta(minutes=90)
    gw.has_prior_traffic = True
    gw.receptions_count = 42
    gw.reception_intervals.append(30.0)
    gw._last_reception_time = t0

    estado.rf_links[("!aabbccdd", "!00112233")] = (t0, 6.0)
    estado.mesh_recent_nodes.append((t0, "!aabbccdd"))
    estado.mesh_hourly_samples[12].append(15)

    restaurado = GestorInstantaneas.deserializar(GestorInstantaneas.serializar(estado))
    n_rest = restaurado.nodes["!aabbccdd"]
    g_rest = restaurado.gateways["!00112233"]

    for f_nodo in fields(EstadoNodo):
        assert getattr(n_rest, f_nodo.name) == getattr(nodo, f_nodo.name), f"Campo perdido en EstadoNodo: {f_nodo.name}"
    for f_gw in fields(EstadoGateway):
        assert getattr(g_rest, f_gw.name) == getattr(gw, f_gw.name), f"Campo perdido en EstadoGateway: {f_gw.name}"
    assert restaurado.rf_links == estado.rf_links
    assert list(restaurado.mesh_recent_nodes) == list(estado.mesh_recent_nodes)
    assert list(restaurado.mesh_hourly_samples[12]) == [15]

    # Verificar que tras restaurar estado + alertas abiertas, el primer tick a los 60s NO cierra espuriamente
    motor = MotorAlertas(settings=Settings())
    motor.inicializar()
    pkt_cb = PaqueteDecodificado.model_validate(
        {
            "v": 1,
            "packet_id": 101,
            "from": "!aabbccdd",
            "from_node": {
                "short": "CB01",
                "long": "Cliente Base",
                "role": "CLIENT_BASE",
                "firmware": "2.7.19",
                "province": "ES-SE",
            },
            "to": "^all",
            "portnum": "nodeinfo",
            "rx_first": "2026-12-29T12:00:00Z",
            "payload": {},
        }
    )
    t_open = motor.procesar_paquete(pkt_cb, ahora=t0)
    assert any(t.alerta.regla == "client-base-fw" and t.transicion == "abierta" for t in t_open)

    blob = GestorInstantaneas.serializar(motor.estado)
    motor.estado = GestorInstantaneas.deserializar(blob)
    t_tick = motor.ejecutar_tick(t0 + timedelta(seconds=60))
    assert not any(t.alerta.regla == "client-base-fw" and t.transicion == "resuelta" for t in t_tick)


def test_reevaluacion_en_caliente_resuelve_y_degrada_alertas_abiertas() -> None:
    """Al relajar umbrales en caliente, las alertas abiertas se resuelven o bajan de riesgo al instante."""
    t0 = datetime(2026, 12, 29, 12, 0, 0, tzinfo=UTC)
    motor = MotorAlertas(settings=Settings())
    motor.inicializar()

    # 1. Abrir hops-high en riesgo 'alto' con un solo paquete de 7 saltos
    pkt_hops = PaqueteDecodificado.model_validate(
        {
            "v": 1,
            "packet_id": 201,
            "from": "!12345678",
            "from_node": {"short": "CLI1", "role": "CLIENT", "province": "ES-CA"},
            "to": "^all",
            "portnum": "text",
            "hop_start": 7,
            "rx_first": "2026-12-29T12:00:00Z",
            "payload": {"text": "hola"},
        }
    )
    trans = motor.procesar_paquete(pkt_hops, ahora=t0)
    assert len(trans) == 1
    assert trans[0].alerta.riesgo == "alto"
    assert trans[0].alerta.tipo == "clientes"

    # Subir hop_limit_critical a 8 (7 pasa a ser 'bajo'): debe emitir 'actualizada' inmediata
    motor.umbrales.actualizar_desde_dict(
        {"version": 100, "umbrales": {"client": {"hop_limit_warning": 6, "hop_limit_critical": 8}}}
    )
    t_deg = motor.reevaluar_alertas_abiertas(t0 + timedelta(seconds=10))
    assert len(t_deg) == 1
    assert t_deg[0].transicion == "actualizada"
    assert t_deg[0].alerta.riesgo == "bajo"

    # Subir hop_limit_warning a 8 (el único paquete de 7 saltos ya es válido): debe resolver sin exigir 2 paquetes
    motor.umbrales.actualizar_desde_dict(
        {"version": 101, "umbrales": {"client": {"hop_limit_warning": 8, "hop_limit_critical": 9}}}
    )
    t_res = motor.reevaluar_alertas_abiertas(t0 + timedelta(seconds=20))
    assert len(t_res) == 1
    assert t_res[0].transicion == "resuelta"


def test_router_role_no_dispara_antes_de_primera_sincronizacion() -> None:
    """En el arranque del demonio antes de sincronizar con el Portal (< 120 s), router-role no emite falsos positivos."""
    t0 = datetime(2026, 12, 29, 12, 0, 0, tzinfo=UTC)
    motor = MotorAlertas(settings=Settings(), estado=EstadoMotor(started_at=t0))
    motor.inicializar()
    motor.umbrales.esperando_sincronizacion_inicial = True

    pkt_rtr = PaqueteDecodificado.model_validate(
        {
            "v": 1,
            "packet_id": 301,
            "from": "!99887766",
            "from_node": {"short": "RTR1", "role": "ROUTER", "province": "ES-MA"},
            "to": "^all",
            "portnum": "nodeinfo",
            "rx_first": "2026-12-29T12:00:00Z",
            "payload": {},
        }
    )
    assert motor.umbrales.version == 0
    assert motor.procesar_paquete(pkt_rtr, ahora=t0) == []

    # Una vez recibida la primera sincronización del Portal (version > 0), sí alerta si no está en la lista
    motor.umbrales.actualizar_desde_dict({"version": 500, "umbrales": {}, "routers_coordinados": ["!11111111"]})
    t_after = motor.procesar_paquete(pkt_rtr, ahora=t0 + timedelta(seconds=5))
    assert any(t.alerta.regla == "router-role" for t in t_after)


@pytest.mark.asyncio
async def test_persistencia_reconecta_aunque_pool_inicial_sea_none() -> None:
    """Si conectar() falló al arrancar (pool=None), guardar_transicion invoca verificar_conexion()."""
    persistencia = GestorPersistencia(Settings())
    assert persistencia.pool is None
    assert persistencia.conectado is False

    persistencia.verificar_conexion = AsyncMock(return_value=False)  # type: ignore[method-assign]

    motor = MotorAlertas(settings=Settings())
    motor.inicializar()
    t0 = datetime(2026, 12, 29, 12, 0, 0, tzinfo=UTC)
    pkt = PaqueteDecodificado.model_validate(
        {
            "v": 1,
            "packet_id": 401,
            "from": "!12345678",
            "from_node": {"short": "CLI1", "role": "CLIENT", "province": "ES-CA"},
            "to": "^all",
            "portnum": "text",
            "hop_start": 7,
            "rx_first": "2026-12-29T12:00:00Z",
            "payload": {"text": "hola"},
        }
    )
    trans = motor.procesar_paquete(pkt, ahora=t0)
    await persistencia.guardar_transicion(trans[0])

    persistencia.verificar_conexion.assert_awaited_once()


@pytest.mark.asyncio
async def test_restaurar_desde_db_admite_formato_v1_y_router_role_resuelve_sin_nodo_en_ram() -> None:
    """Verifica que restaurar_desde_db consulte formatos (1, 2) y router-role cierre alertas al coordinarse."""
    import gzip
    import json

    estado_v1 = {
        "formato": 1,
        "started_at": "2026-12-29T10:00:00+00:00",
        "nodes": {
            "!30618df9": {
                "last_seen": "2026-12-29T11:00:00+00:00",
                "first_seen": "2026-10-10T10:00:00+00:00",
                "role": "ROUTER",
                "province": "ES-CA",
                "short": "CA01",
            }
        },
        "gateways": {},
        "known_ids_90d": {},
    }
    blob_v1 = gzip.compress(json.dumps(estado_v1).encode("utf-8"))

    conn_mock = AsyncMock()
    conn_mock.fetchrow = AsyncMock(return_value={"datos": blob_v1})

    restaurado = await GestorInstantaneas.restaurar_desde_db(conn_mock)
    assert restaurado is not None
    assert "!30618df9" in restaurado.nodes
    sql_usado = str(conn_mock.fetchrow.await_args.args[0])
    assert "IN (1, $1)" in sql_usado

    # Incluso si un router coordinado aún no figura en estado.nodes, sigue_activa debe devolver False
    motor = MotorAlertas(settings=Settings())
    motor.inicializar()
    t0 = datetime(2026, 12, 29, 12, 0, 0, tzinfo=UTC)
    pkt_rtr = PaqueteDecodificado.model_validate(
        {
            "v": 1,
            "packet_id": 501,
            "from": "!7698895a",
            "from_node": {"short": "AL01", "role": "ROUTER", "province": "ES-AL"},
            "to": "^all",
            "portnum": "nodeinfo",
            "rx_first": "2026-12-29T12:00:00Z",
            "payload": {},
        }
    )
    motor.umbrales.actualizar_desde_dict({"version": 1, "umbrales": {}, "routers_coordinados": []})
    abiertas = motor.procesar_paquete(pkt_rtr, ahora=t0)
    assert len(abiertas) == 1 and abiertas[0].transicion == "abierta"

    # Simular que el nodo no está en estado.nodes al recibir la lista de coordinados
    motor.estado.nodes.clear()
    motor.umbrales.actualizar_desde_dict({"version": 2, "umbrales": {}, "routers_coordinados": ["!7698895a"]})
    cierres = motor.reevaluar_alertas_abiertas(ahora=t0 + timedelta(seconds=10))
    assert any(t.transicion == "resuelta" and t.alerta.regla == "router-role" for t in cierres)
