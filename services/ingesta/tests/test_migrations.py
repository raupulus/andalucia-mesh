"""Pruebas unitarias para el gestor y parser de migraciones SQL (migrations.py)."""

from pathlib import Path

from src.migrations import (
    split_sql_statements,
    compute_sha256,
    MigrationRunner,
)


def test_split_sql_statements_simple() -> None:
    """Verifica la separación de sentencias SQL elementales."""
    sql = "SELECT 1; SELECT 2; SELECT 3;"
    stmts = split_sql_statements(sql)
    assert len(stmts) == 3
    assert stmts == ["SELECT 1", "SELECT 2", "SELECT 3"]


def test_split_sql_statements_with_quotes() -> None:
    """Verifica que los puntos y coma dentro de comillas simples no dividan la sentencia."""
    sql = "INSERT INTO test (val) VALUES ('texto; con punto y coma'); SELECT 'otro;' AS col;"
    stmts = split_sql_statements(sql)
    assert len(stmts) == 2
    assert stmts[0] == "INSERT INTO test (val) VALUES ('texto; con punto y coma')"
    assert stmts[1] == "SELECT 'otro;' AS col"


def test_split_sql_statements_with_dollar_quoting() -> None:
    """Verifica que los bloques de funciones PL/pgSQL ($$ o $tag$) se preserven intactos."""
    sql = """
    CREATE OR REPLACE PROCEDURE test_proc()
    LANGUAGE plpgsql
    AS $$
    BEGIN
        SELECT 1;
        DELETE FROM t WHERE id = 2;
    END;
    $$;

    CREATE TABLE t2 (id int);
    """
    stmts = split_sql_statements(sql)
    assert len(stmts) == 2
    assert "CREATE OR REPLACE PROCEDURE test_proc()" in stmts[0]
    assert "SELECT 1;" in stmts[0]
    assert "DELETE FROM t WHERE id = 2;" in stmts[0]
    assert stmts[1] == "CREATE TABLE t2 (id int)"


def test_compute_sha256() -> None:
    """Comprueba el cálculo de suma de verificación SHA-256."""
    hash1 = compute_sha256("test-content")
    hash2 = compute_sha256("test-content")
    hash3 = compute_sha256("different-content")

    assert hash1 == hash2
    assert hash1 != hash3
    assert len(hash1) == 64


def test_template_rendering() -> None:
    """Verifica la sustitución de variables de entorno en plantillas SQL."""
    raw_sql = "SELECT '{{TZ}}' AS tz WHERE role IN ({{INFRA_ROLES}});"
    runner = MigrationRunner(
        db_pool=None,  # type: ignore
        migrations_dir="/tmp",
        tz="Europe/Madrid",
        infra_roles=["ROUTER", "ROUTER_LATE", "REPEATER"],
    )

    rendered = runner._render_template(raw_sql)
    assert "Europe/Madrid" in rendered
    assert "'ROUTER', 'ROUTER_LATE', 'REPEATER'" in rendered
    assert "{{TZ}}" not in rendered
    assert "{{INFRA_ROLES}}" not in rendered


def test_vistas_api_sql_intervals_median_contract() -> None:
    """Verifica que R__vistas_api.sql parsee limpio y calcule la mediana real en api_node_intervals."""
    sql_path = Path(__file__).resolve().parent.parent / "migrations" / "R__vistas_api.sql"
    raw_sql = sql_path.read_text(encoding="utf-8")
    runner = MigrationRunner(
        db_pool=None,  # type: ignore
        migrations_dir=str(sql_path.parent),
        tz="Europe/Madrid",
        infra_roles=["ROUTER", "ROUTER_LATE", "REPEATER"],
    )
    rendered = runner._render_template(raw_sql)
    stmts = split_sql_statements(rendered)
    assert len(stmts) >= 20

    intervals_stmt = next((s for s in stmts if "CREATE OR REPLACE VIEW api_node_intervals" in s), None)
    assert intervals_stmt is not None
    assert "percentile_cont(0.5)" in intervals_stmt
    assert "p.to_id = '^all'" in intervals_stmt
    assert "count(*) >= 3" in intervals_stmt
