-- 003_clientes: la tabla de ejemplo que viaja (la misma de app/BaseLocal.kt y de TABLAS_SYNC).
-- Sirve de molde para toda tabla de cliente: cuenta_id, uid único por cuenta, creado_en,
-- actualizado_en, y un índice que empieza por cuenta_id para bajar los cambios por fecha.
-- Borrar es marcar (`borrado` = 1): la fila se queda para que el borrado viaje a los demás aparatos.

CREATE TABLE IF NOT EXISTS cdi_clientes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  cuenta_id INT UNSIGNED NOT NULL,
  uid CHAR(36) NOT NULL,
  nombre VARCHAR(160) NOT NULL DEFAULT '',
  telefono VARCHAR(30) NOT NULL DEFAULT '',
  borrado TINYINT(1) NOT NULL DEFAULT 0,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_clientes_uid (cuenta_id, uid),
  KEY ix_clientes_cambios (cuenta_id, actualizado_en),
  CONSTRAINT fk_clientes_cuenta FOREIGN KEY (cuenta_id) REFERENCES cdi_cuentas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
