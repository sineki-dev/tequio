-- 011_portadas: foto de portada de la fundación y de cada proyecto (11 dic 2026). Aditiva.
-- Nunca se edita: lo nuevo va en 012…
-- Es adorno, no rendición de cuentas: se puede reemplazar (la anterior se borra del disco). Vive en
-- ARCHIVOS_DIR/<cuenta>/ como las evidencias y sólo la entrega api/portada.php.
ALTER TABLE cdi_fundaciones ADD COLUMN IF NOT EXISTS portada VARCHAR(40) NULL;
ALTER TABLE cdi_proyectos ADD COLUMN IF NOT EXISTS portada VARCHAR(40) NULL;
