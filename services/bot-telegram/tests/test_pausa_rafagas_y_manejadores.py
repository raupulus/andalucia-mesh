"""Pruebas de regresión para /pause, agrupación anti-ráfaga, migraciones, settings y manejadores de Telegram."""

from contextlib import asynccontextmanager
from datetime import UTC, datetime, timedelta
from typing import Any
from unittest.mock import AsyncMock, MagicMock

import pytest

from bot_telegram.cliente import configurar_cliente_telegram
from bot_telegram.configuracion import ConfiguracionBotTelegram
from bot_telegram.manejadores import ManejadoresTelegram
from nucleo.catalogo import GestorCatalogo
from nucleo.comandos import GestorComandos
from nucleo.config import ConfiguracionBots
from nucleo.motor_envios import MotorEnvios


class FakeCursor:
    """Cursor asíncrono simulado para verificar consultas y resultados SQL."""

    def __init__(self, respuestas: list[Any], ejecutadas: list[tuple[str, Any]]) -> None:
        self._respuestas = respuestas
        self._ejecutadas = ejecutadas

    async def execute(self, sql: str, params: Any = None) -> None:
        self._ejecutadas.append((" ".join(sql.split()), params))

    async def fetchone(self) -> Any:
        return self._respuestas.pop(0) if self._respuestas else None

    async def fetchall(self) -> list[Any]:
        res = self._respuestas.pop(0) if self._respuestas else []
        return list(res) if isinstance(res, list) else []

    async def __aenter__(self) -> "FakeCursor":
        return self

    async def __aexit__(self, *args: object) -> None:
        return None


class FakeConn:
    """Conexión asíncrona simulada compatible con GestorBase."""

    def __init__(self, respuestas: list[Any], ejecutadas: list[tuple[str, Any]]) -> None:
        self._respuestas = respuestas
        self._ejecutadas = ejecutadas

    def cursor(self) -> FakeCursor:
        return FakeCursor(self._respuestas, self._ejecutadas)

    @asynccontextmanager
    async def transaction(self) -> Any:
        yield


def _crear_gestor_base_falso(respuestas: list[Any]) -> tuple[MagicMock, list[tuple[str, Any]]]:
    """Construye un GestorBase simulado que registra todas las sentencias SQL ejecutadas."""
    ejecutadas: list[tuple[str, Any]] = []
    conn = FakeConn(respuestas, ejecutadas)
    gestor = MagicMock()

    @asynccontextmanager
    async def _ctx_conn() -> Any:
        yield conn

    gestor.conexion = _ctx_conn
    return gestor, ejecutadas


@pytest.mark.asyncio
async def test_comando_consulta_en_grupo_pausado_no_reactiva_destino_ni_bloquea_pause() -> None:
    """Verifica TG-C03 y TG-M02: /status no reactiva un chat en /pause y el rate-limit no bloquea /pause."""
    config = ConfiguracionBotTelegram(
        db_name="test",
        db_user="test",
        db_password="secret",
        telegram_bot_token="123456:ABCDEF",
    )
    gestor_base, ejecutadas = _crear_gestor_base_falso([])
    bot = MagicMock()
    bot.send_message = AsyncMock(return_value=MagicMock(message_id=10))
    bot.get_chat_member = AsyncMock(return_value=MagicMock())

    comandos = MagicMock()
    comandos.ejecutar_status = AsyncMock(return_value="Estado OK")
    comandos.ejecutar_pause = AsyncMock(return_value="Pausado OK")

    manejadores = ManejadoresTelegram(bot, config, gestor_base, comandos, "andalucia_mesh_bot")

    # 1. Un miembro cualquiera envía /status en el supergrupo -100999
    msg_status = MagicMock()
    msg_status.migrate_to_chat_id = None
    msg_status.text = "/status"
    msg_status.date = datetime.now(UTC)
    msg_status.chat.id = -100999
    msg_status.chat.type = "supergroup"
    msg_status.chat.is_forum = False
    msg_status.sender_chat = None
    msg_status.from_user.id = 42

    await manejadores.manejar_mensaje(msg_status)

    # La sentencia SQL de alta perdida NO debe hacer SET activo = true
    assert any("INSERT INTO destino" in sql and "SET activo = true" not in sql for sql, _ in ejecutadas)
    assert comandos.ejecutar_status.await_count == 1

    # 2. 1 segundo después (< 5s de enfriamiento), un admin anónimo envía /pause: NO debe ser ignorado
    msg_pause = MagicMock()
    msg_pause.migrate_to_chat_id = None
    msg_pause.text = "/pause"
    msg_pause.date = datetime.now(UTC)
    msg_pause.chat.id = -100999
    msg_pause.chat.type = "supergroup"
    msg_pause.chat.is_forum = False
    msg_pause.sender_chat.id = -100999

    await manejadores.manejar_mensaje(msg_pause)
    assert comandos.ejecutar_pause.await_count == 1


@pytest.mark.asyncio
async def test_channel_post_antiguo_se_descarta_tras_reconexion() -> None:
    """Verifica TG-M02: un comando antiguo (> 120s) en un canal se ignora al reconectar."""
    config = ConfiguracionBotTelegram(
        db_name="test",
        db_user="test",
        db_password="secret",
        telegram_bot_token="123456:ABCDEF",
        telegram_comando_max_edad_s=120,
    )
    gestor_base, _ = _crear_gestor_base_falso([])
    bot = MagicMock()
    bot.send_message = AsyncMock()
    comandos = MagicMock()
    comandos.ejecutar_status = AsyncMock(return_value="Estado")

    manejadores = ManejadoresTelegram(bot, config, gestor_base, comandos, "andalucia_mesh_bot")

    post_viejo = MagicMock()
    post_viejo.text = "/status"
    post_viejo.date = datetime.now(UTC) - timedelta(minutes=15)
    post_viejo.chat.id = -100555

    await manejadores.manejar_channel_post(post_viejo)
    assert comandos.ejecutar_status.await_count == 0
    assert bot.send_message.await_count == 0


