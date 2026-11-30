-- Practica05 - Base de datos compatible con login.php
-- Ejecuta este archivo desde phpMyAdmin o MySQL Workbench.

CREATE DATABASE IF NOT EXISTS db_mecagest
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE db_mecagest;

CREATE TABLE IF NOT EXISTS usuario (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre VARCHAR(100) NOT NULL,
    usuario VARCHAR(50) NOT NULL,
    email VARCHAR(150) NOT NULL,
    password VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    status TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uq_usuario_usuario (usuario),
    UNIQUE KEY uq_usuario_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Migración segura para instalaciones anteriores de la práctica: agrega la
-- columna usuario si la tabla ya existía con el esquema antiguo.
DELIMITER $$
CREATE PROCEDURE agregar_columna_usuario_si_falta()
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'usuario'
          AND COLUMN_NAME = 'usuario'
    ) THEN
        ALTER TABLE usuario ADD COLUMN usuario VARCHAR(50) NULL AFTER nombre;
    END IF;
END$$
DELIMITER ;
CALL agregar_columna_usuario_si_falta();
DROP PROCEDURE agregar_columna_usuario_si_falta;

-- Para las cuentas antiguas, se propone como usuario la parte anterior al @.
UPDATE usuario
SET usuario = SUBSTRING_INDEX(email, '@', 1)
WHERE usuario IS NULL OR usuario = '';

ALTER TABLE usuario MODIFY usuario VARCHAR(50) NOT NULL;

-- Crea el índice único solo si todavía no existe.
DELIMITER $$
CREATE PROCEDURE agregar_indice_usuario_si_falta()
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'usuario'
          AND INDEX_NAME = 'uq_usuario_usuario'
    ) THEN
        ALTER TABLE usuario ADD UNIQUE KEY uq_usuario_usuario (usuario);
    END IF;
END$$
DELIMITER ;
CALL agregar_indice_usuario_si_falta();
DROP PROCEDURE agregar_indice_usuario_si_falta;

-- Cuentas de demostración. Las contraseñas se almacenan con password_hash (bcrypt).
-- Brian: birc070907 | Juan: 12345 | Patricia: 67890
INSERT INTO usuario (nombre, usuario, email, password, status) VALUES
('Brian Ramirez', 'brian', 'brianisael@gmail.com', '$2y$12$IDuFrQ2a2XeXQDK/Dm5hZe1xbTMmkkdHetxmmtGO1lSYV2n98Oc4G', 1),
('Juan Pérez', 'juan.perez', 'j.perez@gmail.com', '$2y$12$9KFVDXUPbO8Oi.OcXiKIs.DqWbAhTsDKqmdq9BghwN6kLLlReuQ3K', 1),
('Patricia Reyes', 'patricia.reyes', 'patty.reyes48@outlook.com', '$2y$12$U4um3g1jRhCTqdt0nxuJ8.TURxFD3P76GPwDgubP9kLzKaA4YtqOO', 1)
ON DUPLICATE KEY UPDATE
    nombre = VALUES(nombre),
    usuario = VALUES(usuario),
    password = VALUES(password),
    status = VALUES(status);

-- Consultar las cuentas creadas.
SELECT id, nombre, usuario, email, status, created_at FROM usuario;
