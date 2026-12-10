-- 001_base: lo que toda app del motor necesita desde el primer día.
-- Regla: esta migración NUNCA se edita después de aplicada; los cambios van en 002, 003…
-- Todo es aditivo e idempotente (IF NOT EXISTS).

CREATE TABLE IF NOT EXISTS cdi_cuentas (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(120) NOT NULL,
  segmento VARCHAR(40) NOT NULL DEFAULT '',
  plan VARCHAR(30) NOT NULL DEFAULT 'gratis',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Gente de la cuenta y su rol (fijo: 'gerente', 'cajero'…; propio: 'p<id>').
CREATE TABLE IF NOT EXISTS cdi_miembros (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  cuenta_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  rol VARCHAR(20) NOT NULL,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cuenta_usuario (cuenta_id, usuario_id),
  CONSTRAINT fk_miembros_cuenta FOREIGN KEY (cuenta_id) REFERENCES cdi_cuentas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Roles propios: nombre + casillas (JSON con claves de permiso). El servidor autoriza por las casillas.
CREATE TABLE IF NOT EXISTS cdi_roles (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  cuenta_id INT UNSIGNED NOT NULL,
  nombre VARCHAR(40) NOT NULL,
  permisos JSON NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY ix_roles_cuenta (cuenta_id),
  CONSTRAINT fk_roles_cuenta FOREIGN KEY (cuenta_id) REFERENCES cdi_cuentas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Capa 2 de actualización: excepciones de módulos por cuenta (prender a un piloto, apagar algo).
CREATE TABLE IF NOT EXISTS cdi_modulos_cuenta (
  cuenta_id INT UNSIGNED NOT NULL,
  modulo VARCHAR(40) NOT NULL,
  encendido TINYINT(1) NOT NULL,
  motivo VARCHAR(200) NOT NULL DEFAULT '',
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (cuenta_id, modulo),
  CONSTRAINT fk_modcta_cuenta FOREIGN KEY (cuenta_id) REFERENCES cdi_cuentas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Idempotencia: cada operación que llega con uid se aplica una sola vez por cuenta.
CREATE TABLE IF NOT EXISTS cdi_ops_hechas (
  cuenta_id INT UNSIGNED NOT NULL,
  uid CHAR(36) NOT NULL,
  respuesta JSON NULL,
  hecho_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (cuenta_id, uid),
  CONSTRAINT fk_ops_cuenta FOREIGN KEY (cuenta_id) REFERENCES cdi_cuentas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cuándo habló cada aparato por última vez (avisos de respaldo y de mejoras).
CREATE TABLE IF NOT EXISTS cdi_aparatos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  cuenta_id INT UNSIGNED NOT NULL,
  aparato VARCHAR(64) NOT NULL,
  version_code INT UNSIGNED NOT NULL DEFAULT 0,
  ultima_sync DATETIME NULL,
  ultimo_estado DATETIME NULL,
  baja TINYINT(1) NOT NULL DEFAULT 0,
  UNIQUE KEY uq_cuenta_aparato (cuenta_id, aparato),
  CONSTRAINT fk_aparatos_cuenta FOREIGN KEY (cuenta_id) REFERENCES cdi_cuentas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bitácora: ids, nunca datos personales. «Lo que hice por ti» sale de aquí (con deshacer).
CREATE TABLE IF NOT EXISTS cdi_bitacora (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  cuenta_id INT UNSIGNED NULL,
  usuario_id INT UNSIGNED NULL,
  accion VARCHAR(60) NOT NULL,
  ctx JSON NULL,
  deshacer JSON NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_bitacora_cuenta (cuenta_id, creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fallos que manda la app en la siguiente apertura (paracaídas).
CREATE TABLE IF NOT EXISTS cdi_fallos (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  version_code INT UNSIGNED NOT NULL DEFAULT 0,
  aparato VARCHAR(64) NOT NULL DEFAULT '',
  traza TEXT NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_fallos_fecha (creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
