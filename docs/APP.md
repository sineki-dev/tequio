# Codi, función por función (al día con la 0.2, versionCode 2 · 10 dic 2026)

**Qué es**: la referencia exacta de lo que la app hace **hoy**. Si algo no está aquí, la app no
lo hace. Lo que falta: `FALTANTES.md`; lo que no se hará ahora: `IDEAS.md`.

**Regla**: quien cambie la app actualiza en el **mismo commit** este documento y el grafo, y
sube la versión del encabezado.

**Producto**: fondeo de proyectos con recompensa, con CoDi y **sin custodia** (DECISIONES 10 dic 2026). Hoy los textos ya hablan de proyectos y aportaciones, pero el dominio sigue siendo el de cobros: proyectos, recompensas, promesas y aprobación están pendientes de la decisión del «todo o nada». Codi genera el mensaje
de cobro CoDi (QR o al celular) por Pey y concilia el pago; el dinero va directo del banco de
quien paga a la CLABE de la cuenta. Codi no guarda dinero de nadie: lo «cobrado» es informativo.

Código: servidor PHP en `servidor/`, web en `web/`, app Android en `app/`. API:
`https://codi.fulldi.com/api/<ruta>.php`. Dinero en **centavos**; Pey habla en pesos y la
conversión vive sólo en `servidor/pey.php`.

**Horas**: el servidor (PHP y base) trabaja en **UTC** (`servidor/base.php`); la web y la app
ponen la hora local al mostrar. «Cobrado hoy» usa la medianoche de quien mira (`web/app.js`).

**Modo de Pey**: `simulado` (hoy) o `produccion`, en la configuración privada. En simulado no
sale nada a internet y la web lo dice arriba («Modo de prueba: sin dinero real»).

# 1. Cómo decide la app qué ve cada cuenta

- Módulos = `MODULOS_TODOS` (`cobros`, `banco`, `clientes`; `servidor/versiones.php`) + los del
  pack ± excepciones de la cuenta (`cdi_modulos_cuenta`). Llegan en `yo` y `estado`.
- La web todavía no esconde pantallas por módulo (todas las cuentas tienen los mismos); la app
  tampoco (FALTANTES: `tiene()`).

| Segmento | Familia | Módulos | Pack |
|---|---|---|---|
| Negocio | mostrador | cobros, banco | `segmentos/negocio.json` |
| Persona | cuenta_propia | cobros, banco | `segmentos/persona.json` |

# 2. Núcleo: lo que tiene toda cuenta

### Acceso y cuenta — `nuc.cuenta`
- `registro` (pública, 5/hora por IP, honeypot `sitio`, Origin propio): crea persona, cuenta
  (segmento negocio o persona) y la deja como `dueno`. No dice si el correo ya existía más que con
  un mensaje genérico. `servidor/rutas/registro.php`.
- `login` (pública, 10 cada 15 min por IP, mismo mensaje y tiempo exista o no el correo).
- Sesión: tabla `cdi_sesiones` con la huella sha256 del token. Web: cookie `__Host-cdi`
  (HttpOnly, Secure, SameSite=Strict, 14 días) y cabecera `X-CSRF` en todo lo que no es GET.
  App: `Authorization: Bearer` (90 días). `salir` revoca la sesión. `servidor/sesion.php`.
- Aún no hay recuperar contraseña ni verificación del correo (FALTANTES).

### Roles y permisos — `equ.roles`
`servidor/permisos.php`, lista blanca. Registrar la CLABE (`banco_registrar`) y `simular_pago`:
sólo el dueño. Gerente y encargado: cobrar, ver cobros y ver CLABE. Cajero: cobrar y ver
cobros. Aún no hay pantallas para invitar al equipo.

### Reporte de fallos — `nuc.fallos`
`App.kt` instala el paracaídas y manda la traza a `fallo` (pública, 20 por hora por IP).

### Plazos de guardado — `servidor/limpiar.php` (cron diario 09:30 UTC)

| Qué | Se guarda |
|---|---|
| Contadores de intentos por IP (`limites`) | 2 días |
| Fallos de la app (`fallos`) | 90 días |
| Operaciones ya aplicadas (`ops_hechas`) | 180 días |
| Bitácora (`bitacora`) | 365 días |
| Sesiones vencidas (`sesiones`) | 30 días después de vencer |
| Avisos de Pey tal como llegaron (`avisos_pey`) | 395 días |
| Simulador de Pey (`pey_simulado`) | 30 días |
| Uso (`uso_diario`, `estimulos_envios`) | 395 días (candado cerrado: hoy no se mide) |

Cobros y pagos **no se podan** (son el registro del dinero de cada cuenta). Son los plazos que
promete el aviso de privacidad (aún no publicado): se cambian en los dos lados.

