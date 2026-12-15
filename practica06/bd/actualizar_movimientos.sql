-- Úsalo si YA tienes la BD y no quieres perder datos.
-- Agrega: cancelación, actualización, fecha prevista e historial de devoluciones.
USE db_mecagest;

ALTER TABLE movimientos_almacen
    ADD COLUMN cantidad_cancelada INT NOT NULL DEFAULT 0 AFTER cantidad_devuelta,
    ADD COLUMN fecha_prevista_devolucion DATE NULL AFTER devuelto_en,
    ADD COLUMN estado ENUM('Activo', 'Cancelado') NOT NULL DEFAULT 'Activo' AFTER fecha_prevista_devolucion,
    ADD COLUMN actualizado_en TIMESTAMP NULL DEFAULT NULL AFTER estado,
    ADD COLUMN cancelado_en TIMESTAMP NULL DEFAULT NULL AFTER actualizado_en;

-- (MariaDB 10.2+ y MySQL 8.0.19+) Si falla el nombre del CHECK, revisa: SHOW CREATE TABLE movimientos_almacen;
ALTER TABLE movimientos_almacen DROP CONSTRAINT chk_mov_cant;
ALTER TABLE movimientos_almacen ADD CONSTRAINT chk_mov_cant
    CHECK (cantidad > 0 AND cantidad_devuelta >= 0 AND cantidad_cancelada >= 0 AND cantidad_devuelta + cantidad_cancelada <= cantidad);

CREATE TABLE IF NOT EXISTS devoluciones_herramienta (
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

-- Devoluciones que ya existían (solo contador): se copian como una fila de historial.
INSERT INTO devoluciones_herramienta (movimiento_id, cantidad, usuario_registra_id, creado_en)
SELECT id, cantidad_devuelta, usuario_registra_id, COALESCE(devuelto_en, creado_en)
FROM movimientos_almacen
WHERE tipo_movimiento = 'Prestamo' AND cantidad_devuelta > 0
  AND id NOT IN (SELECT movimiento_id FROM devoluciones_herramienta);
