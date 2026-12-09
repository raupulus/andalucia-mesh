-- ==============================================================================
-- V004__fix_maintenance_job_owner.sql
-- Recrea la tarea limpiar_registros bajo el rol propietario de la BD (snm_ingest)
-- para cumplir la restricción de seguridad de TimescaleDB >= 2.32.2 y refrescar
-- la caché en memoria del scheduler.
-- ==============================================================================

DO $$
DECLARE
    rec RECORD;
BEGIN
    FOR rec IN
        SELECT job_id FROM timescaledb_information.jobs WHERE proc_name = 'limpiar_registros'
    LOOP
        PERFORM delete_job(rec.job_id);
    END LOOP;

    PERFORM add_job(
        'limpiar_registros',
        INTERVAL '1 day',
        job_name => 'limpiar_registros_inactivos'
    );
END;
$$;
