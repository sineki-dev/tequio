-- 007_fundaciones: directorio de fundaciones con donativos CoDi (DECISIONES 10 dic 2026).
-- Aditiva: no cambia el significado de nada de 006. Nunca se edita: lo nuevo va en 008…

-- Perfil público de la fundación (una por cuenta). La CLABE vive en cdi_cuentas_banco.
CREATE TABLE IF NOT EXISTS cdi_fundaciones (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  cuenta_id INT UNSIGNED NOT NULL,
  uid CHAR(36) NOT NULL,
  slug VARCHAR(80) NOT NULL,
  nombre VARCHAR(120) NOT NULL,                     -- nombre público
  razon_social VARCHAR(200) NOT NULL,               -- tal como en el SAT y en el banco
  rfc CHAR(12) NOT NULL,                            -- persona moral: 12 caracteres
  causa VARCHAR(40) NOT NULL DEFAULT 'otra',
  descripcion TEXT NOT NULL,
  ciudad VARCHAR(80) NOT NULL DEFAULT '',
  estado_mx VARCHAR(40) NOT NULL DEFAULT '',
  sitio VARCHAR(200) NOT NULL DEFAULT '',
  -- registro → (inscripción pagada) en_revision → aprobada | rechazada | correccion (→ en_revision sin volver a pagar);
  -- aprobada ↔ pausada (comisión vencida sin pagar)
  estado VARCHAR(16) NOT NULL DEFAULT 'registro',
  motivo VARCHAR(500) NOT NULL DEFAULT '',          -- por qué se rechazó o se pausó (se le enseña)
  donataria_sat TINYINT(1) NOT NULL DEFAULT 0,      -- la persona que aprueba la vio en el padrón del SAT
  revisado_por INT UNSIGNED NULL,
  revisado_en DATETIME NULL,
  publicada_en DATETIME NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_fund_cuenta (cuenta_id),
  UNIQUE KEY uq_fund_slug (slug),
  UNIQUE KEY uq_fund_rfc (rfc),
  KEY ix_fund_estado (estado, nombre),
  CONSTRAINT fk_fund_cuenta FOREIGN KEY (cuenta_id) REFERENCES cdi_cuentas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Lo que la fundación le debe a Codi: inscripción (una vez) y comisión mensual (1% de lo recibido).
-- Se paga con un cobro CoDi a la cuenta de la plataforma (cdi_cobros.cuota_id apunta aquí).
-- Es registro de dinero: no se poda.
CREATE TABLE IF NOT EXISTS cdi_cuotas (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  cuenta_id INT UNSIGNED NOT NULL,
  tipo VARCHAR(12) NOT NULL,                        -- inscripcion | comision
  periodo VARCHAR(7) NOT NULL DEFAULT '',           -- comision: AAAA-MM (mes de la Ciudad de México)
  base_centavos BIGINT NOT NULL DEFAULT 0,          -- comision: lo recibido en el periodo
  monto_centavos BIGINT NOT NULL,
  estado VARCHAR(10) NOT NULL DEFAULT 'pendiente',  -- pendiente | pagada | vencida | perdonada
  vence_en DATETIME NULL,
  pagada_en DATETIME NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cuota (cuenta_id, tipo, periodo),
  KEY ix_cuota_estado (estado, vence_en),
  CONSTRAINT fk_cuota_cuenta FOREIGN KEY (cuenta_id) REFERENCES cdi_cuentas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Para qué es cada cobro: donativo (a la CLABE de la fundación) o cuota (a la cuenta de Codi).
ALTER TABLE cdi_cobros ADD COLUMN IF NOT EXISTS proposito VARCHAR(12) NOT NULL DEFAULT 'donativo';
ALTER TABLE cdi_cobros ADD COLUMN IF NOT EXISTS cuota_id INT UNSIGNED NULL;
-- Administradores de la plataforma (Fernando): aprueban fundaciones. Se prende con servidor/admin.php.
ALTER TABLE cdi_usuarios ADD COLUMN IF NOT EXISTS admin TINYINT(1) NOT NULL DEFAULT 0;