@pytest.mark.asyncio
async def test_alerta_resumida_agrupada_no_emite_resolucion_suelta() -> None:
    """Verifica TG-A03: una alerta con estado 'agrupado' no encola mensaje RESUELTA posterior."""
    config = ConfiguracionBots(
        db_name="test",
        db_user="test",
        db_password="secret",
    )
    catalogo = GestorCatalogo(MagicMock())
    adaptador = MagicMock()
    adaptador.serializar_contenido = MagicMock(return_value={"text": "test"})

    # Respuesta 1: destinos activos -> 1 destino
    # Respuesta 2: último envío de esa alerta en ese destino -> estado 'agrupado'
    respuestas: list[Any] = [
        [(1, -100123, "supergroup", ["alto"], ["infraestructura"], False)],
        (99, "alto", "abierta", True, "agrupado"),
    ]
    gestor_base, ejecutadas = _crear_gestor_base_falso(respuestas)
    motor = MotorEnvios(config, gestor_base, catalogo, adaptador)

    evento_resuelta = {
        "v": 1,
        "transicion_id": "01JRESUELTA000000000000001",
        "transicion": "resuelta",
        "alerta": {
            "id": "01JALERTAAGRUPADA000000001",
            "regla": "reboot-loop",
            "riesgo": "alto",
            "tipo": "infraestructura",
            "mensaje": "Resuelta",
            "nodo": "!7698895a",
            "nodo_info": {"corto": "AL01", "provincia": "ES-AL"},
            "abierta_en": "2027-01-02T10:00:00Z",
            "actualizada_en": "2027-01-02T10:30:00Z",
            "resuelta_en": "2027-01-02T10:30:00Z",
        },
    }

    async with gestor_base.conexion() as conn:
        await motor.procesar_transicion(evento_resuelta, conn)

    # No se debe haber insertado ninguna fila en envio
    assert not any("INSERT INTO envio" in sql for sql, _ in ejecutadas)


@pytest.mark.asyncio
async def test_settings_formatea_fecha_pasada_sin_prefijo_hoy_y_fecha_baja_real() -> None:
    """Verifica TG-M01: /settings no escribe 'hoy dd/mm' en fechas pasadas y usa baja_en al estar inactivo."""
    config = ConfiguracionBots(
        db_name="test",
        db_user="test",
        db_password="secret",
        tz="Europe/Madrid",
    )
    ayer = datetime.now(UTC) - timedelta(days=3)
    alta = datetime(2026, 10, 8, 10, 0, tzinfo=UTC)

    # Caso 1: Destino activo cuyo último aviso fue hace 3 días
    gestor_activo, _ = _crear_gestor_base_falso(
        [
            (1, True, None, alta, None, None, None, False),
            (12, ayer),
        ]
    )
    cmd_activo = GestorComandos(config, MagicMock(), MagicMock(), gestor_activo)
    txt_activo = await cmd_activo.ejecutar_settings(-100111)
    assert "hoy " not in txt_activo
    assert "Avisos enviados aquí: 12 (último: " in txt_activo

    # Caso 2: Destino dado de baja por fallos en fecha distinta al alta
    baja = datetime(2026, 12, 25, 12, 0, tzinfo=UTC)
    gestor_baja, _ = _crear_gestor_base_falso(
        [
            (1, False, "fallos", alta, baja, None, None, False),
        ]
    )
    cmd_baja = GestorComandos(config, MagicMock(), MagicMock(), gestor_baja)
    txt_baja = await cmd_baja.ejecutar_settings(-100111)
    assert "25/12/2026 (fallos)" in txt_baja


@pytest.mark.asyncio
async def test_cliente_telegram_no_repite_set_commands_si_ya_coinciden() -> None:
    """Verifica TG-M03: configurar_cliente_telegram omite escrituras redundantes si los valores coinciden."""
    config = ConfiguracionBotTelegram(
        db_name="test",
        db_user="test",
        db_password="secret",
        telegram_bot_token="123456:ABCDEF",
    )
    bot = MagicMock()
    bot.get_me = AsyncMock(return_value=MagicMock(username="andalucia_mesh_bot", id=77))
    bot.delete_webhook = AsyncMock()
    bot.get_my_commands = AsyncMock(return_value=[])
    bot.set_my_commands = AsyncMock()

    desc_esperada = (
        f"Avisos de los problemas de la malla de {config.project_name}. "
        f"Añádeme a un grupo o canal. Más información: https://{config.project_domain}/bots"
    )
    desc_corta_esperada = f"Alertas de la malla de {config.project_name}"
    bot.get_my_description = AsyncMock(return_value=MagicMock(description=desc_esperada))
    bot.get_my_short_description = AsyncMock(return_value=MagicMock(short_description=desc_corta_esperada))
    bot.set_my_description = AsyncMock()
    bot.set_my_short_description = AsyncMock()

    usuario = await configurar_cliente_telegram(bot, config)
    assert usuario == "andalucia_mesh_bot"
    # Comandos estaban vacíos -> se publican; descripciones ya coincidían -> NO se llaman set_my_*description
    assert bot.set_my_commands.await_count == 2
    assert bot.set_my_description.await_count == 0
    assert bot.set_my_short_description.await_count == 0
