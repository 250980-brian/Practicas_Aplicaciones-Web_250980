-- Practica06 - Base de datos db_mecagest
-- Ejecuta este archivo desde phpMyAdmin, MySQL Workbench o CLI.

CREATE DATABASE IF NOT EXISTS db_mecagest
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE db_mecagest;

CREATE TABLE IF NOT EXISTS usuario (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre VARCHAR(100) NOT NULL,
    usuario VARCHAR(50) NOT NULL,
    email VARCHAR(150) NOT NULL,
    telefono VARCHAR(10) NOT NULL DEFAULT '0000000000',
    password VARCHAR(255) NOT NULL,
    rol ENUM('Gerente', 'Trabajador', 'Cliente') NOT NULL DEFAULT 'Cliente',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    status TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uq_usuario_usuario (usuario),
    UNIQUE KEY uq_usuario_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inventario (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    codigo VARCHAR(30) NOT NULL,
    nombre VARCHAR(120) NOT NULL,
    tipo ENUM('Herramienta', 'Refaccion') NOT NULL,
    categoria VARCHAR(80) NOT NULL,
    unidad VARCHAR(30) NOT NULL DEFAULT 'Piezas',
    stock_disponible INT NOT NULL DEFAULT 0,
    total_prestado INT NOT NULL DEFAULT 0,
    total_vendido INT NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_inventario_codigo (codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS movimientos_almacen (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    inventario_id INT UNSIGNED NOT NULL,
    tipo_movimiento ENUM('Prestamo', 'Entrega') NOT NULL,
    cantidad INT NOT NULL,
    usuario_registra_id INT UNSIGNED NOT NULL,
    beneficiario_nombre VARCHAR(120) NOT NULL,
    rol_beneficiario ENUM('Trabajador', 'Cliente') NOT NULL,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_mov_inv FOREIGN KEY (inventario_id) REFERENCES inventario(id),
    CONSTRAINT fk_mov_usr FOREIGN KEY (usuario_registra_id) REFERENCES usuario(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cuentas de demostración (contraseñas: brian -> birc070907 | juan -> 12345 | patricia -> 67890)
INSERT INTO usuario (nombre, usuario, email, telefono, password, rol, status) VALUES
('Brian Ramirez', 'brian', 'brianisael@gmail.com', '7711234567', '$2y$12$IDuFrQ2a2XeXQDK/Dm5hZe1xbTMmkkdHetxmmtGO1lSYV2n98Oc4G', 'Gerente', 1),
('Juan Pérez', 'juan.perez', 'j.perez@gmail.com', '7717654321', '$2y$12$9KFVDXUPbO8Oi.OcXiKIs.DqWbAhTsDKqmdq9BghwN6kLLlReuQ3K', 'Trabajador', 1),
('Patricia Reyes', 'patricia.reyes', 'patty.reyes48@outlook.com', '7759876543', '$2y$12$U4um3g1jRhCTqdt0nxuJ8.TURxFD3P76GPwDgubP9kLzKaA4YtqOO', 'Cliente', 1)
ON DUPLICATE KEY UPDATE
    nombre = VALUES(nombre),
    telefono = VALUES(telefono),
    password = VALUES(password),
    rol = VALUES(rol),
    status = VALUES(status);

INSERT INTO inventario (codigo, nombre, tipo, categoria, unidad, stock_disponible, total_prestado, total_vendido) VALUES
('HER-01', 'Llave combinada', 'Herramienta', 'Herramienta manual', 'Piezas', 10, 4, 0),
('HER-02', 'Llave dinamométrica', 'Herramienta', 'Herramienta especializada', 'Piezas', 5, 2, 0),
('HER-03', 'Extractor de poleas', 'Herramienta', 'Herramienta especializada', 'Juego', 4, 1, 0),
('REF-01', 'Bujía', 'Refaccion', 'Piezas de Motor', 'Piezas', 24, 0, 8),
('REF-02', 'Filtro de aceite', 'Refaccion', 'Piezas de Motor', 'Piezas', 18, 0, 6),
('REF-03', 'Amortiguador', 'Refaccion', 'Piezas de Suspensión', 'Piezas', 12, 0, 4)
ON DUPLICATE KEY UPDATE
    nombre = VALUES(nombre),
    tipo = VALUES(tipo),
    categoria = VALUES(categoria),
    unidad = VALUES(unidad);
