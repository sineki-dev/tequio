-- 009_campanas: campañas especiales (emergencias por desastre y eventos reconocidos) que agrupan
-- proyectos de fundaciones verificadas, más enlaces a fondos oficiales (DECISIONES 10 dic 2026).
-- Aditiva. Nunca se edita: lo nuevo va en 010…

-- La crea un administrador de Codi. No recibe dinero: cada donativo sigue yendo al proyecto de
-- una fundación verificada, directo a su CLABE. Sin custodia.
CREATE TABLE IF NOT EXISTS cdi_campanas (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(80) NOT NULL,
  tipo VARCHAR(12) NOT NULL DEFAULT 'emergencia',     -- emergencia | evento
  titulo VARCHAR(120) NOT NULL,
  descripcion TEXT NOT NULL,
  zona VARCHAR(160) NOT NULL DEFAULT '',              -- p. ej. «Acapulco y Coyuca, Guerrero»
  termina_en DATE NULL,                               -- después ya no se unen ni reciben sus proyectos
  -- activa → cerrada · oculta (la retiró un administrador)
  estado VARCHAR(10) NOT NULL DEFAULT 'activa',
  sin_comision TINYINT(1) NOT NULL DEFAULT 0,         -- 1: lo donado a sus proyectos no paga el 1% de Codi
  creada_por INT UNSIGNED NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_camp_slug (slug),
  KEY ix_camp_estado (estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Enlace a un fondo oficial (gobierno, Cruz Roja, el propio Teletón…). Sólo es un enlace a su
-- página oficial: Codi no cobra, no recibe y no presume esos donativos.
CREATE TABLE IF NOT EXISTS cdi_campana_enlaces (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  campana_id INT UNSIGNED NOT NULL,
  nombre VARCHAR(120) NOT NULL,
  url VARCHAR(500) NOT NULL,
  nota VARCHAR(300) NOT NULL DEFAULT '',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_cenl_camp (campana_id),
  CONSTRAINT fk_cenl_camp FOREIGN KEY (campana_id) REFERENCES cdi_campanas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Un proyecto puede sumarse a una campaña.
ALTER TABLE cdi_proyectos ADD COLUMN IF NOT EXISTS campana_id INT UNSIGNED NULL;
ALTER TABLE cdi_proyectos ADD INDEX IF NOT EXISTS ix_proy_campana (campana_id);
