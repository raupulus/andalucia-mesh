"""Punto de entrada principal para el microservicio snm-ingesta.

Orquesta la inicialización de componentes, la conexión asíncrona a Mosquitto
y PostgreSQL, la canalización completa de procesamiento de paquetes y el
apagado ordenado ante señales de terminación del sistema operativo.
"""

from __future__ import annotations

import asyncio
import json
import logging
import os
import re
import signal
import sys
from datetime import datetime, timezone
from typing import Any

import asyncpg
from aiomqtt import Client, MqttError
from meshtastic.protobuf import config_pb2, mesh_pb2, mqtt_pb2

from .airtime import calculate_airtime_ms
from .config import IngestaConfig, load_config
from .crypto import PacketDecryptor
from .decoder import check_ok_to_mqtt, decode_data_payload
from .dedup import PacketDeduplicator, ReceptionItem, UnifiedPacket
from .discard_logger import DiscardTracker
from .geo import GeoEngine, calculate_precision_m
from .health import HealthReporter, start_health_server
from .links import evaluate_direct_link
from .migrations import MigrationRunner
from .publisher import DecodedPublisher
from .reboot import detect_node_reboot
from .registry import GatewayRecord, NodeRegistry
from .storage import StorageManager
from .validator import TopicValidator

# Configuración de registro de eventos
logging.basicConfig(
    level=logging.INFO,
    format="%(asctime)s [%(levelname)s] [%(name)s] %(message)s",
    handlers=[logging.StreamHandler(sys.stdout)],
)
logger = logging.getLogger("ingesta")


