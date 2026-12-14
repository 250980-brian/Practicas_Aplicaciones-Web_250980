-- Úsalo si ya tienes la BD con los datos del registro por pasos y NO quieres borrar tus datos.
-- Agrega solo las columnas nuevas (horario, redes y facturación).
USE db_mecagest;
ALTER TABLE usuario
    ADD COLUMN horario_desde TIME NULL AFTER codigo_postal,
    ADD COLUMN horario_hasta TIME NULL AFTER horario_desde,
    ADD COLUMN facebook_url VARCHAR(255) NULL AFTER horario_hasta,
    ADD COLUMN linkedin_url VARCHAR(255) NULL AFTER facebook_url,
    ADD COLUMN fact_rfc VARCHAR(13) NULL AFTER linkedin_url,
    ADD COLUMN fact_razon_social VARCHAR(150) NULL AFTER fact_rfc,
    ADD COLUMN fact_regimen VARCHAR(5) NULL AFTER fact_razon_social,
    ADD COLUMN fact_uso_cfdi VARCHAR(5) NULL AFTER fact_regimen,
    ADD COLUMN fact_cp VARCHAR(5) NULL AFTER fact_uso_cfdi,
    ADD COLUMN fact_constancia VARCHAR(80) NULL AFTER fact_cp;
