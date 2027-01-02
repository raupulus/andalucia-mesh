"""Lógica unificada de ejecución y formateo de comandos de consulta y configuración."""

import contextlib
from datetime import UTC, datetime
from typing import Any
from zoneinfo import ZoneInfo

from nucleo.api_portal import ClientePortal
from nucleo.base import GestorBase
from nucleo.catalogo import GestorCatalogo
from nucleo.config import ConfiguracionBots
from nucleo.formato import (
    PROVINCIAS,
    PROVINCIAS_ANDALUCIA,
    formatear_fecha_hora,
    normalizar_codigo_provincia,
    obtener_nombre_provincia,
)

ROLES_ROUTER: frozenset[str] = frozenset({"ROUTER", "ROUTER_LATE", "REPEATER"})

MAPA_PROVINCIAS_ALIAS: dict[str, str] = {
    "almeria": "ES-AL",
    "almería": "ES-AL",
    "es-al": "ES-AL",
    "al": "ES-AL",
    "cadiz": "ES-CA",
    "cádiz": "ES-CA",
    "es-ca": "ES-CA",
    "ca": "ES-CA",
    "cordoba": "ES-CO",
    "córdoba": "ES-CO",
    "es-co": "ES-CO",
    "co": "ES-CO",
    "granada": "ES-GR",
    "es-gr": "ES-GR",
    "gr": "ES-GR",
    "huelva": "ES-H",
    "es-h": "ES-H",
    "es-hu": "ES-H",
    "h": "ES-H",
    "hu": "ES-H",
    "jaen": "ES-J",
    "jaén": "ES-J",
    "es-j": "ES-J",
    "es-ja": "ES-J",
    "j": "ES-J",
    "ja": "ES-J",
    "malaga": "ES-MA",
    "málaga": "ES-MA",
    "es-ma": "ES-MA",
    "ma": "ES-MA",
    "sevilla": "ES-SE",
    "es-se": "ES-SE",
    "se": "ES-SE",
    "fuera": "FUERA",
}


def formatear_decimal(valor: float | int | None) -> str:
    """Formatea números con coma decimal (1 decimal) en español."""
    if valor is None:
        return "—"
    return f"{valor:.1f}".replace(".", ",")


def formatear_voltaje(valor: float | int | None) -> str | None:
    """Formatea tensiones de batería con 2 decimales y descarta centinelas <= 0."""
    if valor is None:
        return None
    try:
        val_f = float(valor)
    except (ValueError, TypeError):
        return None
    if val_f <= 0.0:
        return None
    return f"{val_f:.2f}".replace(".", ",")


def formatear_entero(valor: int | None) -> str:
    """Formatea enteros con punto como separador de miles."""
    if valor is None:
        return "—"
    return f"{valor:,}".replace(",", ".")


def formatear_relativo_reciente(fecha_str: str | None, tz_nombre: str = "Europe/Madrid") -> str:
    """Calcula tiempo relativo legible ('hace 5 min', 'hace 2 h', 'hace 1 d')."""
    if not fecha_str:
        return "hace poco"
    try:
        dt = datetime.fromisoformat(fecha_str.replace("Z", "+00:00"))
    except ValueError:
        return "hace poco"

    ahora = datetime.now(UTC)
    diff = int((ahora - dt).total_seconds())
    if diff < 60:
        return "hace 1 min"
    if diff < 3600:
        return f"hace {diff // 60} min"
    if diff < 86400:
        return f"hace {diff // 3600} h"
    return f"hace {diff // 86400} d"


