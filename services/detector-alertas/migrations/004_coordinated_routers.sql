-- ==============================================================================
-- 004_coordinated_routers.sql
-- Lista sincronizada de routers conocidos y gestionados en Andalucía
-- ==============================================================================

CREATE TABLE IF NOT EXISTS coordinated_routers_sync (
    node_id VARCHAR(16) PRIMARY KEY,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
);
