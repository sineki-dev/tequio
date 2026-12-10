-- 006_codi: cobros CoDi por Pey SIN custodia (DECISIONES 10 dic 2026).
-- El dinero va del banco de quien paga a la CLABE de la cuenta; aquí sólo hay cobros, pagos
-- confirmados y avisos del proveedor. Dinero en centavos. Nunca se edita: lo nuevo va en 007…

-- CLABE registrada en Pey para recibir. Sólo banco, titular y últimos 4 dígitos; la CLABE
-- completa la guarda Pey (y Banxico), no nosotros.
CREATE TABLE IF NOT EXISTS cdi_cuentas_banco (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  cuenta_id INT UNSIGNED NOT NULL,
  uid CHAR(36) NOT NULL,
  alias VARCHAR(60) NOT NULL,
  titular VARCHAR(120) NOT NULL,
  banco VARCHAR(60) NOT NULL DEFAULT '',
  ultimos4 CHAR(4) NOT NULL,
  tipo VARCHAR(10) NOT NULL DEFAULT 'PERSON',          -- PERSON | BUSINESS (Pey: entity)
  pey_id VARCHAR(64) NULL,
  estado VARCHAR(12) NOT NULL DEFAULT 'PENDING',         -- PENDING | ACTIVE | ERROR (Pey: codiStatus)
  error VARCHAR(255) NOT NULL DEFAULT '',
  principal TINYINT(1) NOT NULL DEFAULT 0,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cbanco_uid (cuenta_id, uid),
  UNIQUE KEY uq_cbanco_pey (pey_id),
  KEY ix_cbanco_cuenta (cuenta_id),
  CONSTRAINT fk_cbanco_cuenta FOREIGN KEY (cuenta_id) REFERENCES cdi_cuentas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Un cobro = un mensaje de cobro CoDi (QR o push). Un QR se puede pagar más de una vez mientras
-- no venza (Pey): por eso los pagos van aparte.
CREATE TABLE IF NOT EXISTS cdi_cobros (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  cuenta_id INT UNSIGNED NOT NULL,
  uid CHAR(36) NOT NULL,
  usuario_id INT UNSIGNED NULL,
  cuenta_banco_id INT UNSIGNED NULL,
  tipo VARCHAR(6) NOT NULL,                              -- qr | push
  monto_centavos BIGINT NOT NULL,                        -- 0 = QR donde quien paga escribe el monto
  concepto VARCHAR(40) NOT NULL,
  num_ref VARCHAR(7) NOT NULL DEFAULT '0',
  telefono_ult4 CHAR(4) NOT NULL DEFAULT '',             -- push: sólo los últimos 4 del celular
  modo VARCHAR(10) NOT NULL DEFAULT 'simulado',          -- simulado | produccion
  pey_id VARCHAR(64) NULL,                               -- QR: IDC de Banxico · push: transactionId
  codi_id VARCHAR(32) NULL,                              -- push: folio Banxico
  qr_texto TEXT NULL,
  qr_imagen MEDIUMTEXT NULL,
  estado VARCHAR(12) NOT NULL DEFAULT 'creando',         -- creando | pendiente | pagado | vencido | fallido | cancelado
  error VARCHAR(255) NOT NULL DEFAULT '',
  vence_en DATETIME NULL,
  pagado_centavos BIGINT NOT NULL DEFAULT 0,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cobros_uid (cuenta_id, uid),
  KEY ix_cobros_pey (pey_id),
  KEY ix_cobros_cuenta (cuenta_id, creado_en),
  CONSTRAINT fk_cobros_cuenta FOREIGN KEY (cuenta_id) REFERENCES cdi_cuentas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pagos confirmados por el proveedor (una fila por transacción de Pey; nunca se edita ni se
-- borra: un error se corrige con otra fila de signo contrario y motivo).
CREATE TABLE IF NOT EXISTS cdi_pagos (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  cuenta_id INT UNSIGNED NOT NULL,
  uid CHAR(36) NOT NULL,
  cobro_id BIGINT UNSIGNED NULL,
  pey_transaccion VARCHAR(64) NULL,
  monto_centavos BIGINT NOT NULL,
  clave_rastreo VARCHAR(40) NOT NULL DEFAULT '',
  pagado_en DATETIME NOT NULL,
  estado VARCHAR(12) NOT NULL DEFAULT 'confirmado',      -- confirmado | revision | correccion
  motivo VARCHAR(200) NOT NULL DEFAULT '',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_pagos_uid (cuenta_id, uid),
  UNIQUE KEY uq_pagos_tx (pey_transaccion),
  KEY ix_pagos_cuenta (cuenta_id, pagado_en),
  CONSTRAINT fk_pagos_cuenta FOREIGN KEY (cuenta_id) REFERENCES cdi_cuentas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Simulador de Pey (sólo modo simulado): lo que la consulta de vuelta contestaría. Sin dinero real.
CREATE TABLE IF NOT EXISTS cdi_pey_simulado (
  pey_id VARCHAR(64) NOT NULL PRIMARY KEY,
  cuerpo JSON NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Avisos del proveedor tal como llegaron (idempotencia por webhook-id). Se podan a los 13 meses;
-- lo que importa ya quedó en cobros y pagos.
CREATE TABLE IF NOT EXISTS cdi_avisos_pey (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  aviso_id VARCHAR(80) NOT NULL,
  tipo VARCHAR(60) NOT NULL DEFAULT '',
  firma_ok TINYINT(1) NOT NULL DEFAULT 0,
  resultado VARCHAR(40) NOT NULL DEFAULT '',
  cuerpo MEDIUMTEXT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_avisos_id (aviso_id),
  KEY ix_avisos_fecha (creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
