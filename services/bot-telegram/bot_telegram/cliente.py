"""Inicialización del bot aiogram, registro condicional de comandos y descripciones."""

import logging

from aiogram import Bot
from aiogram.types import (
    BotCommand,
    BotCommandScopeAllGroupChats,
    BotCommandScopeAllPrivateChats,
)

from bot_telegram.configuracion import ConfiguracionBotTelegram

logger = logging.getLogger("bot_telegram.cliente")


async def _sincronizar_comandos_ambito(
    bot: Bot,
    comandos_deseados: list[BotCommand],
    scope: BotCommandScopeAllGroupChats | BotCommandScopeAllPrivateChats,
    etiqueta_scope: str,
) -> None:
    """Publica setMyCommands únicamente si la lista actual en Telegram difiere."""
    try:
        actuales = await bot.get_my_commands(scope=scope)
        pares_actuales = [(c.command, c.description) for c in actuales]
        pares_deseados = [(c.command, c.description) for c in comandos_deseados]
        if pares_actuales == pares_deseados:
            return
        await bot.set_my_commands(commands=comandos_deseados, scope=scope)
    except Exception as err:
        logger.warning(
            "No se pudieron sincronizar comandos de Telegram para ámbito '%s' (%s).",
            etiqueta_scope,
            type(err).__name__,
        )


async def configurar_cliente_telegram(bot: Bot, config: ConfiguracionBotTelegram) -> str:
    """Configura webhook, comandos y descripciones en la Bot API al iniciar."""
    # 1. Obtener usuario del bot
    me = await bot.get_me()
    bot_username = me.username or ""
    logger.info("Bot de Telegram autenticado como @%s (id=%d).", bot_username, me.id)

    # 2. Desactivar cualquier webhook previo sin descartar actualizaciones pendientes
    await bot.delete_webhook(drop_pending_updates=False)

    # 3. Comandos para grupos y canales (solo si difieren)
    comandos_grupos = [
        BotCommand(command="status", description="Estado general de la malla"),
        BotCommand(command="battery", description="Batería de los routers [provincia]"),
        BotCommand(command="routers", description="Routers con batería, chutil y tx [provincia]"),
        BotCommand(command="levels", description="Ver o cambiar los riesgos (administradores)"),
        BotCommand(command="types", description="Ver o cambiar los tipos (administradores)"),
        BotCommand(command="pause", description="Silenciar o pausar alertas (administradores)"),
        BotCommand(command="resume", description="Reanudar alertas (administradores)"),
        BotCommand(command="disableexterior", description="Solo nodos de Andalucía (administradores)"),
        BotCommand(command="enableexterior", description="Incluir nodos de fuera de Andalucía (administradores)"),
        BotCommand(command="exterior", description="Estado del filtro exterior (administradores)"),
        BotCommand(command="settings", description="Configuración de este chat"),
        BotCommand(command="help", description="Ayuda y enlace a la web"),
    ]
    await _sincronizar_comandos_ambito(bot, comandos_grupos, BotCommandScopeAllGroupChats(), "all_group_chats")

    # 4. Comandos para chats privados (solo si difieren)
    comandos_privados = [
        BotCommand(command="status", description="Estado general de la malla"),
        BotCommand(command="battery", description="Batería de los routers [provincia]"),
        BotCommand(command="routers", description="Routers con batería, chutil y tx [provincia]"),
        BotCommand(command="help", description="Ayuda y enlace a la web"),
    ]
    await _sincronizar_comandos_ambito(bot, comandos_privados, BotCommandScopeAllPrivateChats(), "all_private_chats")

    # 5. Descripciones del bot (solo si difieren)
    desc = (
        f"Avisos de los problemas de la malla de {config.project_name}. "
        f"Añádeme a un grupo o canal. Más información: https://{config.project_domain}/bots"
    )[:512]
    desc_corta = f"Alertas de la malla de {config.project_name}"[:120]

    try:
        actual_desc = await bot.get_my_description()
        if actual_desc.description != desc:
            await bot.set_my_description(description=desc)
    except Exception as err:
        logger.warning("No se pudo sincronizar la descripción larga del bot (%s).", type(err).__name__)

    try:
        actual_corta = await bot.get_my_short_description()
        if actual_corta.short_description != desc_corta:
            await bot.set_my_short_description(short_description=desc_corta)
    except Exception as err:
        logger.warning("No se pudo sincronizar la descripción corta del bot (%s).", type(err).__name__)

    return bot_username
