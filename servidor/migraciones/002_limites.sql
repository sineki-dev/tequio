-- 002_limites: contador de intentos de las rutas públicas (servidor/permisos.php → ruta_publica).
-- `clave` = ruta + huella de la IP (nunca la IP en claro); `ventana` = número de la ventana de tiempo.
-- Se poda sola (servidor/limpiar.php).

CREATE TABLE IF NOT EXISTS cdi_limites (
  clave VARCHAR(80) NOT NULL,
  ventana INT UNSIGNED NOT NULL,
  cuenta INT UNSIGNED NOT NULL DEFAULT 0,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (clave, ventana),
  KEY ix_limites_fecha (creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
