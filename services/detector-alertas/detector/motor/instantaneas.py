"""Gestión de instantáneas del estado del motor comprimidas en gzip."""

import gzip
import json
import logging
from collections import deque
from datetime import datetime
from typing import Any

import asyncpg

from detector.motor.estado import EstadoGateway, EstadoMotor, EstadoNodo

logger = logging.getLogger(__name__)

FORMATO_SNAPSHOT = 2


class GestorInstantaneas:
    """Serializa y restaura instantáneas completas del estado del motor en PostgreSQL."""

    @staticmethod
    def serializar(estado: EstadoMotor) -> bytes:
        """Serializa el estado completo del motor a JSON y lo comprime con gzip."""
        nodes_data: dict[str, Any] = {}
        for nid, n in estado.nodes.items():
            nodes_data[nid] = {
                "short": n.short,
                "long": n.long,
                "role": n.role,
                "hw": n.hw,
                "firmware": n.firmware,
                "is_gateway": n.is_gateway,
                "province": n.province,
                "first_seen": n.first_seen.isoformat(),
                "last_seen": n.last_seen.isoformat(),
                "public_key": n.public_key,
                "previous_keys": list(n.previous_keys),
                "last_key_change_at": n.last_key_change_at.isoformat() if n.last_key_change_at else None,
                "positions_24h": [
                    (dt.isoformat(), lat, lon) for dt, lat, lon in n.positions_24h
                ],
                "direct_neighbors": {
                    vec_id: [dt.isoformat(), snr]
                    for vec_id, (dt, snr) in n.direct_neighbors.items()
                },
                "last_uptime_seconds": n.last_uptime_seconds,
                "reboots_24h": [dt.isoformat() for dt in n.reboots_24h],
                "nodeinfo_timestamps_1h": [dt.isoformat() for dt in n.nodeinfo_timestamps_1h],
                "battery_samples": [
                    (dt.isoformat(), bat, volt) for dt, bat, volt in n.battery_samples
                ],
                "packet_timestamps_10m": [dt.isoformat() for dt in n.packet_timestamps_10m],
                "hourly_packets": {str(k): v for k, v in n.hourly_packets.items()},
                "text_messages_10m": [dt.isoformat() for dt in n.text_messages_10m],
                "telemetry_emissions_1h": [
                    (dt.isoformat(), var) for dt, var in n.telemetry_emissions_1h
                ],
                "traceroute_timestamps_1h": [dt.isoformat() for dt in n.traceroute_timestamps_1h],
                "broadcast_polls_1h": [
                    (dt.isoformat(), pnum) for dt, pnum in n.broadcast_polls_1h
                ],
                "private_chaff_1h": [dt.isoformat() for dt in n.private_chaff_1h],
                "position_timestamps_1h": [dt.isoformat() for dt in n.position_timestamps_1h],
                "intervals": list(n.intervals),
                "_last_packet_time": n._last_packet_time.isoformat() if n._last_packet_time else None,
                "hop_starts": list(n.hop_starts),
                "all_emissions": [
                    (dt.isoformat(), pnum) for dt, pnum in n.all_emissions
                ],
                "broadcast_variant_timestamps": {
                    var: [dt.isoformat() for dt in dq]
                    for var, dq in n.broadcast_variant_timestamps.items()
                },
                "last_channel_utilization": n.last_channel_utilization,
                "last_chutil_at": n.last_chutil_at.isoformat() if n.last_chutil_at else None,
                "last_air_util_tx": n.last_air_util_tx,
                "last_air_util_at": n.last_air_util_at.isoformat() if n.last_air_util_at else None,
            }

        gateways_data: dict[str, Any] = {}
        for gid, g in estado.gateways.items():
            gateways_data[gid] = {
                "last_seen_at": g.last_seen_at.isoformat(),
                "last_lora_rx_at": g.last_lora_rx_at.isoformat() if g.last_lora_rx_at else None,
                "has_prior_traffic": g.has_prior_traffic,
                "receptions_count": g.receptions_count,
                "reception_intervals": list(g.reception_intervals),
                "_last_reception_time": g._last_reception_time.isoformat() if g._last_reception_time else None,
            }

        known_ids_data = {nid: dt.isoformat() for nid, dt in estado.known_ids_90d.items()}
        rf_links_data = [
            [src, dst, dt.isoformat(), snr]
            for (src, dst), (dt, snr) in estado.rf_links.items()
        ]
        mesh_recent_data = [
            [dt.isoformat(), nid] for dt, nid in estado.mesh_recent_nodes
        ]
        mesh_hourly_data = {
            str(h): list(samples)
            for h, samples in estado.mesh_hourly_samples.items()
        }

        payload = {
            "version": FORMATO_SNAPSHOT,
            "started_at": estado.started_at.isoformat(),
            "nodes": nodes_data,
            "gateways": gateways_data,
            "known_ids_90d": known_ids_data,
            "rf_links": rf_links_data,
            "mesh_recent_nodes": mesh_recent_data,
            "mesh_hourly_samples": mesh_hourly_data,
        }

        json_bytes = json.dumps(payload, ensure_ascii=False).encode("utf-8")
        return gzip.compress(json_bytes)

    @staticmethod
    def deserializar(blob: bytes) -> EstadoMotor:
        """Descomprime un blob gzip (v1 o v2) y reconstruye íntegramente el objeto EstadoMotor."""
        json_bytes = gzip.decompress(blob)
        data: dict[str, Any] = json.loads(json_bytes.decode("utf-8"))

        started_at = datetime.fromisoformat(data["started_at"])
        estado = EstadoMotor(started_at=started_at)

        for nid, nd in data.get("nodes", {}).items():
            nodo = EstadoNodo(
                node_id=nid,
                short=nd.get("short"),
                long=nd.get("long"),
                role=nd.get("role"),
                hw=nd.get("hw"),
                firmware=nd.get("firmware"),
                is_gateway=bool(nd.get("is_gateway", False)),
                province=nd.get("province"),
                first_seen=datetime.fromisoformat(nd["first_seen"]),
                last_seen=datetime.fromisoformat(nd["last_seen"]),
                public_key=nd.get("public_key"),
                previous_keys=[str(k) for k in nd.get("previous_keys", [])],
                last_key_change_at=(
                    datetime.fromisoformat(nd["last_key_change_at"])
                    if nd.get("last_key_change_at")
                    else None
                ),
                last_uptime_seconds=nd.get("last_uptime_seconds"),
            )
            for ts, lat, lon in nd.get("positions_24h", []):
                nodo.positions_24h.append((datetime.fromisoformat(ts), float(lat), float(lon)))
            for vec_id, vec_val in nd.get("direct_neighbors", {}).items():
                if isinstance(vec_val, (list, tuple)) and len(vec_val) == 2:
                    nodo.direct_neighbors[str(vec_id)] = (
                        datetime.fromisoformat(str(vec_val[0])),
                        float(vec_val[1]),
                    )
            nodo.reboots_24h.extend(datetime.fromisoformat(ts) for ts in nd.get("reboots_24h", []))
            nodo.nodeinfo_timestamps_1h.extend(
                datetime.fromisoformat(ts) for ts in nd.get("nodeinfo_timestamps_1h", [])
            )
            for ts, bat, volt in nd.get("battery_samples", []):
                nodo.battery_samples.append((datetime.fromisoformat(ts), int(bat), float(volt)))
            nodo.packet_timestamps_10m.extend(
                datetime.fromisoformat(ts) for ts in nd.get("packet_timestamps_10m", [])
            )
            nodo.hourly_packets = {int(k): int(v) for k, v in nd.get("hourly_packets", {}).items()}
            nodo.text_messages_10m.extend(
                datetime.fromisoformat(ts) for ts in nd.get("text_messages_10m", [])
            )
            for ts, var in nd.get("telemetry_emissions_1h", []):
                nodo.telemetry_emissions_1h.append((datetime.fromisoformat(ts), str(var)))
            nodo.traceroute_timestamps_1h.extend(
                datetime.fromisoformat(ts) for ts in nd.get("traceroute_timestamps_1h", [])
            )
            for ts, pnum in nd.get("broadcast_polls_1h", []):
                nodo.broadcast_polls_1h.append((datetime.fromisoformat(ts), str(pnum)))
            nodo.private_chaff_1h.extend(
                datetime.fromisoformat(ts) for ts in nd.get("private_chaff_1h", [])
            )
            nodo.position_timestamps_1h.extend(
                datetime.fromisoformat(ts) for ts in nd.get("position_timestamps_1h", [])
            )
            nodo.intervals.extend(float(iv) for iv in nd.get("intervals", []))
            if nd.get("_last_packet_time"):
                nodo._last_packet_time = datetime.fromisoformat(nd["_last_packet_time"])
            nodo.hop_starts.extend(int(h) for h in nd.get("hop_starts", []))
            for ts, pnum in nd.get("all_emissions", []):
                nodo.all_emissions.append((datetime.fromisoformat(ts), str(pnum)))
            for var, ts_list in nd.get("broadcast_variant_timestamps", {}).items():
                if isinstance(ts_list, list):
                    dq = nodo.broadcast_variant_timestamps.setdefault(str(var), deque(maxlen=100))
                    dq.extend(datetime.fromisoformat(ts) for ts in ts_list)
            nodo.last_channel_utilization = nd.get("last_channel_utilization")
            if nd.get("last_chutil_at"):
                nodo.last_chutil_at = datetime.fromisoformat(nd["last_chutil_at"])
            nodo.last_air_util_tx = nd.get("last_air_util_tx")
            if nd.get("last_air_util_at"):
                nodo.last_air_util_at = datetime.fromisoformat(nd["last_air_util_at"])

            estado.nodes[nid] = nodo

        for gid, gd in data.get("gateways", {}).items():
            gw = EstadoGateway(
                gateway_id=gid,
                last_seen_at=datetime.fromisoformat(gd["last_seen_at"]),
                last_lora_rx_at=(
                    datetime.fromisoformat(gd["last_lora_rx_at"])
                    if gd.get("last_lora_rx_at")
                    else None
                ),
                has_prior_traffic=bool(gd.get("has_prior_traffic", False)),
                receptions_count=int(gd.get("receptions_count", 0)),
            )
            gw.reception_intervals.extend(float(iv) for iv in gd.get("reception_intervals", []))
            if gd.get("_last_reception_time"):
                gw._last_reception_time = datetime.fromisoformat(gd["_last_reception_time"])
            estado.gateways[gid] = gw

        for nid, ts in data.get("known_ids_90d", {}).items():
            estado.known_ids_90d[nid] = datetime.fromisoformat(ts)

        for entry in data.get("rf_links", []):
            if isinstance(entry, (list, tuple)) and len(entry) == 4:
                estado.rf_links[(str(entry[0]), str(entry[1]))] = (
                    datetime.fromisoformat(str(entry[2])),
                    float(entry[3]),
                )

        for entry in data.get("mesh_recent_nodes", []):
            if isinstance(entry, (list, tuple)) and len(entry) == 2:
                estado.mesh_recent_nodes.append(
                    (datetime.fromisoformat(str(entry[0])), str(entry[1]))
                )

        for hour_key, samples in data.get("mesh_hourly_samples", {}).items():
            h_idx = int(hour_key)
            if h_idx in estado.mesh_hourly_samples and isinstance(samples, list):
                estado.mesh_hourly_samples[h_idx].extend(int(s) for s in samples)

        return estado

    @classmethod
    async def guardar_en_db(cls, conn: asyncpg.Connection, estado: EstadoMotor) -> None:
        """Guarda una instantánea comprimida en la base de datos y retiene solo las 3 últimas."""
        blob = cls.serializar(estado)
        num_nodos = len(estado.nodes)
        await conn.execute(
            """
            INSERT INTO estado_snapshot (formato, nodos, datos)
            VALUES ($1, $2, $3)
            """,
            FORMATO_SNAPSHOT,
            num_nodos,
            blob,
        )
        await conn.execute(
            """
            DELETE FROM estado_snapshot
            WHERE id < (
                SELECT id FROM estado_snapshot ORDER BY id DESC OFFSET 2 LIMIT 1
            )
            """
        )
        logger.debug("Instantánea de estado guardada en DB (%d nodos, %d bytes comprimidos).", num_nodos, len(blob))

    @classmethod
    async def restaurar_desde_db(cls, conn: asyncpg.Connection) -> EstadoMotor | None:
        """Restaura la última instantánea válida desde la base de datos (compatible con v1 y v2)."""
        row = await conn.fetchrow(
            """
            SELECT datos FROM estado_snapshot
            WHERE formato IN (1, $1)
            ORDER BY id DESC LIMIT 1
            """,
            FORMATO_SNAPSHOT,
        )
        if not row:
            logger.info("No se encontraron instantáneas de estado previas en DB.")
            return None

        try:
            blob: bytes = row["datos"]
            estado = cls.deserializar(blob)
            logger.info("Estado restaurado desde DB (%d nodos, %d gateways).", len(estado.nodes), len(estado.gateways))
            return estado
        except Exception as e:
            logger.error("Error al deserializar la instantánea de estado: %s", e)
            return None

    @classmethod
    async def restaurar_ciclo_desde_db(cls, conn: asyncpg.Connection, ciclo: Any) -> None:
        """Restaura en memoria las alertas abiertas y resueltas recientes en el GestorCicloVida."""
        from detector.motor.protocolos import AlertaAbierta

        query_abiertas = """
            SELECT id, regla, nodo, riesgo, tipo, mensaje, nodos, nodo_info,
                   datos, estado, abierta_en, actualizada_en, resuelta_en,
                   reaperturas, evidencia_en
            FROM alerta
            WHERE estado = 'abierta';
        """
        try:
            filas_abiertas = await conn.fetch(query_abiertas)
            for r in filas_abiertas:
                nodo_info = r["nodo_info"]
                if isinstance(nodo_info, str):
                    nodo_info = json.loads(nodo_info)
                datos = r["datos"]
                if isinstance(datos, str):
                    datos = json.loads(datos)

                alerta = AlertaAbierta(
                    id=r["id"],
                    regla=r["regla"],
                    nodo=r["nodo"],
                    riesgo=r["riesgo"],
                    tipo=r["tipo"],
                    mensaje=r["mensaje"],
                    nodos=list(r["nodos"] or []),
                    nodo_info=nodo_info,
                    datos=dict(datos or {}),
                    estado=r["estado"],
                    abierta_en=r["abierta_en"],
                    actualizada_en=r["actualizada_en"],
                    resuelta_en=r["resuelta_en"],
                    reaperturas=r["reaperturas"],
                    evidencia_en=r["evidencia_en"],
                    ultima_transicion_en=r["actualizada_en"],
                )
                ciclo.alertas_abiertas[alerta.clave] = alerta
            logger.info("Restauradas %d alertas abiertas en ciclo de vida desde DB.", len(filas_abiertas))

            query_resueltas = """
                SELECT id, regla, nodo, riesgo, tipo, mensaje, nodos, nodo_info,
                       datos, estado, abierta_en, actualizada_en, resuelta_en,
                       reaperturas, evidencia_en
                FROM alerta
                WHERE estado = 'resuelta'
                  AND resuelta_en >= now() - interval '2 hours';
            """
            filas_resueltas = await conn.fetch(query_resueltas)
            for r in filas_resueltas:
                nodo_info = r["nodo_info"]
                if isinstance(nodo_info, str):
                    nodo_info = json.loads(nodo_info)
                datos = r["datos"]
                if isinstance(datos, str):
                    datos = json.loads(datos)

                alerta = AlertaAbierta(
                    id=r["id"],
                    regla=r["regla"],
                    nodo=r["nodo"],
                    riesgo=r["riesgo"],
                    tipo=r["tipo"],
                    mensaje=r["mensaje"],
                    nodos=list(r["nodos"] or []),
                    nodo_info=nodo_info,
                    datos=dict(datos or {}),
                    estado=r["estado"],
                    abierta_en=r["abierta_en"],
                    actualizada_en=r["actualizada_en"],
                    resuelta_en=r["resuelta_en"],
                    reaperturas=r["reaperturas"],
                    evidencia_en=r["evidencia_en"],
                    ultima_transicion_en=r["actualizada_en"],
                )
                ciclo.historial_resueltas[alerta.clave] = alerta
            logger.info("Restauradas %d alertas resueltas recientes en ciclo de vida desde DB.", len(filas_resueltas))
        except Exception as e:
            logger.error("Error al restaurar alertas en ciclo de vida desde DB: %s", e)

