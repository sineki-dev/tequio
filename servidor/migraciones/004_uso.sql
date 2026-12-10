-- 004_uso: seguimiento de uso, permisos de la persona y estímulos (MOTOR.md §11, docs/USO.md, servidor/uso.php).
-- Regla: aquí se guarda CUÁNDO, DESDE DÓNDE y QUÉ PARTE se usó, y cuántas veces. Nunca el contenido:
-- ni textos, ni montos, ni nombres, ni contacto, ni lugar (lanzar.py lo revisa: control USO-03).
-- Todo lo que acumula tiene plazo y poda (servidor/limpiar.php); los plazos son los del aviso de privacidad.

-- Lo que cada persona aceptó o negó, con la versión del documento y cuándo. No se edita: cada cambio es otra fila.
-- documento: aviso | terminos | uso (estadísticas y estudios) | estimulos (consejos y recordatorios para usar más la app)
CREATE TABLE IF NOT EXISTS cdi_consentimientos (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT UNSIGNED NOT NULL,
  documento VARCHAR(20) NOT NULL,
  version VARCHAR(20) NOT NULL,
  acepta TINYINT(1) NOT NULL,
  canal VARCHAR(10) NOT NULL DEFAULT 'app',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_consentimientos_usuario (usuario_id, documento, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Una fila por persona, día, canal y parte de la app. `veces` = cuántas veces la abrió; `guardados` = cuántas
-- operaciones suyas en esa parte salieron bien. Detalle con plazo: después sólo queda uso_mensual.
CREATE TABLE IF NOT EXISTS cdi_uso_diario (
  fecha DATE NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  canal VARCHAR(10) NOT NULL,
  parte VARCHAR(30) NOT NULL,
  cuenta_id INT UNSIGNED NULL,
  rol VARCHAR(20) NOT NULL DEFAULT '',
  plan VARCHAR(30) NOT NULL DEFAULT '',
  version_app VARCHAR(24) NULL,
  veces INT UNSIGNED NOT NULL DEFAULT 1,
  guardados INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (fecha, usuario_id, canal, parte),
  KEY ix_uso_diario_cuenta (cuenta_id, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- El resumen de cada mes cerrado, sin persona ni cuenta. Es lo único del uso que se queda para siempre.
CREATE TABLE IF NOT EXISTS cdi_uso_mensual (
  periodo CHAR(7) NOT NULL,
  parte VARCHAR(30) NOT NULL,
  canal VARCHAR(10) NOT NULL,
  plan VARCHAR(30) NOT NULL,
  personas INT UNSIGNED NOT NULL,
  cuentas INT UNSIGNED NOT NULL,
  dias INT UNSIGNED NOT NULL,
  veces BIGINT UNSIGNED NOT NULL,
  guardados BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (periodo, parte, canal, plan)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- En qué va cada función para cada cuenta (usuario_id = 0) o para cada persona (cuenta_id = 0):
-- nunca | vio | empezo | usa | dejo. No acumula: se reescribe completa una vez al día (uso_calcular_funciones).
CREATE TABLE IF NOT EXISTS cdi_uso_funciones (
  cuenta_id INT UNSIGNED NOT NULL DEFAULT 0,
  usuario_id INT UNSIGNED NOT NULL DEFAULT 0,
  funcion VARCHAR(30) NOT NULL,
  estado VARCHAR(10) NOT NULL,
  registros INT UNSIGNED NOT NULL DEFAULT 0,
  primera DATE NULL,
  ultima DATE NULL,
  vista DATE NULL,
  desde DATE NOT NULL,
  calculado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (cuenta_id, usuario_id, funcion),
  KEY ix_uso_funciones_estado (funcion, estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cada estímulo mandado y qué pasó con él: lo vio, lo tocó, dijo «este no», y si después usó la función.
CREATE TABLE IF NOT EXISTS cdi_estimulos_envios (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clave VARCHAR(40) NOT NULL,
  funcion VARCHAR(30) NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  cuenta_id INT UNSIGNED NOT NULL,
  registros INT UNSIGNED NOT NULL DEFAULT 0,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  visto_en DATETIME NULL,
  tocado_en DATETIME NULL,
  descartado_en DATETIME NULL,
  logrado_en DATETIME NULL,
  KEY ix_estimulos_usuario (usuario_id, id),
  KEY ix_estimulos_cuenta (cuenta_id, id),
  KEY ix_estimulos_fecha (creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
