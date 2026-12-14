-- Úsalo SOLO si ya importaste practica06.sql antes y NO quieres borrar tus datos.
-- (Si vuelves a importar practica06.sql completo, no necesitas este archivo.)
USE db_mecagest;
ALTER TABLE usuario
    ADD COLUMN titulo_cortesia VARCHAR(10) NULL AFTER telefono,
    ADD COLUMN ap_paterno VARCHAR(60) NULL AFTER titulo_cortesia,
    ADD COLUMN ap_materno VARCHAR(60) NULL AFTER ap_paterno,
    ADD COLUMN genero ENUM('F', 'M', 'X') NULL AFTER ap_materno,
    ADD COLUMN fecha_nacimiento DATE NULL AFTER genero,
    ADD COLUMN direccion VARCHAR(150) NULL AFTER fecha_nacimiento,
    ADD COLUMN pais VARCHAR(60) NULL AFTER direccion,
    ADD COLUMN estado_entidad VARCHAR(60) NULL AFTER pais,
    ADD COLUMN ciudad VARCHAR(80) NULL AFTER estado_entidad,
    ADD COLUMN codigo_postal VARCHAR(10) NULL AFTER ciudad;
