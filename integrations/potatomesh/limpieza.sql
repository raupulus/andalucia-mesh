-- ==============================================================================
-- limpieza.sql (integrations/potatomesh/)
--
-- Purga periódica de datos en PotatoMesh SQLite para mantener bajo el consumo
-- de disco y evitar sobrecarga de DOM/RAM en navegadores cliente:
-- - Posiciones, telemetría, trazas (traceroutes) y saltos: retención de 2 días.
-- - Mensajes de chat: retención de 3 días (y purga fuera de canales oficiales).
-- - Nodos, vecinos, waypoints, actividad de ingesta y destinos: retención de 7 días
--   (alineado con la ventana de 7 días de la API masiva de PotatoMesh y /mapa).
-- Ejecutado cada 6 horas por snm-potato-limpieza.timer en el host.
-- ==============================================================================

PRAGMA foreign_keys = ON;

-- 1. Mensajes del chat con más de 3 días o sin canal oficial reconocido
DELETE FROM messages WHERE rx_time < unixepoch('now', '-3 days');
DELETE FROM messages WHERE channel_name IS NULL OR channel_name = '' OR channel_name NOT IN (
    'SFNarrow', 'Iberia', 'Andalucia', 'Cadiz', 'Huelva', 'Almeria', 'Granada', 'Jaen', 'Sevilla', 'Cordoba', 'Malaga', 'Ceuta', 'Melilla', 'sos'
);

-- 2. Waypoints con más de 7 días o con expiración vencida
DELETE FROM waypoints WHERE rx_time < unixepoch('now', '-7 days') OR (expire IS NOT NULL AND expire > 0 AND expire < unixepoch('now'));

-- 3. Posiciones crudas con más de 2 días (la última coordenada vive en la fila de nodes)
DELETE FROM positions WHERE rx_time < unixepoch('now', '-2 days');

-- 4. Telemetría cruda con más de 2 días (las últimas métricas viven en la fila de nodes)
DELETE FROM telemetry WHERE rx_time < unixepoch('now', '-2 days');

-- 5. Trazas y sus saltos con más de 2 días
DELETE FROM traces WHERE rx_time < unixepoch('now', '-2 days');
DELETE FROM trace_hops WHERE trace_id NOT IN (SELECT id FROM traces);

-- 6. Vecinos con más de 7 días
DELETE FROM neighbors WHERE rx_time < unixepoch('now', '-7 days');

-- 7. Series de actividad de ingestores y destinos (tablas añadidas en PotatoMesh 1.0.0)
DELETE FROM ingestor_activity WHERE at < unixepoch('now', '-7 days');
DELETE FROM destinations WHERE last_heard IS NOT NULL AND last_heard < unixepoch('now', '-7 days');

-- 8. Nodos no oídos en los últimos 7 días
DELETE FROM nodes WHERE last_heard IS NOT NULL AND last_heard < unixepoch('now', '-7 days');

-- Truncar el archivo WAL para liberar espacio sin bloquear lectura continua
PRAGMA wal_checkpoint(TRUNCATE);
