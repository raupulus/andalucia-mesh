"""Tests unitarios para la lógica de filtrado y contratos de sync-peers."""

from __future__ import annotations

from typing import Any
import pytest

from src.config import Config


def test_config_user_agent_format() -> None:
    """Verifica el formato canónico de cortesía de la cabecera User-Agent."""
    cfg = Config(
        project_name="Andalucía Mesh",
        project_domain="mesh.desdechipiona.es",
        project_contact="public@raupulus.dev",
    )
    expected = "Andalucía Mesh-PeerSync/1.0 (+https://mesh.desdechipiona.es; public@raupulus.dev)"
    assert cfg.user_agent == expected


def test_channel_index_mapping() -> None:
    """Verifica que el canal primario reciba índice 0 y el resto índices estables."""
    cfg = Config(
        allowed_channels_raw="SFNarrow,Cadiz,Sevilla",
        primary_channel="SFNarrow",
    )
    res_prim = cfg.get_channel_index_and_name("SFNarrow")
    assert res_prim is not None
    assert res_prim[0] == 0
    assert res_prim[1] == "SFNarrow"

    # Con acentos: 'Cádiz' mapea a 'Cadiz'
    res_cadiz = cfg.get_channel_index_and_name("Cádiz")
    assert res_cadiz is not None
    assert res_cadiz[0] == 1
    assert res_cadiz[1] == "Cadiz"

    # Canal no permitido
    assert cfg.get_channel_index_and_name("Madrid") is None


@pytest.mark.asyncio
async def test_health_server_deactivated_peer(monkeypatch: pytest.MonkeyPatch) -> None:
    """Verifica que un peer desactivado se marque con estado 'desactivado' y ok False."""
    from unittest.mock import AsyncMock, MagicMock
    from src.health import HealthServer
    from src.peers import PeerConfig

    mock_pool = MagicMock()
    mock_syncer = MagicMock()
    mock_syncer.potatomesh_status = "ok"

    # PeerConfig en el gestor: malla-1 activa, malla-2 desactivada
    p1 = PeerConfig("malla-1", "Malla 1", "https://potato1.example.org", activo=True)
    p2 = PeerConfig("malla-2", "Malla 2", "https://potato2.example.org", activo=False)
    mock_syncer.peer_manager._current_peers = {"malla-1": p1, "malla-2": p2}

    # Simular get_all_peer_states
    async def mock_get_states(pool: Any) -> list[dict[str, Any]]:
        return [
            {"id": "malla-1", "estado": "ok", "ultimo_ok": "2026-10-08T00:00:00Z", "fallos_consecutivos": 0},
            {"id": "malla-2", "estado": "caido", "ultimo_ok": None, "fallos_consecutivos": 5},
        ]

    monkeypatch.setattr("src.health.get_all_peer_states", mock_get_states)

    server = HealthServer(port=8080, pool=mock_pool, syncer=mock_syncer)
    mock_request = MagicMock()
    resp = await server.handle_health(mock_request)
    assert resp.status == 200

    import json
    data = json.loads(resp.text)
    assert data["ok"] is True
    assert len(data["peers"]) == 2

    peer_map = {p["id"]: p for p in data["peers"]}
    assert peer_map["malla-1"]["estado"] == "ok"
    assert peer_map["malla-1"]["activo"] is True
    assert peer_map["malla-1"]["ok"] is True

    assert peer_map["malla-2"]["estado"] == "desactivado"
    assert peer_map["malla-2"]["activo"] is False
    assert peer_map["malla-2"]["ok"] is False


@pytest.mark.asyncio
async def test_sync_nodes_formats_dict() -> None:
    """Verifica que _sync_nodes transforme una lista de nodos en un diccionario para PotatoMesh."""
    from unittest.mock import AsyncMock, MagicMock
    from src.syncer import PeerSyncer
    from src.peers import PeerConfig

    cfg = Config()
    mock_pool = MagicMock()
    mock_peer_manager = MagicMock()
    mock_publisher = MagicMock()
    syncer = PeerSyncer(cfg, mock_pool, mock_peer_manager, mock_publisher)

    # Simular _fetch_json devolviendo una lista de nodos
    node_list = [
        {"node_id": "!11111111", "short_name": "N1"},
        {"node_id": "!22222222", "short_name": "N2"},
    ]
    syncer._fetch_json = AsyncMock(return_value=node_list)
    syncer._post_local_potatomesh = AsyncMock()
    syncer.mqtt_publisher = MagicMock()
    syncer.mqtt_publisher.publish_event = AsyncMock()

    peer = PeerConfig("malla-remota", "Malla Remota", "https://potato.example.org", activo=True)
    mock_session = MagicMock()

    # Parchear update_cursor_nodes
    with pytest.MonkeyPatch.context() as mp:
        mp.setattr("src.syncer.update_cursor_nodes", AsyncMock())
        await syncer._sync_nodes(peer, mock_session, {}, {})

    # Verificar que _post_local_potatomesh recibió un diccionario
    assert syncer._post_local_potatomesh.call_count == 1
    call_args = syncer._post_local_potatomesh.call_args
    assert call_args[0][1] == "nodes"
    posted_payload = call_args[0][2]
    assert isinstance(posted_payload, dict)
    assert "!11111111" in posted_payload
    assert "!22222222" in posted_payload
    assert posted_payload["!11111111"]["short_name"] == "N1"


