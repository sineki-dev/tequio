-- 008_proyectos: proyectos con meta dentro de una fundación y rendición de cuentas pública
-- (DECISIONES 10 dic 2026). Aditiva. Nunca se edita: lo nuevo va en 009…

-- Proyecto con meta. El donativo sigue yendo directo a la CLABE de la fundación: la meta es
-- informativa (no hay «todo o nada») y la fundación se queda con lo que junte.
CREATE TABLE IF NOT EXISTS cdi_proyectos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  cuenta_id INT UNSIGNED NOT NULL,
  uid CHAR(36) NOT NULL,
  slug VARCHAR(80) NOT NULL,
  titulo VARCHAR(120) NOT NULL,
  descripcion TEXT NOT NULL,
  meta_centavos BIGINT NOT NULL,
  cierra_en DATE NULL,                              -- opcional; después de esa fecha ya no recibe
  -- activo → cerrado (por fecha o a mano) · oculto (lo escondió un administrador, con motivo)
  estado VARCHAR(10) NOT NULL DEFAULT 'activo',
  motivo VARCHAR(500) NOT NULL DEFAULT '',
  cerrado_en DATETIME NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_proy_uid (cuenta_id, uid),
  UNIQUE KEY uq_proy_slug (cuenta_id, slug),
  KEY ix_proy_estado (estado),
  CONSTRAINT fk_proy_cuenta FOREIGN KEY (cuenta_id) REFERENCES cdi_cuentas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Evidencia pública: foto, video enlazado, factura, recibo u otro documento. No se borra: se
-- «retira» con motivo y el retiro también es público (rendición de cuentas). No se poda.
CREATE TABLE IF NOT EXISTS cdi_evidencias (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  cuenta_id INT UNSIGNED NOT NULL,
  uid CHAR(36) NOT NULL,
  proyecto_id INT UNSIGNED NULL,                    -- NULL = de la fundación en general
  tipo VARCHAR(10) NOT NULL,                        -- foto | video | factura | recibo | documento
  titulo VARCHAR(120) NOT NULL,
  descripcion VARCHAR(1000) NOT NULL DEFAULT '',
  gasto_centavos BIGINT NULL,                       -- cuánto ampara (facturas y recibos)
  fecha_gasto DATE NULL,
  archivo VARCHAR(80) NULL,                         -- nombre en /srv/codi/archivos/<cuenta>/
  mime VARCHAR(40) NULL,
  bytes INT UNSIGNED NULL,
  sha256 CHAR(64) NULL,                             -- huella del archivo tal como se guardó
  url VARCHAR(300) NULL,                            -- video enlazado (https)
  usuario_id INT UNSIGNED NULL,
  estado VARCHAR(10) NOT NULL DEFAULT 'publica',    -- publica | retirada
  motivo VARCHAR(500) NOT NULL DEFAULT '',          -- por qué se retiró (quién: la fundación o un administrador)
  retirada_en DATETIME NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_evid_uid (cuenta_id, uid),
  KEY ix_evid_proy (cuenta_id, proyecto_id, creado_en),
  CONSTRAINT fk_evid_cuenta FOREIGN KEY (cuenta_id) REFERENCES cdi_cuentas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Declaración bajo protesta de decir verdad de que los donativos se usaron para lo anunciado.
-- Fija lo que había en ese momento (recibido, ejercido y huella de las evidencias). No se edita
-- ni se borra; una nueva la complementa.
CREATE TABLE IF NOT EXISTS cdi_declaraciones (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  cuenta_id INT UNSIGNED NOT NULL,
  uid CHAR(36) NOT NULL,
  proyecto_id INT UNSIGNED NULL,
  usuario_id INT UNSIGNED NOT NULL,
  nombre VARCHAR(120) NOT NULL,                     -- quien firma, como lo escribió
  cargo VARCHAR(80) NOT NULL,
  version_texto VARCHAR(10) NOT NULL,               -- versión del texto de la declaración
  recibido_centavos BIGINT NOT NULL,
  ejercido_centavos BIGINT NOT NULL,
  comentario VARCHAR(1000) NOT NULL DEFAULT '',
  evidencias_sha256 CHAR(64) NOT NULL,              -- huella de la lista de evidencias al firmar
  evidencias_n INT UNSIGNED NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_decl_uid (cuenta_id, uid),
  KEY ix_decl_proy (cuenta_id, proyecto_id),
  CONSTRAINT fk_decl_cuenta FOREIGN KEY (cuenta_id) REFERENCES cdi_cuentas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Un donativo puede ir a un proyecto (sigue llegando a la CLABE de la fundación).
ALTER TABLE cdi_cobros ADD COLUMN IF NOT EXISTS proyecto_id INT UNSIGNED NULL;
ALTER TABLE cdi_cobros ADD INDEX IF NOT EXISTS ix_cobros_proy (proyecto_id);