# 3. Cobros CoDi — `mod.cobros`

### CLABE para recibir — `cob.banco`
`banco` (GET lista; POST registra, sólo dueño). Valida los 18 dígitos y el dígito de control,
la da de alta en Pey (`POST /bank-account`) y guarda alias, titular, banco (por los 3 primeros
dígitos), **últimos 4** y estado (`PENDING` → `ACTIVE` cuando Banxico la activa, hasta 5 días
hábiles). La CLABE completa no se guarda. Idempotente por `uid`.

### Cobro por QR — `cob.qr` · al celular — `cob.push`
`cobro_crear` (POST `{uid, tipo, monto_centavos, concepto, telefono}`). `servidor/codi.php`.
- Tope $50,000.00 por cobro (debajo del tope obligatorio de Banxico de 6,000 UDIS).
- Vence en 30 min por omisión (mínimo de Pey: 6 min).
- Mismo `uid` = mismo cobro (doble toque o reintento de red no cobran dos veces).
- En producción exige una CLABE `ACTIVE` y la manda como `bankAccountId`; en simulado no.
- Si Pey falla al crear, el cobro queda `fallido` (nadie pudo pagarlo) y se intenta con otro uid.
- Del celular sólo se guardan los últimos 4 dígitos.

### Aviso de Pey — `cob.aviso`
`webhook_pey` (pública, 600/min por IP). `servidor/rutas/webhook_pey.php`:
1. Firma Standard Webhooks (`webhook-id`, `webhook-timestamp` ±5 min, `webhook-signature` v1
   HMAC-SHA256 con la llave del `whsec_`). Firma mala: se anota y 401.
2. Idempotente por `webhook-id` (`cdi_avisos_pey`).
3. **Consulta de vuelta**: `GET /transaction/{id}` (pagos) o `GET /bank-account/{id}` (CLABE)
   antes de creer. Pago con monto distinto al del cobro → `cdi_pagos.estado = revision`.
4. Error interno → 503 para que Pey reintente.

### Lista de cobros — `cob.lista`
`cobros` (GET): filtros combinables (estado, tipo, desde, hasta, uid), total cobrado y CSV
(sin fórmulas: el concepto que empieza con `= + - @` sale con apóstrofo).

### Simulador — `cob.simulador`
`simular_pago` (sólo dueño, sólo en modo simulado; en producción contesta 404): guarda una
transacción falsa y manda un aviso firmado al webhook real por HTTP. También activa las CLABE
pendientes. Así se prueba el camino completo sin dinero.

# 4. Web (`web/`)

Una sola página: entrar o crear cuenta; resumen (cobrado hoy y en 30 días); pestañas Cobrar
(monto, concepto, QR o celular; enseña el QR o el estado y se actualiza cada 3 s), Cobros
(filtros, total, CSV) y Mi CLABE. Probada en claro, oscuro y 375 px (10 dic 2026).

# 5. App Android (`app/`)

Nativa, sin librerías: entrar (la cuenta se crea en la web), cobrar QR o al celular, seguir el
cobro hasta pagado, lista de cobros (la última se guarda en la base local para verse sin red),
salir. Paracaídas, `BaseLocal` y `aplicarOp` de la plantilla. Se compila en fulldi
(`despliegue/compilar-app.sh`) y se instala desde DeviceBridge, proyecto `codi` (0.1, versionCode 1,
firmada con la llave de depuración estable de `/srv/codi/.android`). **Compilada pero aún no
probada en un teléfono.** Aún no pide `estado` (freno y novedades) ni sincroniza `clientes`.

# 6. Rutas del servidor

**Públicas** (con `ruta_publica()`): `registro`, `login`, `fallo`, `webhook_pey`.
**Con sesión**: `yo`, `estado`, `salir`, `banco`, `banco_registrar` (POST de `banco`),
`cobro_crear`, `cobros`, `simular_pago`.
**Lo que todo el equipo puede**: `yo`, `estado`, `salir`, `fallo`. **Lo que suma cada rol**:
`servidor/permisos.php`.

# 7. Defectos conocidos (lo que hace hoy y no debería)

Al arreglar uno, se borra de aquí.
- La firma de los avisos sigue Standard Webhooks (llave decodificada de `whsec_`); Pey no
  documenta la derivación. Se confirma con el primer aviso real (si falla, se ve en
  `cdi_avisos_pey` como `firma_invalida`).
- `cobros` sólo entrega los últimos 500 (sin paginar).
- Un cobro `pendiente` que vence sólo se ve como `vencido` al leerlo; en la base sigue
  `pendiente` (no hay tarea que lo cierre).