@pytest.mark.asyncio
async def test_sync_nodes_dynamic_limit() -> None:
    """Verifica que _sync_nodes use limit=1000 en arranque en frío y limit=30 en caliente."""
    from datetime import datetime, timezone, timedelta
    from unittest.mock import AsyncMock, MagicMock
    from src.syncer import PeerSyncer
    from src.peers import PeerConfig

    cfg = Config()
    mock_pool = MagicMock()
    mock_peer_manager = MagicMock()
    mock_publisher = MagicMock()
    syncer = PeerSyncer(cfg, mock_pool, mock_peer_manager, mock_publisher)

    syncer._fetch_json = AsyncMock(return_value=[])
    syncer._post_local_potatomesh = AsyncMock()
    syncer.mqtt_publisher = MagicMock()
    syncer.mqtt_publisher.publish_event = AsyncMock()

    peer = PeerConfig("malla-test", "Malla Test", "https://potato.test.org", activo=True, intervalo_nodos_s=60)
    mock_session = MagicMock()

    with pytest.MonkeyPatch.context() as mp:
        mp.setattr("src.syncer.update_cursor_nodes", AsyncMock())

        # 1. Arranque en frío: last_node_sync es None -> limit=1000
        await syncer._sync_nodes(peer, mock_session, {}, {})
        assert syncer._fetch_json.call_count == 1
        url_called = syncer._fetch_json.call_args[0][1]
        assert "limit=1000" in url_called

        # 2. Sincronización continua: last_node_sync pasado -> limit=30
        past_time = datetime.now(timezone.utc) - timedelta(seconds=120)
        await syncer._sync_nodes(peer, mock_session, {}, {"last_node_sync": past_time})
        assert syncer._fetch_json.call_count == 2
        url_called_2 = syncer._fetch_json.call_args[0][1]
        assert "limit=30" in url_called_2


def test_normalize_trace_payload_hex_and_hops_fallback() -> None:
    """Verifica que src/dest en formato !hex o ausentes se normalizan a enteros u32."""
    from src.syncer import coerce_node_num, normalize_trace_payload

    assert coerce_node_num("!d86cbf84") == 0xD86CBF84
    assert coerce_node_num(3631005572) == 3631005572
    assert coerce_node_num("3631005572") == 3631005572
    assert coerce_node_num("invalido") is None

    # Caso 1: src/dest y hops en formato !hex
    tr_hex = {
        "id": 2154457785,
        "src": "!d86cbf84",
        "dest": "!5f3a3a29",
        "rx_time": 1798650000,
        "hops": ["!d86cbf84", "!1531b526", "!5f3a3a29"],
    }
    norm = normalize_trace_payload(tr_hex)
    assert norm["src"] == 0xD86CBF84
    assert norm["dest"] == 0x5F3A3A29
    assert norm["hops"] == [0xD86CBF84, 0x1531B526, 0x5F3A3A29]

    # Caso 2: src/dest nulos pero deducibles desde hops
    tr_missing = {
        "id": 2154457786,
        "src": None,
        "dest": None,
        "rx_time": 1798650001,
        "hops": [0xD86CBF84, 0x5F3A3A29],
    }
    norm2 = normalize_trace_payload(tr_missing)
    assert norm2["src"] == 0xD86CBF84
    assert norm2["dest"] == 0x5F3A3A29


@pytest.mark.asyncio
async def test_sync_traces_dedup_inclusive_cursor() -> None:
    """Verifica que _sync_traces normaliza y no reenvía trazas ya vistas en ?since= inclusivo."""
    from datetime import datetime, timezone
    from unittest.mock import AsyncMock, MagicMock
    from src.syncer import PeerSyncer
    from src.peers import PeerConfig

    cfg = Config()
    syncer = PeerSyncer(cfg, MagicMock(), MagicMock(), MagicMock())

    sample_trace = [
        {
            "id": 2154457785,
            "src": "!d86cbf84",
            "dest": "!5f3a3a29",
            "rx_time": 1798650000,
            "hops": ["!d86cbf84", "!5f3a3a29"],
        }
    ]
    syncer._fetch_json = AsyncMock(return_value=sample_trace)
    syncer._post_local_potatomesh = AsyncMock()
    syncer.mqtt_publisher = MagicMock()
    syncer.mqtt_publisher.publish_event = AsyncMock()

    peer = PeerConfig("almeria", "Almería", "https://almeria.example.org", activo=True)
    cursor = {"last_trace_time": datetime.fromtimestamp(1798650000, tz=timezone.utc)}

    with pytest.MonkeyPatch.context() as mp:
        mp.setattr("src.syncer.update_cursor_traces", AsyncMock())

        # Ciclo 1: despacha la traza normalizada con src/dest enteros
        await syncer._sync_traces(peer, MagicMock(), {}, cursor)
        assert syncer._post_local_potatomesh.call_count == 1
        sent = syncer._post_local_potatomesh.call_args[0][2]
        assert sent[0]["src"] == 0xD86CBF84
        assert sent[0]["dest"] == 0x5F3A3A29

        # Ciclo 2: el peer vuelve a devolver el mismo elemento frontera -> no reenvía
        await syncer._sync_traces(peer, MagicMock(), {}, cursor)
        assert syncer._post_local_potatomesh.call_count == 1
        assert syncer.mqtt_publisher.publish_event.call_count == 1