async def main() -> None:
    """Función principal asíncrona del microservicio."""
    logger.info("Iniciando servicio snm-ingesta (Andalucía Mesh)...")

    # 1. Carga y validación de configuración
    config: IngestaConfig = load_config()
    logger.setLevel(getattr(logging, config.LOG_LEVEL.upper(), logging.INFO))

    # 2. Inicialización del motor geoespacial
    logger.info("Cargando geometrías provinciales desde %s...", config.INGESTA_POLIGONOS)
    geo_engine = GeoEngine(
        geojson_path=config.INGESTA_POLIGONOS,
        margen_min_m=config.INGESTA_MARGEN_MIN_M,
        precision_max_m=config.INGESTA_PRECISION_MAX_M,
    )

    # 3. Conexión a PostgreSQL 17 y ejecución de migraciones
    logger.info(
        "Conectando a base de datos PostgreSQL en %s:%d/%s...",
        config.DB_HOST,
        config.DB_PORT,
        config.DB_NAME,
    )
    db_pool = await asyncpg.create_pool(
        host=config.DB_HOST,
        port=config.DB_PORT,
        database=config.DB_NAME,
        user=config.DB_USER,
        password=config.DB_PASSWORD,
        min_size=2,
        max_size=10,
    )

    # Directorio de migraciones SQL relativo a este script
    migrations_dir = os.path.join(os.path.dirname(__file__), "..", "migrations")
    migrator = MigrationRunner(
        db_pool=db_pool,
        migrations_dir=migrations_dir,
        tz=config.TZ,
        infra_roles=config.infra_roles_list,
    )
    await migrator.run_all()

    # 4. Inicialización de estructuras en memoria y reportería
    registry = NodeRegistry()
    reporter = HealthReporter()

    # Precargar últimos 15 min de paquetes y estado de nodos para deduplicación tras reinicio
    async with db_pool.acquire() as conn:
        logger.info("Precargando últimos nodos y gateways conocidos de la base de datos...")
        node_rows = await conn.fetch("SELECT * FROM node WHERE last_seen >= now() - INTERVAL '30 days';")
        now_utc = datetime.now(timezone.utc)
        for r in node_rows:
            n = registry.get_or_create_node(r["id"], r["last_seen"])
            n.node_num = r["node_num"]
            n.short_name = r["short_name"]
            n.long_name = r["long_name"]
            n.role = r["role"]
            n.hw_model = r["hw_model"]
            n.firmware = r["firmware"]
            n.public_key_fp = r["public_key_fp"]
            n.latitude = r["latitude"]
            n.longitude = r["longitude"]
            n.position_precision_m = r["position_precision_m"]
            n.position_source = r["position_source"]
            n.last_position_at = r["last_position_at"]
            n.province = r["province"]
            n.border_uncertain = bool(r["border_uncertain"]) if r["border_uncertain"] is not None else False
            n.hop_start_last = r["hop_start_last"]
            n.hops_min_last = r["hops_min_last"]
            n.is_gateway = r["is_gateway"]
            n.gateway_first_at = r["gateway_first_at"]
            n.battery_level = r["battery_level"]
            n.voltage = r["voltage"] if (r["voltage"] is not None and r["voltage"] > 0.0) else None
            n.battery_at = r["battery_at"]
            n.channel_utilization = r["channel_utilization"]
            n.air_util_tx = r["air_util_tx"]
            n.metrics_at = r["metrics_at"]
            n.uptime_seconds = r["uptime_seconds"]
            n.uptime_at = r["uptime_at"]
            n.last_reboot_at = r["last_reboot_at"]
            n.first_seen = r["first_seen"]
            n.last_seen = r["last_seen"]

        gw_rows = await conn.fetch("SELECT * FROM gateway;")
        for g in gw_rows:
            registry.gateways[g["id"]] = GatewayRecord(
                id=g["id"],
                first_message_at=g["first_message_at"],
                last_message_at=g["last_message_at"],
                messages_total=g["messages_total"] if g["messages_total"] is not None else 1,
                typical_interval_s=g["typical_interval_s"],
            )
            node = registry.get_or_create_node(g["id"], g["last_message_at"])
            node.is_gateway = True
            if node.gateway_first_at is None:
                node.gateway_first_at = g["first_message_at"]

    # Limpiar estado dirty de la precarga
    registry.dirty_nodes.clear()
    registry.dirty_gateways.clear()
    logger.info("Precarga finalizada: %d nodos, %d gateways.", len(registry.nodes), len(registry.gateways))

    # 5. Componentes de procesamiento
    validator = TopicValidator(
        allowed_channels=config.channels_list,
        topic_root=config.MQTT_TOPIC_ROOT,
        topic_prefix=config.MQTT_TOPIC_PREFIX,
    )
    decryptor = PacketDecryptor(config.CHANNEL_KEY_DEFAULT)

    storage = StorageManager(
        db_pool=db_pool,
        registry=registry,
        batch_rows=config.INGESTA_LOTE_FILAS,
        batch_interval_ms=config.INGESTA_LOTE_MS,
        max_buffer_rows=config.INGESTA_BUFFER_MAX_FILAS,
    )
    storage.start_background_tasks()

    publisher: DecodedPublisher | None = None  # Se instanciará al conectar MQTT

    # Callbacks de deduplicación
    async def on_window_closed(pkt: UnifiedPacket) -> None:
        reporter.paquetes_unicos += 1
        storage.enqueue_unified_packet(pkt)
        if publisher:
            await publisher.publish_packet(pkt)

    async def on_late_reception(pkt: UnifiedPacket, r: ReceptionItem) -> None:
        reporter.recepciones_tardias += 1
        storage.enqueue_late_reception(pkt, r)

    dedup = PacketDeduplicator(
        on_window_closed=on_window_closed,
        on_late_reception=on_late_reception,
        publish_window_s=config.INGESTA_VENTANA_PUBLICACION_S,
        dedup_window_min=config.INGESTA_VENTANA_DEDUP_MIN,
    )

    # Enlazar estadísticas con el servidor de salud
    reporter.get_decoded_stats = lambda: (
        publisher.decoded_enviados if publisher else 0,
        publisher.decoded_perdidos if publisher else 0,
    )
    reporter.get_storage_stats = lambda: (
        storage.total_queued_rows,
        storage.filas_guardadas_bd,
        storage.filas_descartadas_bd,
        storage.db_status,
    )

    # Inicializar rastreador ligero de descartes
    discard_tracker = DiscardTracker(rate_limit_seconds=30.0, ring_buffer_size=50)
    reporter.discard_tracker = discard_tracker

    # 6. Iniciar servidor HTTP /health
    logger.info("Iniciando servidor de salud en puerto %d...", config.HEALTH_PORT)
    health_runner = await start_health_server(reporter, port=config.HEALTH_PORT)

    # 7. Control de señales para apagado ordenado
    stop_event = asyncio.Event()

    async def run_periodic_discard_summary() -> None:
        """Emite periódicamente un resumen consolidado de paquetes descartados."""
        while not stop_event.is_set():
            try:
                await asyncio.wait_for(stop_event.wait(), timeout=600.0)
            except asyncio.TimeoutError:
                discard_tracker.log_periodic_summary("10m")

    discard_summary_task = asyncio.create_task(run_periodic_discard_summary())

    def handle_signal() -> None:
        logger.info("Señal de apagado recibida. Deteniendo ingesta...")
        stop_event.set()

    loop = asyncio.get_running_loop()
    for sig in (signal.SIGINT, signal.SIGTERM):
        loop.add_signal_handler(sig, handle_signal)

    # 8. Bucle principal con cliente MQTT y reconexión automática
    backoff = 1.0
    while not stop_event.is_set():
        try:
            logger.info(
                "Conectando cliente MQTT a %s:%d (usuario: %s)...",
                config.MQTT_HOST,
                config.MQTT_PORT,
                config.MQTT_USER,
            )
            async with Client(
                hostname=config.MQTT_HOST,
                port=config.MQTT_PORT,
                username=config.MQTT_USER,
                password=config.MQTT_PASSWORD,
                identifier="snm-ingesta",
                clean_session=True,
                keepalive=60,
            ) as client:
                logger.info("Cliente MQTT conectado exitosamente.")
                reporter.mqtt_connected = True
                backoff = 1.0

                publisher = DecodedPublisher(
                    mqtt_client=client,
                    registry=registry,
                    topic_prefix=config.MQTT_TOPIC_PREFIX,
                )

                # Suscribirse a tópicos requeridos
                topics = [
                    (f"{config.MQTT_TOPIC_ROOT}/2/e/#", 0),
                    (f"{config.MQTT_TOPIC_ROOT}/2/map/#", 0),
                    (f"{config.MQTT_TOPIC_PREFIX}/v1/peer/#", 0),
                ]
                for t, qos in topics:
                    await client.subscribe(t, qos=qos)
                    logger.info("Suscrito a tópico MQTT: %s", t)

                # Bucle de recepción de mensajes
                async for message in client.messages:
                    if stop_event.is_set():
                        break

                    reporter.record_incoming_message()
                    topic_str = str(message.topic)
                    raw_payload = bytes(message.payload)

                    # 1. Validar tópico y extraer metadatos
                    t_info = validator.parse_topic(topic_str, len(raw_payload))
                    if t_info.topic_type == "unknown":
                        err_reason = t_info.error_reason or "topic_desconocido"
                        if err_reason == "tamano_excedido":
                            reporter.descartado_tamano += 1
                        else:
                            reporter.descartado_canal += 1
                        discard_tracker.record_discard(
                            reason=err_reason,
                            topic=topic_str,
                            detail=f"payload_len={len(raw_payload)}",
                        )
                        continue

                    now = datetime.now(timezone.utc)

                    # 2. Manejo de eventos federados de peers (JSON de sync-peers)
                    if t_info.topic_type == "peer":
                        try:
                            peer_payload = json.loads(raw_payload.decode("utf-8"))
                            if t_info.event_type == "nodes":
                                if isinstance(peer_payload, list):
                                    items = peer_payload
                                elif isinstance(peer_payload, dict):
                                    if "node_id" in peer_payload or "id" in peer_payload:
                                        items = [peer_payload]
                                    else:
                                        # Mapa { "!nodeid": {...} }
                                        items = [
                                            {**val, "node_id": val.get("node_id") or val.get("id") or key}
                                            for key, val in peer_payload.items()
                                            if isinstance(val, dict)
                                        ]
                                else:
                                    items = []

                                for item in items:
                                    if not isinstance(item, dict):
                                        continue
                                    node_id_raw = item.get("node_id") or item.get("id")
                                    if not node_id_raw:
                                        continue
                                    node_id = str(node_id_raw).lower()
                                    if not node_id.startswith("!"):
                                        node_id = f"!{node_id}"

                                    node_ts = now
                                    raw_heard = item.get("last_heard") if item.get("last_heard") is not None else item.get("lastHeard")
                                    if raw_heard:
                                        try:
                                            node_ts = datetime.fromtimestamp(float(raw_heard), timezone.utc)
                                        except (ValueError, TypeError, OSError):
                                            node_ts = now

                                    node_rec = registry.get_or_create_node(node_id, node_ts)

                                    # Actualizar identidad y telemetría protegiendo nombres reales y roles de infraestructura
                                    node_rec.update_from_peer_item(item, observed_at=node_ts)

                                    # Coordenadas geográficas y provincia
                                    lat = item.get("latitude") if item.get("latitude") is not None else item.get("lat")
                                    lon = item.get("longitude") if item.get("longitude") is not None else item.get("lon")
                                    if lat is not None and lon is not None:
                                        try:
                                            lat_f = float(lat)
                                            lon_f = float(lon)
                                            if -90.0 <= lat_f <= 90.0 and -180.0 <= lon_f <= 180.0 and not (lat_f == 0.0 and lon_f == 0.0):
                                                pos_ts = node_ts
                                                if item.get("position_time"):
                                                    try:
                                                        pos_ts = datetime.fromtimestamp(float(item["position_time"]), timezone.utc)
                                                    except (ValueError, TypeError, OSError):
                                                        pos_ts = node_ts

                                                prec = float(item.get("precision_m", 10.0))
                                                prov, uncertain = geo_engine.resolve_province(lat_f, lon_f, prec)
                                                node_rec.latitude = lat_f
                                                node_rec.longitude = lon_f
                                                node_rec.position_precision_m = prec
                                                node_rec.position_source = f"peer:{t_info.peer_id}"
                                                if node_rec.last_position_at is None or pos_ts >= node_rec.last_position_at:
                                                    node_rec.last_position_at = pos_ts
                                                node_rec.province = prov
                                                node_rec.border_uncertain = uncertain

                                                storage.enqueue_position(
                                                    at=pos_ts,
                                                    node_id=node_id,
                                                    lat=lat_f,
                                                    lon=lon_f,
                                                    alt=item.get("altitude"),
                                                    precision_bits=item.get("precision_bits"),
                                                    precision_m=round(prec, 1),
                                                    source=f"peer:{t_info.peer_id}",
                                                    gps_time=pos_ts,
                                                    province=prov,
                                                    border_uncertain=uncertain,
                                                )
                                        except (ValueError, TypeError):
                                            pass

                                    registry.dirty_nodes.add(node_id)
                                reporter.paquetes_unicos += len(items)
                                continue

                            elif t_info.event_type == "messages":
                                msgs = peer_payload if isinstance(peer_payload, list) else [peer_payload]
                                for msg in msgs:
                                    if not isinstance(msg, dict):
                                        continue
                                    m_from = msg.get("from")
                                    if not m_from:
                                        continue
                                    from_id = str(m_from).lower()
                                    if not from_id.startswith("!"):
                                        from_id = f"!{from_id}"
                                    node_rec = registry.get_or_create_node(from_id, now)
                                    registry.dirty_nodes.add(from_id)
                        elif "local_stats" in payload_dict:
                            ls = payload_dict["local_stats"]
                            node_rec.channel_utilization = ls.get("channel_utilization", node_rec.channel_utilization)
                            node_rec.air_util_tx = ls.get("air_util_tx", node_rec.air_util_tx)
                            if ls.get("channel_utilization") is not None or ls.get("air_util_tx") is not None:
                                node_rec.metrics_at = now
                            registry.dirty_nodes.add(from_id)
                                reporter.paquetes_unicos += len(msgs)
                                continue

                        except Exception as exc:
                            logger.warning("Error procesando evento peer en %s: %s", topic_str, exc)
                            discard_tracker.record_discard(
                                reason="peer_invalido",
                                topic=topic_str,
                                detail=str(exc)[:120],
                            )
                        continue

                    # 3. Desempaquetar ServiceEnvelope o evento federado
                    envelope = mqtt_pb2.ServiceEnvelope()
                    is_service_envelope = False
                    try:
                        envelope.ParseFromString(raw_payload)
                        is_service_envelope = envelope.HasField("packet")
                    except Exception:
                        is_service_envelope = False

                    if not is_service_envelope:
                        # Si es tópico de tipo 'map', procesar como MapReport crudo
                        if t_info.topic_type == "map":
                            try:
                                mr = mqtt_pb2.MapReport()
                                mr.ParseFromString(raw_payload)
                                map_from_id = t_info.gateway_id
                                if not map_from_id and mr.short_name:
                                    for nid, nrec in registry.nodes.items():
                                        if nrec.short_name == mr.short_name:
                                            map_from_id = nid
                                            break

                                if map_from_id:
                                    node_rec = registry.get_or_create_node(map_from_id, now)
                                    if mr.short_name:
                                        node_rec.short_name = mr.short_name
                                    if mr.long_name:
                                        node_rec.long_name = mr.long_name
                                    if mr.hw_model:
                                        node_rec.hw_model = mesh_pb2.HardwareModel.Name(mr.hw_model)
                                    try:
                                        node_rec.role = config_pb2.Config.DeviceConfig.Role.Name(mr.role)
                                    except (ValueError, TypeError):
                                        pass

                                    lat = round(mr.latitude_i * 1e-7, 6) if mr.latitude_i else None
                                    lon = round(mr.longitude_i * 1e-7, 6) if mr.longitude_i else None
                                    p_bits = mr.position_precision if mr.position_precision else None
                                    p_meters = calculate_precision_m(p_bits)
                                    if lat is not None and lon is not None:
                                        prov, uncertain = geo_engine.resolve_province(lat, lon, p_meters)
                                        node_rec.latitude = lat
                                        node_rec.longitude = lon
                                        node_rec.position_precision_m = p_meters
                                        node_rec.position_source = "map_report"
                                        node_rec.last_position_at = now
                                        node_rec.province = prov
                                        node_rec.border_uncertain = uncertain

                                        storage.enqueue_position(
                                            at=now,
                                            node_id=map_from_id,
                                            lat=lat,
                                            lon=lon,
                                            alt=mr.altitude if mr.altitude else None,
                                            precision_bits=p_bits,
                                            precision_m=round(p_meters, 1),
                                            source="map_report",
                                            gps_time=None,
                                            province=prov,
                                            border_uncertain=uncertain,
                                        )

                                    registry.dirty_nodes.add(map_from_id)
                                    reporter.paquetes_unicos += 1
                                    continue
                            except Exception as exc:
                                logger.debug("Error procesando raw MapReport: %s", exc)

                        reporter.descartado_protobuf += 1
                        discard_tracker.record_discard(
                            reason="protobuf_invalido",
                            topic=topic_str,
                            gateway_id=t_info.gateway_id,
                            detail=f"payload_len={len(raw_payload)}",
                        )
                        continue

                    packet = envelope.packet
                    packet_id = packet.id

                    # Regla TR-02: Acceso protegido al campo 'from'
                    from_num = getattr(packet, "from", 0)
                    to_num = getattr(packet, "to", 0)

                    if from_num == 0 or packet_id == 0:
                        discard_tracker.record_discard(
                            reason="nodo_invalido",
                            topic=topic_str,
                            detail=f"from={from_num} id={packet_id}",
                        )
                        continue

                    from_id = f"!{from_num:08x}"
                    to_id = "^all" if to_num in (0xFFFFFFFF, 0) else f"!{to_num:08x}"

                    # Obtener y validar gateway
                    gw_raw = envelope.gateway_id or t_info.gateway_id or (from_id if t_info.topic_type == "map" else "")
                    gateway_id = f"!{gw_raw.lstrip('!'):0>8}".lower()
                    if len(gateway_id) != 9:
                        reporter.descartado_gateway += 1
                        discard_tracker.record_discard(
                            reason="gateway_invalido",
                            topic=topic_str,
                            from_id=from_id,
                            gateway_id=gw_raw,
                        )
                        continue

                    # Registrar actividad viva de nodo y gateway
                    registry.record_gateway_seen(gateway_id, now)
                    node_rec = registry.get_or_create_node(from_id, now)

                    # 3. Descifrado y decodificación
                    data_obj, decrypt_status = decryptor.decrypt_packet(packet)
                    if decrypt_status == "pki":
                        reporter.pki += 1
                        discard_tracker.record_discard(
                            reason="cifrado_pki",
                            topic=topic_str,
                            from_id=from_id,
                            gateway_id=gateway_id,
                            detail=f"ch={t_info.channel}",
                        )
                        continue
                    elif decrypt_status == "cifrado_desconocido":
                        reporter.cifrado_desconocido += 1
                        discard_tracker.record_discard(
                            reason="cifrado_desconocido",
                            topic=topic_str,
                            from_id=from_id,
                            gateway_id=gateway_id,
                            detail=f"ch={t_info.channel} enc_len={len(packet.encrypted)}",
                        )
                        continue

                    if data_obj:
                        decoded_res = decode_data_payload(
                            from_id,
                            gateway_id,
                            data_obj,
                            ignorar_ok_to_mqtt=config.INGESTA_IGNORAR_OK_TO_MQTT,
                        )
                        if not decoded_res.is_valid_consent:
                            reporter.sin_ok_mqtt += 1
                            discard_tracker.record_discard(
                                reason="sin_ok_mqtt",
                                topic=topic_str,
                                from_id=from_id,
                                gateway_id=gateway_id,
                                detail="ok_to_mqtt=0",
                            )
                            continue
                        portnum_name = decoded_res.portnum_name
                        portnum_num = decoded_res.portnum_num
                        variant = decoded_res.variant
                        payload_dict = decoded_res.payload_dict
                        ok_to_mqtt = decoded_res.ok_to_mqtt
                    else:
                        portnum_name = "other"
                        portnum_num = 0
                        variant = None
                        payload_dict = {}
                        ok_to_mqtt = None

                    # 4. Actualizar metadatos del nodo según tipo de paquete recibido
                    if portnum_name == "nodeinfo" and payload_dict:
                        node_rec.short_name = payload_dict.get("short_name", node_rec.short_name)
                        node_rec.long_name = payload_dict.get("long_name", node_rec.long_name)
                        node_rec.role = payload_dict.get("role", node_rec.role)
                        node_rec.hw_model = payload_dict.get("hw_model", node_rec.hw_model)
                        node_rec.public_key_fp = payload_dict.get("public_key_fp", node_rec.public_key_fp)
                        registry.dirty_nodes.add(from_id)

                    elif portnum_name == "position":
                        p_lat = payload_dict.get("latitude") if payload_dict else None
                        p_lon = payload_dict.get("longitude") if payload_dict else None
                        p_prec = payload_dict.get("precision_m", 10.0) if payload_dict else 10.0
                        if p_lat is not None and p_lon is not None:
                            prov, uncertain = geo_engine.resolve_province(p_lat, p_lon, p_prec)
                            node_rec.latitude = p_lat
                            node_rec.longitude = p_lon
                            node_rec.position_precision_m = p_prec
                            node_rec.position_source = "position"
                            node_rec.last_position_at = now
                            node_rec.province = prov
                            node_rec.border_uncertain = uncertain
                            payload_dict["border_uncertain"] = uncertain
                            registry.dirty_nodes.add(from_id)
                        else:
                            discard_tracker.record_discard(
                                reason="posicion_sin_coords",
                                topic=topic_str,
                                from_id=from_id,
                                gateway_id=gateway_id,
                                detail=f"keys={list(payload_dict.keys()) if payload_dict else []}",
                            )

                    elif portnum_name == "map_report":
                        if payload_dict:
                            node_rec.short_name = payload_dict.get("short_name", node_rec.short_name)
                            node_rec.long_name = payload_dict.get("long_name", node_rec.long_name)
                            node_rec.role = payload_dict.get("role", node_rec.role)
                            node_rec.hw_model = payload_dict.get("hw_model", node_rec.hw_model)
                            p_lat = payload_dict.get("latitude")
                            p_lon = payload_dict.get("longitude")
                            p_prec = payload_dict.get("precision_m", 10.0)
                            if p_lat is not None and p_lon is not None:
                                prov, uncertain = geo_engine.resolve_province(p_lat, p_lon, p_prec)
                                node_rec.latitude = p_lat
                                node_rec.longitude = p_lon
                                node_rec.position_precision_m = p_prec
                                node_rec.position_source = "map_report"
                                node_rec.last_position_at = now
                                node_rec.province = prov
                                node_rec.border_uncertain = uncertain
                                payload_dict["border_uncertain"] = uncertain
                            else:
                                discard_tracker.record_discard(
                                    reason="map_report_sin_coords",
                                    topic=topic_str,
                                    from_id=from_id,
                                    gateway_id=gateway_id,
                                    detail=f"keys={list(payload_dict.keys())}",
                                )
                        registry.dirty_nodes.add(from_id)

                    elif portnum_name == "telemetry" and payload_dict:
                        if "device_metrics" in payload_dict:
                            dm = payload_dict["device_metrics"]
                            node_rec.battery_level = dm.get("battery_level", node_rec.battery_level)
                            node_rec.voltage = dm.get("voltage", node_rec.voltage)
                            node_rec.battery_at = now
                            node_rec.channel_utilization = dm.get("channel_utilization", node_rec.channel_utilization)
                            node_rec.air_util_tx = dm.get("air_util_tx", node_rec.air_util_tx)
                            node_rec.metrics_at = now

                            # Detección de reinicios
                            uptime = dm.get("uptime_seconds")
                            if uptime is not None:
                                prev_ts = node_rec.uptime_at.timestamp() if node_rec.uptime_at else None
                                is_reboot = detect_node_reboot(uptime, now.timestamp(), node_rec.uptime_seconds, prev_ts)
                                if is_reboot:
                                    reporter.reinicios_detectados += 1
                                    node_rec.last_reboot_at = now
                                    dm["reboot"] = True
                                node_rec.uptime_seconds = uptime
                                node_rec.uptime_at = now

                            registry.dirty_nodes.add(from_id)
                        elif "local_stats" in payload_dict:
                            ls = payload_dict["local_stats"]
                            node_rec.channel_utilization = ls.get("channel_utilization", node_rec.channel_utilization)
                            node_rec.air_util_tx = ls.get("air_util_tx", node_rec.air_util_tx)
                            if ls.get("channel_utilization") is not None or ls.get("air_util_tx") is not None:
                                node_rec.metrics_at = now
                            registry.dirty_nodes.add(from_id)

                    # 5. Cálculos de enlace y tiempo de aire
                    hop_start = packet.hop_start if packet.hop_start else None
                    hop_limit = packet.hop_limit if packet.hop_limit else None
                    hops = None
                    if hop_start is not None and hop_limit is not None:
                        calc_hops = hop_start - hop_limit
                        if 0 <= calc_hops <= 7:
                            hops = calc_hops

                    payload_len = len(packet.encrypted) if packet.encrypted else (len(data_obj.payload) if data_obj else 0)
                    airtime = calculate_airtime_ms(
                        payload_len=payload_len,
                        spread_factor=config.LORA_SPREAD_FACTOR,
                        bandwidth_khz=config.LORA_BANDWIDTH,
                        coding_rate_code=config.LORA_CODING_RATE,
                        preamble_symbols=config.INGESTA_LORA_PREAMBULO,
                        is_map_report=(t_info.topic_type == "map"),
                    )

                    node_coords = registry.get_node_coords(from_id)
                    gw_coords = registry.get_node_coords(gateway_id)
                    is_direct, dist_km, is_susp = evaluate_direct_link(
                        hops=hops,
                        via_mqtt=packet.via_mqtt,
                        from_id=from_id,
                        gateway_id=gateway_id,
                        node_coords=node_coords,
                        gw_coords=gw_coords,
                        precision_max_m=config.INGESTA_ENLACE_PRECISION_MAX_M,
                        max_link_km=config.INGESTA_ENLACE_MAX_KM,
                    )

                    reception = ReceptionItem(
                        gateway_id=gateway_id,
                        snr=round(packet.rx_snr, 2) if packet.rx_snr else None,
                        rssi=packet.rx_rssi if packet.rx_rssi else None,
                        hop_limit=hop_limit,
                        hops=hops,
                        relay_node=getattr(packet, "relay_node", None),
                        gw_rx_time=datetime.fromtimestamp(packet.rx_time, timezone.utc) if packet.rx_time else None,
                        at=now,
                        own=(from_id == gateway_id),
                        direct=is_direct,
                        distance_km=dist_km,
                    )

                    unified_candidate = UnifiedPacket(
                        rx_first=now,
                        from_id=from_id,
                        to_id=to_id,
                        packet_id=packet_id,
                        channel=t_info.channel,
                        portnum=portnum_name,
                        portnum_num=portnum_num,
                        variant=variant,
                        decrypt_status=decrypt_status,
                        hop_start=hop_start,
                        hops_min=hops,
                        want_ack=packet.want_ack,
                        via_mqtt=packet.via_mqtt,
                        ok_to_mqtt=ok_to_mqtt,
                        size_bytes=16 + payload_len,
                        airtime_ms=airtime,
                        first_gateway=gateway_id,
                        province=node_rec.province,
                        payload=payload_dict,
                    )

                    # 6. Despachar a deduplicación
                    status = await dedup.process_reception(unified_candidate, reception)
                    if status in ("RECEPTION_WINDOW", "DUPLICATE_GATEWAY"):
                        reporter.duplicados += 1

        except MqttError as e:
            logger.warning("Error de conexión MQTT: %s. Reintentando en %.1f s...", e, backoff)
            reporter.mqtt_connected = False
            await asyncio.sleep(backoff)
            backoff = min(backoff * 2.0, 30.0)
        except Exception as e:
            logger.error("Excepción inesperada en bucle de ingesta: %s", e, exc_info=True)
            await asyncio.sleep(1.0)

    # 9. Drenaje y apagado ordenado
    discard_summary_task.cancel()
    try:
        await discard_summary_task
    except asyncio.CancelledError:
        pass
    discard_tracker.log_periodic_summary("cierre")

    logger.info("Cerrando ventanas abiertas de deduplicación...")
    await dedup.flush_all_open_windows()

    logger.info("Drenando almacenamiento y volcando estado de registros...")
    await storage.stop()

    logger.info("Deteniendo servidor de salud...")
    await health_runner.cleanup()

    logger.info("Cerrando pool de base de datos...")
    await db_pool.close()

    logger.info("Servicio snm-ingesta finalizado correctamente.")


if __name__ == "__main__":
    asyncio.run(main())
