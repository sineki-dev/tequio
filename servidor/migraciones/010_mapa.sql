-- 010_mapa: ubicación de la fundación para el mapa del directorio y marca de fundación de ejemplo
-- (11 dic 2026). Aditiva. Nunca se edita: lo nuevo va en 011…

-- Punto en el mapa (nivel ciudad, nunca un domicilio). Sin punto, la web la pone en el centro de
-- su estado (estado_mx).
ALTER TABLE cdi_fundaciones ADD COLUMN IF NOT EXISTS lat DECIMAL(8,5) NULL;
ALTER TABLE cdi_fundaciones ADD COLUMN IF NOT EXISTS lng DECIMAL(8,5) NULL;
-- 1: fundación ficticia para enseñar la app (pruebas/ejemplos.sh). Sólo sale en el directorio con
-- Pey en modo simulado, nunca puede recibir con dinero real y no genera comisión.
ALTER TABLE cdi_fundaciones ADD COLUMN IF NOT EXISTS ejemplo TINYINT(1) NOT NULL DEFAULT 0;
