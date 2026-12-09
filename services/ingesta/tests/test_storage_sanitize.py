"""Pruebas unitarias aisladas contra poison-pills (bytes nulos \\x00) y DataError en storage."""

from __future__ import annotations

import asyncio
from datetime import datetime, timezone
from typing import Any

import asyncpg
from meshtastic.protobuf import mesh_pb2, portnums_pb2

from src.decoder import decode_data_payload
from src.dedup import ReceptionItem, UnifiedPacket
from src.registry import NodeRegistry
from src.storage import StorageManager, sanitize_pg_value


def test_sanitize_pg_value_strips_nul_recursively() -> None:
    """Verifica que sanitize_pg_value elimine \\x00 en estructuras anidadas."""
    dirty = {
        "text": "Hola\x00Mundo\x00",
        "key\x00nul": ["uno\x00", ("dos\x00", 123, None)],
        "nested": {"long_name": "\x00Nodo Sur\x00"},
    }
    cleaned = sanitize_pg_value(dirty)
    assert cleaned == {
        "text": "HolaMundo",
        "keynul": ["uno", ("dos", 123, None)],
        "nested": {"long_name": "Nodo Sur"},
    }


def test_decoder_strips_nul_in_text_and_nodeinfo() -> None:
    """Verifica que decode_data_payload limpie \\x00 en mensajes de texto y NodeInfo."""
    txt_data = mesh_pb2.Data(
        portnum=portnums_pb2.PortNum.TEXT_MESSAGE_APP,
        payload=b"Mensaje con nulo\x00final",
        bitfield=1,
    )
    dec_txt = decode_data_payload("!11223344", "!11223344", txt_data)
    assert dec_txt.payload_dict["text"] == "Mensaje con nulofinal"
    assert "\x00" not in dec_txt.payload_dict["text"]

    user = mesh_pb2.User(
        id="!11223344",
        long_name="Nodo\x00Cádiz",
        short_name="NC\x00",
    )
    ni_data = mesh_pb2.Data(
        portnum=portnums_pb2.PortNum.NODEINFO_APP,
        payload=user.SerializeToString(),
        bitfield=1,
    )
    dec_ni = decode_data_payload("!11223344", "!11223344", ni_data)
    assert dec_ni.payload_dict["long_name"] == "NodoCádiz"
    assert dec_ni.payload_dict["short_name"] == "NC"


def test_registry_peer_item_strips_nul() -> None:
    """Verifica que NodeRecord.update_from_peer_item elimine \\x00."""
    now = datetime.now(timezone.utc)
    reg = NodeRegistry()
    node = reg.get_or_create_node("!aabbccdd", now)
    node.update_from_peer_item(
        {
            "short_name": "AB\x00",
            "long_name": "Almería\x00 Sur",
            "hw_model": "TBEAM\x00",
            "role": "ROUTER\x00",
            "firmware": "2.5.0\x00",
        }
    )
    assert node.short_name == "AB"
    assert node.long_name == "Almería Sur"
    assert node.hw_model == "TBEAM"
    assert node.role == "ROUTER"
    assert node.firmware == "2.5.0"


class _FakeTx:
    async def __aenter__(self) -> "_FakeTx":
        return self

    async def __aexit__(self, exc_type: Any, exc: Any, tb: Any) -> bool:
        return False


class _FakeConn:
    def __init__(self, bad_packet_id: int) -> None:
        self.bad_packet_id = bad_packet_id
        self.inserted_packets: list[tuple[Any, ...]] = []

    def transaction(self) -> _FakeTx:
        return _FakeTx()

    async def copy_records_to_table(
        self,
        table_name: str,
        *,
        records: list[tuple[Any, ...]],
        columns: list[str],
    ) -> None:
        if table_name == "packet":
            for rec in records:
                if rec[3] == self.bad_packet_id:
                    raise asyncpg.UntranslatableCharacterError(
                        "unsupported Unicode escape sequence"
                    )
            self.inserted_packets.extend(records)

    async def execute(self, *args: Any, **kwargs: Any) -> None:
        return None


class _FakeAcquireCtx:
    def __init__(self, conn: _FakeConn) -> None:
        self._conn = conn

    async def __aenter__(self) -> _FakeConn:
        return self._conn

    async def __aexit__(self, exc_type: Any, exc: Any, tb: Any) -> bool:
        return False


class _FakePool:
    def __init__(self, conn: _FakeConn) -> None:
        self._conn = conn

    def acquire(self) -> _FakeAcquireCtx:
        return _FakeAcquireCtx(self._conn)


def _make_packet(packet_id: int, text: str) -> UnifiedPacket:
    now = datetime.now(timezone.utc)
    rec = ReceptionItem(
        gateway_id="!11223344",
        at=now,
        snr=5.0,
        rssi=-95,
        hop_limit=3,
        hops=0,
        relay_node=None,
        gw_rx_time=None,
        own=True,
        direct=True,
        distance_km=0.0,
    )
    return UnifiedPacket(
        rx_first=now,
        from_id="!11223344",
        to_id="!ffffffff",
        packet_id=packet_id,
        channel="SFNarrow",
        portnum="text",
        portnum_num=1,
        variant=None,
        decrypt_status="descifrado",
        hop_start=3,
        hops_min=0,
        want_ack=False,
        via_mqtt=False,
        ok_to_mqtt=True,
        size_bytes=24,
        airtime_ms=160.3,
        first_gateway="!11223344",
        province="Cadiz",
        payload={"text": text},
        receptions=[rec],
    )


def test_storage_salvages_valid_rows_on_data_error() -> None:
    """Verifica que un DataError aísle y descarte solo la fila corrupta sin bloquear la cola."""
    fake_conn = _FakeConn(bad_packet_id=202)
    fake_pool = _FakePool(fake_conn)
    mgr = StorageManager(db_pool=fake_pool, registry=NodeRegistry())  # type: ignore[arg-type]

    mgr.enqueue_unified_packet(_make_packet(101, "Paquete sano 1\x00"))
    mgr.enqueue_unified_packet(_make_packet(202, "Paquete con DataError simulado"))
    mgr.enqueue_unified_packet(_make_packet(303, "Paquete sano 2"))

    # Verificar que \u0000 ya fue eliminado al encolar
    assert "\\u0000" not in mgr._q_packet[0][-1]

    asyncio.run(mgr.flush_all_batches())

    assert mgr.total_queued_rows == 0
    assert mgr.db_status == "conectada"
    assert mgr.filas_descartadas_bd == 1
    assert [r[3] for r in fake_conn.inserted_packets] == [101, 303]
