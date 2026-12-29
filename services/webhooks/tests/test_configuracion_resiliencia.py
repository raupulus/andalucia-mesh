"""Pruebas de resiliencia de configuración de webhooks ante bind-mounts y filtros."""

import logging
from pathlib import Path

import pytest

from webhooks.configuracion import ConfiguracionWebhooks


def _crear_config(ruta_yaml: Path) -> ConfiguracionWebhooks:
    """Construye una instancia mínima válida de ConfiguracionWebhooks."""
    return ConfiguracionWebhooks(
        db_name="snm_webhooks",
        db_user="snm_webhooks",
        db_password="test_password",
        webhooks_archivo=str(ruta_yaml),
    )


def test_cargar_destinos_tolera_directorio_bind_mount(
    tmp_path: Path,
    caplog: pytest.LogCaptureFixture,
) -> None:
    """Si Docker montó webhooks.yaml como directorio vacío, devuelve [] sin IsADirectoryError."""
    dir_montado = tmp_path / "webhooks.yaml"
    dir_montado.mkdir()

    cfg = _crear_config(dir_montado)
    with caplog.at_level(logging.WARNING):
        destinos = cfg.cargar_destinos()

    assert destinos == []
    assert "es un directorio" in caplog.text


def test_cargar_destinos_avisa_en_riesgo_o_tipo_fuera_catalogo_estandar(
    tmp_path: Path,
    monkeypatch: pytest.MonkeyPatch,
    caplog: pytest.LogCaptureFixture,
) -> None:
    """Un riesgo o tipo válido en sintaxis pero fuera del catálogo estándar emite warning sin abortar."""
    archivo = tmp_path / "webhooks.yaml"
    archivo.write_text(
        "destinos:\n"
        "  - nombre: club-prueba\n"
        "    url: https://alertas.example.org/hook\n"
        "    riesgos: [alto, experimental]\n"
        "    tipos: [cliente]\n",
        encoding="utf-8",
    )
    monkeypatch.setenv("WEBHOOK_CLUB_PRUEBA_SECRETO", "a" * 40)

    cfg = _crear_config(archivo)
    with caplog.at_level(logging.WARNING):
        destinos = cfg.cargar_destinos()

    assert len(destinos) == 1
    assert destinos[0].riesgos == ["alto", "experimental"]
    assert destinos[0].tipos == ["cliente"]
    assert "experimental" in caplog.text
    assert "cliente" in caplog.text