class GestorComandos:
    """Procesa comandos de bot y genera los textos canónicos según UT-08.7."""

    def __init__(
        self,
        config: ConfiguracionBots,
        cliente_portal: ClientePortal,
        catalogo: GestorCatalogo,
        gestor_base: GestorBase,
    ) -> None:
        """Inicializa el gestor de comandos."""
        self.config = config
        self.cliente_portal = cliente_portal
        self.catalogo = catalogo
        self.gestor_base = gestor_base
        self.tz = ZoneInfo(config.tz)

    def normalizar_provincia(self, entrada: str | None) -> tuple[bool, str | None]:
        """Normaliza el argumento de provincia; retorna (valido, codigo_o_error)."""
        if not entrada or not entrada.strip():
            return True, None
        clave = entrada.strip().lower()
        if clave in MAPA_PROVINCIAS_ALIAS:
            return True, MAPA_PROVINCIAS_ALIAS[clave]
        return False, None

    async def ejecutar_status(self) -> str:
        """Genera el mensaje de estado general de la malla (/status)."""
        resumen = await self.cliente_portal.obtener_resumen()
        if not resumen:
            return "No puedo consultar los datos ahora mismo. Las alertas siguen llegando con normalidad."

        gen_at_str = resumen.get("generated_at")
        hora_txt = "--:--"
        if gen_at_str:
            try:
                dt_gen = datetime.fromisoformat(gen_at_str.replace("Z", "+00:00"))
                hora_txt = formatear_fecha_hora(dt_gen, self.config.tz)
            except ValueError:
                pass

        nodos_24h = formatear_entero(resumen.get("nodes_active_24h"))
        nodos_7d = formatear_entero(resumen.get("nodes_active_7d"))
        routers_24h = formatear_entero(resumen.get("routers_active_24h"))
        gateways = formatear_entero(resumen.get("gateways_publishing"))

        chutil = resumen.get("channel_utilization", {})
        avg_andalucia = formatear_decimal(chutil.get("andalucia_avg"))

        lineas: list[str] = [
            f"📡 Estado de la malla · {hora_txt}",
            f"Nodos activos: {nodos_24h} en 24 h · {nodos_7d} en 7 días",
            f"Routers activos (24 h): {routers_24h}",
            f"Gateways publicando: {gateways}",
            f"Carga media del canal en Andalucía: {avg_andalucia} %",
        ]

        # Provincias de mayor a menor carga con cortes dinámicos del portal
        provincias_raw = chutil.get("provinces", [])
        th_raw = chutil.get("thresholds")
        umbrales_chutil: dict[str, Any] = th_raw if isinstance(th_raw, dict) else {}
        try:
            corte_bajo = float(umbrales_chutil.get("chutil_low_pct", 20.0))
            corte_alto = float(umbrales_chutil.get("chutil_high_pct", 40.0))
        except (TypeError, ValueError):
            corte_bajo, corte_alto = 20.0, 40.0

        prov_items: list[tuple[str, float | None, str | None]] = []
        for p in provincias_raw:
            c = normalizar_codigo_provincia(p.get("code"))
            val = p.get("avg")
            lvl = p.get("level")
            if c:
                prov_items.append((c, val, str(lvl).strip().lower() if isinstance(lvl, str) else None))

        # Ordenar por carga decreciente (None al final)
        prov_items.sort(key=lambda x: (x[1] is None, -(x[1] or 0.0)))
        trozos_prov: list[str] = []
        for c, val, lvl in prov_items:
            nom = PROVINCIAS.get(c, c)
            if val is None or lvl in ("none", "nodata"):
                trozos_prov.append(f"⚪ {nom} sin datos")
            elif lvl == "green" or (lvl not in ("orange", "red") and val <= corte_bajo):
                trozos_prov.append(f"🟢 {nom} {formatear_decimal(val)} %")
            elif lvl == "orange" or (lvl != "red" and val < corte_alto):
                trozos_prov.append(f"🟠 {nom} {formatear_decimal(val)} %")
            else:
                trozos_prov.append(f"🔴 {nom} {formatear_decimal(val)} %")

        if trozos_prov:
            lineas.append(" · ".join(trozos_prov))

        # Alertas abiertas
        alertas = resumen.get("alerts_open", {})
        por_riesgo = alertas.get("by_risk", {})
        trozos_riesgo: list[str] = []
        # De mayor a menor según el catálogo
        for r_id in reversed(self.catalogo.todos_los_riesgos()):
            cant = por_riesgo.get(r_id, 0)
            if cant > 0:
                trozos_riesgo.append(f"{cant} {r_id}")
        if not trozos_riesgo:
            trozos_riesgo = ["0 abiertas"]

        lineas.append(f"Alertas abiertas: {' · '.join(trozos_riesgo)}")

        por_tipo = alertas.get("by_type", {})
        infra = por_tipo.get("infraestructura", 0)
        cli = por_tipo.get("clientes", 0)
        lineas.append(f"Infraestructura {infra} · Clientes {cli}")
        lineas.append(f"https://{self.config.project_domain}")

        if resumen.get("stale"):
            lineas.append(f"(datos de las {hora_txt}; el portal no ha podido actualizarlos)")

        return "\n".join(lineas)

    @staticmethod
    def _extraer_bateria_router(it: dict[str, Any]) -> dict[str, Any]:
        """Normaliza los campos de batería admitiendo tanto formato anidado como plano (/api/v1/routers)."""
        bat_raw = it.get("battery")
        if isinstance(bat_raw, dict):
            lvl = bat_raw.get("level")
            powered = bool(bat_raw.get("powered", False))
            with contextlib.suppress(ValueError, TypeError):
                if lvl is not None and float(lvl) > 100.0:
                    powered = True
                    lvl = None
            return {
                "level": None if powered else lvl,
                "voltage": bat_raw.get("voltage"),
                "powered": powered,
                "at": bat_raw.get("at"),
            }

        lvl_plano = it.get("battery_level")
        powered_plano = bool(it.get("powered", False))
        with contextlib.suppress(ValueError, TypeError):
            if lvl_plano is not None and float(lvl_plano) > 100.0:
                powered_plano = True
                lvl_plano = None

        return {
            "level": None if powered_plano else lvl_plano,
            "voltage": it.get("voltage"),
            "powered": powered_plano,
            "at": it.get("battery_at"),
        }

    @staticmethod
    def _etiqueta_router(it: dict[str, Any]) -> str:
        """Devuelve la etiqueta visible combinando nombre corto e identificador ('CORTO (!id)')."""
        nodo_id = str(it.get("id") or "").strip()
        corto_raw = it.get("short") if it.get("short") is not None else it.get("short_name")
        corto = str(corto_raw).strip() if corto_raw is not None else ""
        if corto and nodo_id and corto.lower() != nodo_id.lower():
            return f"{corto} ({nodo_id})"
        return corto or nodo_id or "—"

    @staticmethod
    def _clave_nombre_router(it: dict[str, Any]) -> str:
        """Clave de ordenación alfabética por nombre corto o identificador."""
        corto_raw = it.get("short") if it.get("short") is not None else it.get("short_name")
        corto = str(corto_raw).strip() if corto_raw is not None else ""
        return (corto or str(it.get("id") or "")).lower()

    @staticmethod
    def _umbrales_bateria_routers(datos: dict[str, Any]) -> tuple[float, float]:
        """Extrae (battery_critical_pct, battery_warning_pct) dinámicos o valores calibrados (40/60)."""
        th = datos.get("thresholds")
        if isinstance(th, dict):
            try:
                crit = float(th.get("battery_critical_pct", 40.0))
                warn = float(th.get("battery_warning_pct", 60.0))
                return (crit, warn)
            except (ValueError, TypeError):
                pass
        return (40.0, 60.0)

    async def ejecutar_battery(self, provincia_arg: str | None = None) -> str:
        """Genera el mensaje de estado de batería de routers agrupados por provincia (/battery)."""
        valido, cod_prov = self.normalizar_provincia(provincia_arg)
        if not valido:
            return "Provincia no reconocida. Usa el nombre o el código: Almería (ES-AL), Cádiz (ES-CA), …"

        if cod_prov == "FUERA":
            return "Solo se muestran routers ubicados en Andalucía: Almería, Cádiz, Córdoba, Granada, Huelva, Jaén, Málaga y Sevilla."

        datos = await self.cliente_portal.obtener_routers(cod_prov)
        if not datos:
            return "No puedo consultar los datos ahora mismo. Las alertas siguen llegando con normalidad."

        umbral_crit, umbral_bajo = self._umbrales_bateria_routers(datos)

        items = [
            i
            for i in datos.get("items", [])
            if (not i.get("role") or str(i.get("role")).upper() in ROLES_ROUTER)
            and (normalizar_codigo_provincia(i.get("province")) or "") in PROVINCIAS_ANDALUCIA
        ]
        if not items:
            if cod_prov:
                p_nom = obtener_nombre_provincia(cod_prov) or cod_prov
                return f"No hay routers vistos en los últimos 7 días en {p_nom}."
            return "No hay routers vistos en los últimos 7 días en Andalucía."

        total_routers = len(items)

        # Contar estados para el resumen global
        criticos = 0
        bajos = 0
        normales = 0
        alimentados = 0
        sin_datos = 0

        for it in items:
            bat = self._extraer_bateria_router(it)
            if bat.get("powered"):
                alimentados += 1
            elif bat.get("level") is not None:
                try:
                    lvl = int(round(float(bat["level"])))
                except (ValueError, TypeError):
                    lvl = 0
                if lvl < umbral_crit:
                    criticos += 1
                elif lvl < umbral_bajo:
                    bajos += 1
                else:
                    normales += 1
            else:
                sin_datos += 1

        if cod_prov:
            p_nom = obtener_nombre_provincia(cod_prov) or cod_prov
            titulo = f"🔋 Batería de routers · {p_nom} ({total_routers} activos)"
        else:
            titulo = f"🔋 Batería de routers · Andalucía ({total_routers} activos)"

        trozos_resumen: list[str] = []
        if criticos:
            trozos_resumen.append(f"🔴 {criticos} {'crítico' if criticos == 1 else 'críticos'}")
        if bajos:
            trozos_resumen.append(f"🟠 {bajos} {'bajo' if bajos == 1 else 'bajos'}")
        if normales:
            trozos_resumen.append(f"🟢 {normales} {'normal' if normales == 1 else 'normales'}")
        if alimentados:
            trozos_resumen.append(f"🔌 {alimentados} {'alimentado' if alimentados == 1 else 'alimentados'}")
        if sin_datos:
            trozos_resumen.append(f"⚪ {sin_datos} sin datos")

        lineas: list[str] = [titulo]
        if trozos_resumen:
            lineas.append(" · ".join(trozos_resumen))

        # Agrupar por provincia normalizada
        por_provincia: dict[str, list[dict[str, Any]]] = {}
        for it in items:
            p = normalizar_codigo_provincia(it.get("province")) or ""
            por_provincia.setdefault(p, []).append(it)

        # Ordenar provincias alfabéticamente por su nombre visible
        provincias_ordenadas = sorted(
            por_provincia.keys(),
            key=lambda c: obtener_nombre_provincia(c) or c,
        )

        def clave_orden_bateria(nodo: dict[str, Any]) -> tuple[int, int, str]:
            bat = self._extraer_bateria_router(nodo)
            nom = self._clave_nombre_router(nodo)
            if bat.get("powered"):
                return (1, 0, nom)
            if bat.get("level") is not None:
                try:
                    lvl_val = int(round(float(bat["level"])))
                except (ValueError, TypeError):
                    lvl_val = 0
                return (0, lvl_val, nom)
            return (2, 0, nom)

        for p_cod in provincias_ordenadas:
            p_nom = obtener_nombre_provincia(p_cod) or p_cod
            grupo = por_provincia[p_cod]
            grupo.sort(key=clave_orden_bateria)

            lineas.append("")
            lineas.append(f"📍 {p_nom} ({len(grupo)})")

            for it in grupo:
                etiqueta = self._etiqueta_router(it)
                bat = self._extraer_bateria_router(it)
                powered = bool(bat.get("powered", False))
                nivel_raw = bat.get("level")
                voltaje_txt = formatear_voltaje(bat.get("voltage"))
                at_str = bat.get("at") or it.get("last_seen")
                relativo = formatear_relativo_reciente(at_str, self.config.tz)

                if powered:
                    txt_v_red = f" ({voltaje_txt} V)" if voltaje_txt else ""
                    lineas.append(f"• 🔌 {etiqueta} · Alimentado{txt_v_red} · {relativo}")
                elif nivel_raw is not None:
                    try:
                        nivel = int(round(float(nivel_raw)))
                    except (ValueError, TypeError):
                        nivel = 0
                    if nivel < umbral_crit:
                        icono = "🔴"
                    elif nivel < umbral_bajo:
                        icono = "🟠"
                    else:
                        icono = "🟢"

                    txt_v = f" ({voltaje_txt} V)" if voltaje_txt else ""
                    lineas.append(f"• {icono} {etiqueta} · {nivel} %{txt_v} · {relativo}")
                else:
                    lineas.append(f"• ⚪ {etiqueta} · Sin telemetría · {relativo}")

        return "\n".join(lineas)

    async def ejecutar_routers(self, provincia_arg: str | None = None) -> str:
        """Genera el mensaje de estado detallado de routers (/routers)."""
        valido, cod_prov = self.normalizar_provincia(provincia_arg)
        if not valido:
            return "Provincia no reconocida. Usa el nombre o el código: Almería (ES-AL), Cádiz (ES-CA), …"

        if cod_prov == "FUERA":
            return "Solo se muestran routers ubicados en Andalucía: Almería, Cádiz, Córdoba, Granada, Huelva, Jaén, Málaga y Sevilla."

        datos = await self.cliente_portal.obtener_routers(cod_prov)
        if not datos:
            return "No puedo consultar los datos ahora mismo. Las alertas siguen llegando con normalidad."

        umbral_crit, umbral_bajo = self._umbrales_bateria_routers(datos)

        items = [
            i
            for i in datos.get("items", [])
            if (not i.get("role") or str(i.get("role")).upper() in ROLES_ROUTER)
            and (normalizar_codigo_provincia(i.get("province")) or "") in PROVINCIAS_ANDALUCIA
        ]
        if not items:
            if cod_prov:
                p_nom = obtener_nombre_provincia(cod_prov) or cod_prov
                return f"No hay routers vistos en los últimos 7 días en {p_nom}."
            return "No hay routers vistos en los últimos 7 días en Andalucía."

        total_routers = len(items)
        if cod_prov:
            p_nom = obtener_nombre_provincia(cod_prov) or cod_prov
            titulo = f"📶 Routers · {p_nom} ({total_routers} activos en 7d)"
        else:
            titulo = f"📶 Routers de la red · Andalucía ({total_routers} activos en 7d)"

        lineas: list[str] = [titulo]

        # Agrupar por provincia normalizada en orden alfabético
        por_provincia: dict[str, list[dict[str, Any]]] = {}
        for it in items:
            p = normalizar_codigo_provincia(it.get("province")) or ""
            por_provincia.setdefault(p, []).append(it)

        # Ordenar provincias alfabéticamente por su nombre visible
        provincias_ordenadas = sorted(
            por_provincia.keys(),
            key=lambda c: obtener_nombre_provincia(c) or c,
        )

        for p_cod in provincias_ordenadas:
            p_nom = obtener_nombre_provincia(p_cod) or p_cod
            grupo = por_provincia[p_cod]
            # Ordenar por nombre corto o id
            grupo.sort(key=self._clave_nombre_router)

            lineas.append("")
            lineas.append(f"📍 {p_nom} ({len(grupo)})")

            for it in grupo:
                etiqueta = self._etiqueta_router(it)
                bat = self._extraer_bateria_router(it)
                if bat.get("powered"):
                    bat_txt = "🔌 Red"
                elif bat.get("level") is not None:
                    try:
                        lvl = int(round(float(bat["level"])))
                    except (ValueError, TypeError):
                        lvl = 0
                    icono_bat = "🔴" if lvl < umbral_crit else ("🟠" if lvl < umbral_bajo else "🔋")
                    bat_txt = f"{icono_bat} {lvl} %"
                else:
                    bat_txt = "⚪ bat —"

                ch = it.get("chutil") if it.get("chutil") is not None else it.get("channel_utilization")
                tx = it.get("tx") if it.get("tx") is not None else it.get("air_util_tx")
                ch_txt = f"📡 ch {formatear_decimal(ch)} %" if ch is not None else "📡 ch —"
                tx_txt = f"⬆️ tx {formatear_decimal(tx)} %" if tx is not None else "⬆️ tx —"
                rel = formatear_relativo_reciente(it.get("last_seen"), self.config.tz)

                lineas.append(f"• {etiqueta} · {bat_txt} · {ch_txt} · {tx_txt} · {rel}")

        return "\n".join(lineas)

    async def ejecutar_levels(
        self,
        plataforma_id: int,
        es_admin: bool,
        argumentos: list[str],
    ) -> str:
        """Consulta o actualiza los filtros de riesgo del chat (/levels)."""
        if not argumentos:
            # Consulta
            async with self.gestor_base.conexion() as conn, conn.cursor() as cur:
                await cur.execute(
                    "SELECT riesgos FROM destino WHERE plataforma_id = %s",
                    (plataforma_id,),
                )
                fila = await cur.fetchone()
            if not fila:
                return "Este chat no recibe alertas."
            riesgos = fila[0]
            if not riesgos:
                defecto_txt = ", ".join(self.config.lista_riesgos_defecto)
                activos_txt = f"{defecto_txt} (por defecto)"
            else:
                activos_txt = ", ".join(riesgos)

            return (
                f"Riesgos activos en este chat: {activos_txt}.\n\n"
                "Niveles disponibles:\n"
                "• alto: Fallo activo o daño directo a la malla.\n"
                "• medio: Anomalías y degradación importante.\n"
                "• bajo: Avisos informativos y preventivos.\n"
                "• todos: Activa todos los niveles de riesgo.\n\n"
                "Para cambiarlos: /levels <niveles>\n"
                "Ejemplos:\n"
                "  /levels alto\n"
                "  /levels medio alto\n"
                "  /levels todos"
            )

        # Modificación: requiere administrador
        if not es_admin:
            return "Solo los administradores pueden cambiar los filtros."

        # Evaluar 'todos'
        if any(a.lower() == "todos" for a in argumentos):
            nuevos = self.catalogo.todos_los_riesgos()
        else:
            valido, normalizados = self.catalogo.validar_riesgos(argumentos)
            if not valido:
                posibles = ", ".join(self.catalogo.todos_los_riesgos())
                invalido = normalizados[0] if normalizados else "desconocido"
                return f"Valor no válido: «{invalido}». Riesgos posibles: {posibles} (o todos)."
            nuevos = normalizados

        # Si coincide exactamente con el valor por defecto, guardar NULL
        if sorted(nuevos) == sorted(self.config.lista_riesgos_defecto):
            valor_guardar: list[str] | None = None
        else:
            valor_guardar = nuevos

        async with self.gestor_base.conexion() as conn, conn.transaction(), conn.cursor() as cur:
            await cur.execute(
                """
                        UPDATE destino
                        SET riesgos = %s, actualizado_en = now()
                        WHERE plataforma_id = %s
                        """,
                (valor_guardar, plataforma_id),
            )

        return f"Riesgos activos en este chat: {', '.join(nuevos)}."

    async def ejecutar_types(
        self,
        plataforma_id: int,
        es_admin: bool,
        argumentos: list[str],
    ) -> str:
        """Consulta o actualiza los filtros de tipo del chat (/types)."""
        if not argumentos:
            # Consulta
            async with self.gestor_base.conexion() as conn, conn.cursor() as cur:
                await cur.execute(
                    "SELECT tipos FROM destino WHERE plataforma_id = %s",
                    (plataforma_id,),
                )
                fila = await cur.fetchone()
            if not fila:
                return "Este chat no recibe alertas."
            tipos = fila[0]
            if not tipos:
                defecto_txt = ", ".join(self.config.lista_tipos_defecto)
                activos_txt = f"{defecto_txt} (por defecto)"
            else:
                activos_txt = ", ".join(tipos)

            return (
                f"Tipos activos en este chat: {activos_txt}.\n\n"
                "Tipos disponibles:\n"
                "• infraestructura: Routers, repetidores, gateways y degradación de red.\n"
                "• clientes: Problemas de nodos personales de usuario (batería, etc.).\n"
                "• todos: Activa todos los tipos.\n\n"
                "Para cambiarlos: /types <tipos>\n"
                "Ejemplos:\n"
                "  /types infraestructura\n"
                "  /types clientes\n"
                "  /types todos"
            )

        # Modificación: requiere administrador
        if not es_admin:
            return "Solo los administradores pueden cambiar los filtros."

        if any(a.lower() == "todos" for a in argumentos):
            nuevos = self.catalogo.todos_los_tipos()
        else:
            valido, normalizados = self.catalogo.validar_tipos(argumentos)
            if not valido:
                posibles = ", ".join(self.catalogo.todos_los_tipos())
                invalido = normalizados[0] if normalizados else "desconocido"
                return f"Valor no válido: «{invalido}». Tipos posibles: {posibles} (o todos)."
            nuevos = normalizados

        valor_guardar = None if sorted(nuevos) == sorted(self.config.lista_tipos_defecto) else nuevos

        async with self.gestor_base.conexion() as conn, conn.transaction(), conn.cursor() as cur:
            await cur.execute(
                """
                        UPDATE destino
                        SET tipos = %s, actualizado_en = now()
                        WHERE plataforma_id = %s
                        """,
                (valor_guardar, plataforma_id),
            )

        return f"Tipos activos en este chat: {', '.join(nuevos)}."

    async def ejecutar_pause(self, plataforma_id: int, es_admin: bool) -> str:
        """Pausa temporalmente el envío de alertas en el chat (/pause o /silenciar)."""
        if not es_admin:
            return "Solo los administradores pueden pausar o reactivar las alertas."

        async with self.gestor_base.conexion() as conn, conn.transaction(), conn.cursor() as cur:
            await cur.execute(
                """
                UPDATE destino
                SET activo = false, motivo_baja = 'pausado_usuario', baja_en = now(), actualizado_en = now()
                WHERE plataforma_id = %s AND activo = true
                RETURNING id
                """,
                (plataforma_id,),
            )
            fila = await cur.fetchone()
            if not fila:
                return "Las alertas ya están silenciadas o este chat no recibe alertas. Usa /resume para reactivarlas."

            dest_id = fila[0]
            await cur.execute(
                """
                UPDATE envio
                SET estado = 'caducado', ultimo_error = 'Pausado por usuario con /pause'
                WHERE destino_id = %s AND estado = 'pendiente'
                """,
                (dest_id,),
            )

        return (
            "⏸️ Alertas silenciadas en este chat.\n"
            "No se enviará ningún aviso hasta que un administrador las reanude con /resume (o /activar)."
        )

    async def ejecutar_resume(self, plataforma_id: int, es_admin: bool) -> str:
        """Reanuda el envío de alertas en el chat (/resume o /activar)."""
        if not es_admin:
            return "Solo los administradores pueden pausar o reactivar las alertas."

        async with self.gestor_base.conexion() as conn, conn.transaction(), conn.cursor() as cur:
            await cur.execute(
                """
                UPDATE destino
                SET activo = true, motivo_baja = NULL, baja_en = NULL, fallando_desde = NULL, actualizado_en = now()
                WHERE plataforma_id = %s
                RETURNING id, riesgos, tipos
                """,
                (plataforma_id,),
            )
            fila = await cur.fetchone()
            if not fila:
                return "Este chat no está registrado. Si el bot acaba de entrar, escribe /status para activarlo."

            _dest_id, riesgos, tipos = fila
            riesgos_txt = (
                ", ".join(riesgos) if riesgos else f"{', '.join(self.config.lista_riesgos_defecto)} (por defecto)"
            )
            tipos_txt = (
                ", ".join(tipos) if tipos else f"{', '.join(self.config.lista_tipos_defecto)} (por defecto)"
            )

        return (
            "▶️ Alertas reanudadas en este chat.\n"
            f"Filtros activos: Riesgos: {riesgos_txt} · Tipos: {tipos_txt}.\n"
            "Usa /settings para ver la configuración o /pause para pausarlas de nuevo."
        )

    async def ejecutar_enable_exterior(self, plataforma_id: int, es_admin: bool) -> str:
        """Activa la recepción de alertas de nodos de fuera de Andalucía (/enableExterior)."""
        if not es_admin:
            return "Solo los administradores pueden cambiar los filtros."

        async with self.gestor_base.conexion() as conn, conn.transaction(), conn.cursor() as cur:
            await cur.execute(
                """
                UPDATE destino
                SET incluir_exterior = true, actualizado_en = now()
                WHERE plataforma_id = %s
                RETURNING id
                """,
                (plataforma_id,),
            )
            fila = await cur.fetchone()
            if not fila:
                return "Este chat no recibe alertas."

        return (
            "🌍 Nodos de fuera de Andalucía: ✅ ACTIVADOS en este chat.\n"
            "Se enviarán alertas tanto de nodos de Andalucía como de fuera de la comunidad."
        )

    async def ejecutar_disable_exterior(self, plataforma_id: int, es_admin: bool) -> str:
        """Desactiva la recepción de alertas de nodos de fuera de Andalucía (/disableExterior)."""
        if not es_admin:
            return "Solo los administradores pueden cambiar los filtros."

        async with self.gestor_base.conexion() as conn, conn.transaction(), conn.cursor() as cur:
            await cur.execute(
                """
                UPDATE destino
                SET incluir_exterior = false, actualizado_en = now()
                WHERE plataforma_id = %s
                RETURNING id
                """,
                (plataforma_id,),
            )
            fila = await cur.fetchone()
            if not fila:
                return "Este chat no recibe alertas."

        return (
            "🌍 Nodos de fuera de Andalucía: ❌ DESACTIVADOS en este chat.\n"
            "Solo se enviarán alertas de nodos ubicados en Andalucía."
        )

    async def ejecutar_exterior(self, plataforma_id: int, es_admin: bool, opcion: str | None = None) -> str:
        """Consulta o cambia el filtro de nodos de fuera de Andalucía (/exterior [on|off])."""
        if opcion:
            opc = opcion.strip().lower()
            if opc in ("on", "si", "sí", "activar", "enable", "permitir", "true", "1"):
                return await self.ejecutar_enable_exterior(plataforma_id, es_admin)
            elif opc in ("off", "no", "desactivar", "disable", "bloquear", "false", "0"):
                return await self.ejecutar_disable_exterior(plataforma_id, es_admin)
            else:
                return "Opción no válida. Usa /disableExterior para solo Andalucía o /enableExterior para incluir nodos de fuera."

        # Sin argumentos: consultar estado actual
        async with self.gestor_base.conexion() as conn, conn.cursor() as cur:
            await cur.execute("SELECT incluir_exterior FROM destino WHERE plataforma_id = %s", (plataforma_id,))
            dest = await cur.fetchone()
            if not dest:
                return "Este chat no recibe alertas."
            incluir_exterior = dest[0]

        if incluir_exterior is not None:
            estado_txt = "✅ Activados (se reciben avisos de fuera)" if incluir_exterior else "❌ Desactivados (solo Andalucía)"
        else:
            def_txt = "✅ Activados (por defecto)" if self.config.bot_exterior_defecto else "❌ Desactivados: solo Andalucía (por defecto)"
            estado_txt = def_txt

        return (
            f"🌍 Filtro de nodos de fuera de Andalucía en este chat:\n"
            f"Estado: {estado_txt}\n\n"
            "Comandos para administradores:\n"
            "• /disableExterior — solo recibir alertas de Andalucía\n"
            "• /enableExterior — recibir también alertas de fuera de Andalucía"
        )

    async def ejecutar_settings(self, plataforma_id: int) -> str:
        """Devuelve la configuración y estadísticas del chat (/settings)."""
        async with self.gestor_base.conexion() as conn, conn.cursor() as cur:
            await cur.execute(
                """
                    SELECT id, activo, motivo_baja, alta_en, baja_en, riesgos, tipos, incluir_exterior
                    FROM destino
                    WHERE plataforma_id = %s
                    """,
                (plataforma_id,),
            )
            dest = await cur.fetchone()

            if not dest:
                return "Este chat no recibe alertas."

            dest_id, activo, motivo_baja, alta_en, baja_en, riesgos, tipos, incluir_exterior = dest

            if not activo:
                if motivo_baja == "pausado_usuario":
                    return (
                        "⚙️ Configuración de este chat\n"
                        "Estado: ⏸️ Silenciado / Pausado por un administrador.\n\n"
                        "Para volver a recibir alertas de la red, usa /resume (o /activar)."
                    )
                fecha_baja_ref = baja_en or alta_en
                baja_txt = fecha_baja_ref.astimezone(self.tz).strftime("%d/%m/%Y") if fecha_baja_ref else "desconocido"
                motivo = motivo_baja or "desactivado"
                return (
                    f"Este chat no recibe alertas desde el {baja_txt} ({motivo}). "
                    "Para reactivarlo, quita el bot y vuelve a añadirlo."
                )

            # Consultar avisos enviados
            await cur.execute(
                """
                    SELECT count(*), max(enviado_en)
                    FROM envio
                    WHERE destino_id = %s AND estado = 'enviado'
                    """,
                (dest_id,),
            )
            stats = await cur.fetchone()
            total_enviados = stats[0] if stats else 0
            ultimo_enviado_at = stats[1] if stats else None

        riesgos_txt = (
            ", ".join(riesgos) if riesgos else f"{', '.join(self.config.lista_riesgos_defecto)} (por defecto)"
        )
        tipos_txt = (
            ", ".join(tipos) if tipos else f"{', '.join(self.config.lista_tipos_defecto)} (por defecto)"
        )
        if incluir_exterior is not None:
            exterior_txt = "✅ Permitidos (Andalucía y exterior)" if incluir_exterior else "❌ Solo Andalucía"
        else:
            def_ext = "✅ Permitidos (por defecto)" if self.config.bot_exterior_defecto else "❌ Solo Andalucía (por defecto)"
            exterior_txt = def_ext

        alta_txt = alta_en.astimezone(self.tz).strftime("%d/%m/%Y") if alta_en else "desconocida"

        if ultimo_enviado_at:
            ult_local = ultimo_enviado_at.astimezone(self.tz)
            es_hoy = ult_local.date() == datetime.now(self.tz).date()
            hora_fmt = formatear_fecha_hora(ultimo_enviado_at, self.config.tz)
            ult_txt = f"hoy {hora_fmt}" if es_hoy else hora_fmt
        else:
            ult_txt = "ninguno todavía"

        return (
            "⚙️ Configuración de este chat\n"
            f"Riesgos: {riesgos_txt} (opciones: bajo, medio, alto, todos)\n"
            f"Tipos: {tipos_txt} (opciones: infraestructura, clientes, todos)\n"
            f"Nodos exterior: {exterior_txt}\n"
            "Estado: ✅ Activo (recibiendo alertas)\n"
            f"Activo desde el {alta_txt}\n"
            f"Avisos enviados aquí: {total_enviados} (último: {ult_txt})\n\n"
            "Comandos de control:\n"
            "• /levels — ver u opciones de riesgo\n"
            "• /types — ver u opciones de tipo\n"
            "• /disableExterior — silenciar nodos de fuera de Andalucía\n"
            "• /enableExterior — permitir nodos de fuera de Andalucía\n"
            "• /pause — silenciar/pausar alertas de la malla\n"
            "• /resume — reanudar alertas de la malla"
        )

    def ejecutar_help(self) -> str:
        """Devuelve el texto de ayuda general (/help)."""
        riesgos_txt = ", ".join(self.catalogo.todos_los_riesgos())
        tipos_txt = ", ".join(self.catalogo.todos_los_tipos())
        return (
            f"Bot de alertas de {self.config.project_name}\n"
            "/status — estado general de la malla\n"
            "/battery [provincia] — batería de los routers\n"
            "/routers [provincia] — routers con batería, chutil y tx\n"
            "/levels [riesgos] — ver o cambiar niveles (bajo, medio, alto, todos)\n"
            "/types [tipos] — ver o cambiar tipos (infraestructura, clientes, todos)\n"
            "/disableExterior — solo alertas de Andalucía (administradores)\n"
            "/enableExterior — incluir nodos de fuera de Andalucía (administradores)\n"
            "/pause — silenciar o pausar las alertas (administradores)\n"
            "/resume — reanudar las alertas (administradores)\n"
            "/settings — configuración y estado de este chat\n"
            f"Riesgos: {riesgos_txt} · Tipos: {tipos_txt}\n"
            f"Más información: https://{self.config.project_domain}/bots"
        )

    @staticmethod
    def partir_en_mensajes(
        texto: str,
        max_caracteres: int = 4000,
        comando_sugerido: str = "routers",
    ) -> list[str]:
        """Trocea respuestas largas por líneas respetando un máximo de 3 mensajes."""
        if len(texto) <= max_caracteres:
            return [texto]

        lineas = texto.splitlines()
        mensajes: list[str] = []
        actual: list[str] = []
        longitud_actual = 0
        routers_omitidos = 0
        cmd_limpio = comando_sugerido.lstrip("/") or "routers"

        for idx, linea in enumerate(lineas):
            linea_len = len(linea) + 1  # considerando el salto de línea
            if longitud_actual + linea_len > max_caracteres:
                if len(mensajes) < 2:
                    mensajes.append("\n".join(actual))
                    actual = [linea]
                    longitud_actual = linea_len
                else:
                    # En el tercer mensaje, acumular hasta donde quepa y truncar
                    aviso_reserva = f"… y 999 routers más. Usa /{cmd_limpio} <provincia>."
                    if longitud_actual + linea_len + len(aviso_reserva) + 2 <= max_caracteres:
                        actual.append(linea)
                        longitud_actual += linea_len
                    else:
                        restantes = lineas[idx:]
                        conteo_vinetas = sum(1 for ln in restantes if ln.lstrip().startswith("•"))
                        routers_omitidos = conteo_vinetas if conteo_vinetas > 0 else sum(1 for ln in restantes if ln.strip())
                        break
            else:
                actual.append(linea)
                longitud_actual += linea_len

        if routers_omitidos > 0:
            actual.append(f"… y {routers_omitidos} routers más. Usa /{cmd_limpio} <provincia>.")

        if actual:
            mensajes.append("\n".join(actual))

        return mensajes[:3]
