-- Practica06 - Base de datos db_mecagest (MecaGest / SGTM)
-- Ejecuta este archivo desde phpMyAdmin (Importar), MySQL Workbench o CLI.
-- OJO: reinicia las tablas (DROP) para que la importación siempre quede limpia.

CREATE DATABASE IF NOT EXISTS db_mecagest
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE db_mecagest;
SET NAMES utf8mb4;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS devoluciones_herramienta;
DROP TABLE IF EXISTS movimientos_almacen;
DROP TABLE IF EXISTS inventario;
DROP TABLE IF EXISTS usuario;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------
-- USUARIOS (roles: Gerente, Trabajador, Cliente)
-- telefono: solo dígitos, de 1 a 10 (también se valida en PHP y JS)
-- nombre: nombre completo (nombre + apellidos); los apellidos también van por separado.
-- ---------------------------------------------------------------
CREATE TABLE usuario (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre VARCHAR(100) NOT NULL,
    usuario VARCHAR(50) NOT NULL,
    email VARCHAR(150) NOT NULL,
    telefono VARCHAR(10) NOT NULL DEFAULT '0000000000',
    titulo_cortesia VARCHAR(10) NULL,
    ap_paterno VARCHAR(60) NULL,
    ap_materno VARCHAR(60) NULL,
    genero ENUM('F', 'M', 'X') NULL,
    fecha_nacimiento DATE NULL,
    direccion VARCHAR(150) NULL,
    pais VARCHAR(60) NULL,
    estado_entidad VARCHAR(60) NULL,
    ciudad VARCHAR(80) NULL,
    codigo_postal VARCHAR(10) NULL,
    horario_desde TIME NULL,
    horario_hasta TIME NULL,
    facebook_url VARCHAR(255) NULL,
    linkedin_url VARCHAR(255) NULL,
    fact_rfc VARCHAR(13) NULL,
    fact_razon_social VARCHAR(150) NULL,
    fact_regimen VARCHAR(5) NULL,
    fact_uso_cfdi VARCHAR(5) NULL,
    fact_cp VARCHAR(5) NULL,
    fact_constancia VARCHAR(80) NULL,
    password VARCHAR(255) NOT NULL,
    rol ENUM('Gerente', 'Trabajador', 'Cliente') NOT NULL DEFAULT 'Cliente',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    status TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uq_usuario_usuario (usuario),
    UNIQUE KEY uq_usuario_email (email),
    CONSTRAINT chk_usuario_telefono CHECK (telefono REGEXP '^[0-9]{1,10}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------
-- INVENTARIO
--   stock_disponible : lo que hay en almacén ahora
--   total_prestado   : herramientas que están PRESTADAS en este momento
--   total_vendido    : refacciones entregadas a clientes (acumulado)
-- ---------------------------------------------------------------
CREATE TABLE inventario (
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
    UNIQUE KEY uq_inventario_codigo (codigo),
    CONSTRAINT chk_inv_stock CHECK (stock_disponible >= 0 AND total_prestado >= 0 AND total_vendido >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------
-- MOVIMIENTOS (bitácora de almacén)
--   Prestamo          : herramienta -> Trabajador (se puede devolver)
--   Entrega           : refacción   -> Cliente
--   Reabastecimiento  : entrada de mercancía (solo Gerente)
-- Para los préstamos: cantidad_devuelta / devuelto_en controlan la devolución.
-- ---------------------------------------------------------------
CREATE TABLE movimientos_almacen (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    inventario_id INT UNSIGNED NOT NULL,
    tipo_movimiento ENUM('Prestamo', 'Entrega', 'Reabastecimiento') NOT NULL,
    cantidad INT NOT NULL,
    cantidad_devuelta INT NOT NULL DEFAULT 0,
    cantidad_cancelada INT NOT NULL DEFAULT 0,
    devuelto_en TIMESTAMP NULL DEFAULT NULL,
    fecha_prevista_devolucion DATE NULL,
    estado ENUM('Activo', 'Cancelado') NOT NULL DEFAULT 'Activo',
    actualizado_en TIMESTAMP NULL DEFAULT NULL,
    cancelado_en TIMESTAMP NULL DEFAULT NULL,
    usuario_registra_id INT UNSIGNED NOT NULL,
    beneficiario_id INT UNSIGNED NULL,
    beneficiario_nombre VARCHAR(120) NULL,
    rol_beneficiario ENUM('Trabajador', 'Cliente') NULL,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_mov_benef (beneficiario_id),
    CONSTRAINT fk_mov_inv  FOREIGN KEY (inventario_id)       REFERENCES inventario(id),
    CONSTRAINT fk_mov_usr  FOREIGN KEY (usuario_registra_id) REFERENCES usuario(id),
    CONSTRAINT fk_mov_ben  FOREIGN KEY (beneficiario_id)     REFERENCES usuario(id),
    CONSTRAINT chk_mov_cant CHECK (cantidad > 0 AND cantidad_devuelta >= 0 AND cantidad_cancelada >= 0 AND cantidad_devuelta + cantidad_cancelada <= cantidad)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------
-- DEVOLUCIONES (detalle del préstamo: una fila por cada devolución,
-- vinculada al préstamo original; conserva el historial)
-- ---------------------------------------------------------------
CREATE TABLE devoluciones_herramienta (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    movimiento_id INT UNSIGNED NOT NULL,
    cantidad INT NOT NULL,
    usuario_registra_id INT UNSIGNED NOT NULL,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_dev_mov FOREIGN KEY (movimiento_id)       REFERENCES movimientos_almacen(id),
    CONSTRAINT fk_dev_usr FOREIGN KEY (usuario_registra_id) REFERENCES usuario(id),
    CONSTRAINT chk_dev_cant CHECK (cantidad > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------
-- Cuentas de demostración
--   brian (Gerente) | juan.perez (Trabajador) | patricia.reyes (Cliente)
--   Las contraseñas demo las conoce el equipo (no se escriben aquí).
-- ---------------------------------------------------------------
INSERT INTO usuario (nombre, usuario, email, telefono, password, rol, status) VALUES
('Brian Ramirez', 'brian', 'brianisael@gmail.com', '7711234567', '$2y$12$IDuFrQ2a2XeXQDK/Dm5hZe1xbTMmkkdHetxmmtGO1lSYV2n98Oc4G', 'Gerente', 1),
('Juan Pérez', 'juan.perez', 'j.perez@gmail.com', '7717654321', '$2y$12$9KFVDXUPbO8Oi.OcXiKIs.DqWbAhTsDKqmdq9BghwN6kLLlReuQ3K', 'Trabajador', 1),
('Patricia Reyes', 'patricia.reyes', 'patty.reyes48@outlook.com', '7759876543', '$2y$12$U4um3g1jRhCTqdt0nxuJ8.TURxFD3P76GPwDgubP9kLzKaA4YtqOO', 'Cliente', 1);

-- Stock ya descuenta lo que está prestado / entregado
INSERT INTO inventario (codigo, nombre, tipo, categoria, unidad, stock_disponible, total_prestado, total_vendido) VALUES
('HER-01', 'Llave combinada', 'Herramienta', 'Herramienta manual', 'Piezas', 10, 0, 0),
('HER-02', 'Llave dinamométrica', 'Herramienta', 'Herramienta especializada', 'Piezas', 5, 0, 0),
('HER-03', 'Extractor de poleas', 'Herramienta', 'Herramienta especializada', 'Juego', 4, 0, 0),
('REF-01', 'Bujía', 'Refaccion', 'Piezas de Motor', 'Piezas', 24, 0, 0),
('REF-02', 'Filtro de aceite', 'Refaccion', 'Piezas de Motor', 'Piezas', 18, 0, 0),
('REF-03', 'Amortiguador', 'Refaccion', 'Piezas de Suspensión', 'Piezas', 12, 0, 0);
