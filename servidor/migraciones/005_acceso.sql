-- 005_acceso: personas y sesiones (web por cookie, app por token). Nunca se edita: lo nuevo va en 006…
-- Contraseña con password_hash; del token sólo se guarda su huella sha256.

CREATE TABLE IF NOT EXISTS cdi_usuarios (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  correo VARCHAR(190) NOT NULL,
  nombre VARCHAR(120) NOT NULL,
  clave_hash VARCHAR(255) NOT NULL,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_usuarios_correo (correo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Una fila por sesión abierta. Dar de baja a alguien = revocar todas sus filas (A3).
CREATE TABLE IF NOT EXISTS cdi_sesiones (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT UNSIGNED NOT NULL,
  cuenta_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  canal VARCHAR(10) NOT NULL DEFAULT 'web',
  aparato VARCHAR(64) NOT NULL DEFAULT '',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ultimo_uso DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  vence_en DATETIME NOT NULL,
  revocada TINYINT(1) NOT NULL DEFAULT 0,
  UNIQUE KEY uq_sesiones_token (token_hash),
  KEY ix_sesiones_usuario (usuario_id),
  KEY ix_sesiones_vence (vence_en),
  CONSTRAINT fk_sesiones_usuario FOREIGN KEY (usuario_id) REFERENCES cdi_usuarios(id) ON DELETE CASCADE,
  CONSTRAINT fk_sesiones_cuenta FOREIGN KEY (cuenta_id) REFERENCES cdi_cuentas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
