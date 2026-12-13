# Codi, función por función (al día con la 0.8, versionCode 8 · 12 dic 2026)

> **Nombre público: Tequio** (DECISIONES 12 dic 2026). La gente ve «Tequio» en la web y la app, con el
> logo de tres personas alrededor de un corazón: en claro fondo blanco, figuras violeta y corazón rosa
> (`web/img/logo.svg`, variante B); en oscuro fondo noche #1e1b4b con figuras blancas
> (`web/img/logo-oscuro.svg`, variante E). La app usa los mismos colores por tema (`values*/logo.xml`).
> Por dentro sigue llamándose Codi: repo, base `codi_dev`, prefijo `cdi_`, paquete `com.cadpel.codi`
> y el dominio codi.fulldi.com. La declaración bajo protesta pasó a v2 (dice «Tequio»); cada firma
> enseña el texto de su versión (`declaracion_textos`).

**Qué es**: la referencia exacta de lo que la app hace **hoy**. Si algo no está aquí, la app no
lo hace. Lo que falta: `FALTANTES.md`; lo que no se hará ahora: `IDEAS.md`.

**Regla**: quien cambie la app actualiza en el **mismo commit** este documento y el grafo, y
sube la versión del encabezado.

**Producto** (DECISIONES 10 dic 2026, tercera versión del día): **directorio de fundaciones con
donativos directos por CoDi**. Cualquier persona, sin cuenta, busca una fundación verificada y le
dona por QR o con una solicitud a su celular; el dinero va directo de su banco a la CLABE de la
fundación (Pey). Codi no guarda ni retiene dinero de nadie: lo «recibido» es informativo. Codi
cobra a la fundación, con cobros CoDi aparte a la CLABE de Codi: **inscripción única de $1,500**
(paga la verificación; no se reembolsa ni se abona) y **1% mensual de lo recibido** (si no
recibió nada, no paga). Fernando aprueba cada fundación; por ahora sólo donatarias autorizadas
del SAT con CLABE de persona moral.

Código: servidor PHP en `servidor/`, web en `web/`, app Android en `app/`. API:
`https://tequio.fulldi.com/api/<ruta>.php` (desde 0.9; codi.fulldi.com sigue atendiendo `/api/`). Dinero en **centavos**; Pey habla en pesos y la
conversión vive sólo en `servidor/pey.php`.

**Horas**: el servidor (PHP y base) trabaja en **UTC** (`servidor/base.php`); la web y la app
ponen la hora local al mostrar. «Cobrado hoy» usa la medianoche de quien mira (`web/app.js`).

**Modo de Pey**: `simulado` (hoy) o `produccion`, en la configuración privada. En simulado no
sale nada a internet y la web lo dice arriba («Modo de prueba: sin dinero real»).

# 1. Cómo decide la app qué ve cada cuenta

- Módulos = `MODULOS_TODOS` (`cobros`, `banco`, `clientes`, `fundacion`; `servidor/versiones.php`) + los del
  pack ± excepciones de la cuenta (`cdi_modulos_cuenta`). Llegan en `yo` y `estado`.
- La web todavía no esconde pantallas por módulo (todas las cuentas tienen los mismos); la app
  tampoco (FALTANTES: `tiene()`).

| Segmento | Familia | Módulos | Pack |
|---|---|---|---|
| Fundación (toda cuenta nueva desde 10 dic 2026) | donativos | fundacion, cobros, banco | `segmentos/fundacion.json` |
| Negocio, Persona (sólo cuentas de prueba anteriores) | mostrador, cuenta_propia | cobros, banco | `segmentos/negocio.json`, `persona.json` |

# 2. Núcleo: lo que tiene toda cuenta

### Acceso y cuenta — `nuc.cuenta`
- `registro` (pública, 5/hora por IP, honeypot `sitio`, Origin propio): crea persona, cuenta
  (segmento `fundacion`) y la deja como `dueno`. No dice si el correo ya existía más que con
  un mensaje genérico. `servidor/rutas/registro.php`.
- `login` (pública, 10 cada 15 min por IP, mismo mensaje y tiempo exista o no el correo).
- Sesión: tabla `cdi_sesiones` con la huella sha256 del token. Web: cookie `__Host-cdi`
  (HttpOnly, Secure, SameSite=Strict, 14 días) y cabecera `X-CSRF` en todo lo que no es GET.
  App: `Authorization: Bearer` (90 días). `salir` revoca la sesión. `servidor/sesion.php`.
- Aún no hay recuperar contraseña ni verificación del correo (FALTANTES).

### Roles y permisos — `equ.roles`
`servidor/permisos.php`, lista blanca. Registrar la CLABE (`banco_registrar`), `simular_pago`,
editar la fundación (`fundacion_editar`), pagar cuotas (`cuota_pagar`) y `admin_fundaciones`:
sólo el dueño (y la última, además, sólo un administrador de la plataforma). Gerente y encargado: cobrar, ver cobros y ver CLABE. Cajero: cobrar y ver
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

Cobros, pagos, cuotas, proyectos, evidencias (y sus archivos) y declaraciones **no se podan** (son el registro del dinero de cada cuenta). Son los plazos que
promete el aviso de privacidad (aún no publicado): se cambian en los dos lados.

# 3. Fundaciones — `mod.fundacion` (`servidor/fundaciones.php`)

### Alta y perfil — `fun.perfil`
`fundacion` (GET; POST `fundacion_editar`): nombre público, razón social, **RFC de persona moral**
(12 caracteres; uno por fundación), causa (catálogo `CAUSAS`), descripción (40+ letras), ciudad,
estado y sitio `https://`. Razón social y RFC sólo cambian en `registro` o `correccion`. Crea un
slug único (`/f/<slug>`). La CLABE sólo se registra con perfil y se fuerza a persona moral
(`BUSINESS`) con el RFC de la fundación.

### Estados
`registro` → (inscripción pagada) `en_revision` → `aprobada` (publicada) · `correccion` (con
motivo; la fundación corrige y la reenvía **sin volver a pagar**) · `rechazada` (con motivo).
`aprobada` ↔ `pausada` (comisión vencida, o a mano con motivo).

### Inscripción y comisión — `fun.cuotas`
- `cuota_pagar` (sólo dueño): genera un QR CoDi de la cuota a la **CLABE de Codi**
  (`pey.cuenta_plataforma` en la configuración privada; en producción, sin ella contesta 409).
  Inscripción: $1,500, una por cuenta, exige perfil y CLABE; al pagarse pasa sola a revisión.
- `servidor/comisiones.php` (cron diario 07:05 UTC): genera la comisión del mes anterior de la
  Ciudad de México a quien recibió donativos (1% redondeado al centavo; una por mes aunque corra
  varias veces), marca vencidas las de más de 10 días y **pausa** el botón de donar. Al pagar la
  comisión, la fundación vuelve sola.
- Cobro de cuota = `cdi_cobros.proposito = 'cuota'` con `cuota_id`; nunca se mezcla con los
  donativos (`cobros` sólo enseña donativos).

### Revisión — `fun.revision`
`admin_fundaciones` (sólo `cdi_usuarios.admin = 1`; a cualquier otra persona le contesta 404).
Lista por estado con RFC, razón social, CLABE (banco, ••4, titular, estado), inscripción, adeudo
y correo. Aprobar exige inscripción pagada y marcar que se vio en el padrón de donatarias del
SAT (y CLABE activa en producción). Rechazar, corrección y pausa exigen motivo. Un administrador
se prende en el servidor: `php servidor/admin.php correo` (como `codi`).

### Directorio y donar — `fun.directorio` · `fun.donar`
- `directorio` (pública, 120/min por IP): aprobadas y pausadas, filtro por causa y texto; con
  `?slug=` una sola. Nunca CLABE, correo ni montos. `puede_donar` = aprobada y, con dinero real,
  CLABE activa. Da también `lat`, `lng` (punto propio o nulo) y `ejemplo`.
- **Mapa** (`fun.mapa`, web): en la portada, un punto por fundación con el color de su causa;
  al tocarlo, nombre y «Ver y donar». Sin punto propio va al centro de su estado (`estado_mx`).
  Leaflet 1.9.4 vive en `web/vendor/leaflet`; los mosaicos vienen de tile.openstreetmap.org (el
  visitante les pide las imágenes; en oscuro se invierten por CSS). La fundación aún no puede
  poner su punto: hoy sólo las de ejemplo lo traen (migración 010).
- **Fundaciones de ejemplo** (`fun.ejemplos`): 12 ficticias en 12 estados, con proyectos y
  donativos simulados, sembradas por `pruebas/ejemplos.py` a través de la API real (se vuelve a
  correr para rehacerlas; con `quitar` sólo se borran). `ejemplo = 1`: salen con insignia
  «Ejemplo» y aviso en su ficha, **sólo con Pey en simulado**, nunca pueden recibir con dinero
  real y no generan comisión.
- `donar` (pública; POST 20 cada 10 min por IP y Origin propio; GET 300/min): QR (monto fijo o
  libre) o solicitud al celular (mínimo $1) a la CLABE de la fundación. Idempotente por uid; un
  uid de cuota no se puede leer por aquí. GET `?slug&uid` da sólo el estado para que la página
  se entere cuando llega.

### Proyectos con meta — `pro.proyectos` (`servidor/proyectos.php`)
`proyectos` (dueño, gerente, encargado): crear (título, descripción 40+, meta desde $1,000,
fecha de cierre opcional), editar (no la meta) y cerrar. Sólo con la fundación publicada y sin
deber la rendición de un proyecto cerrado hace más de 60 días con donativos. El cron diario
(`comisiones.php`) cierra los que pasaron su fecha. `donar` acepta `proyecto`: el cobro guarda
`proyecto_id` y va a la CLABE de la fundación. Avance = donativos confirmados ÷ meta (informativo).
Página pública `/f/<fundación>/<proyecto>`. Un administrador puede ocultarlo con motivo.

### Fotos de portada — `pro.portadas`
Una foto de la fundación y una por proyecto (migración 011). `portada_subir` (permiso `proyectos`,
Origin propio): la web la achica a ≤ 1600 px y < 240 KB (nginx deja 256 KB fuera de evidencias) y
el servidor la vuelve a codificar como JPG sin metadatos en `ARCHIVOS_DIR/<cuenta>/p….jpg`; la
anterior se borra (es adorno, no evidencia). `portada` (pública, 600/min) la entrega sólo si la
fundación está publicada y el proyecto no está oculto. La API da `portada` (URL que cambia con la
foto) en fundación y proyecto, y `directorio` sin filtros da `proyectos`: hasta 12 activos de
fundaciones aprobadas, primero los más cerca de su meta sin alcanzarla.

### Evidencias — `pro.evidencias`
- `evidencia_subir` (POST con el archivo como cuerpo; datos en la dirección): foto JPG/PNG/WebP
  (se vuelve a codificar a lo más 2000 px por lado: se van los metadatos, como la ubicación) o
  PDF, hasta 10 MB y 500 MB por fundación. Guardada fuera de la web en `/srv/codi/archivos/<cuenta>/`
  con su sha256. nginx sólo deja pasar 12 MB a esta ruta; las demás siguen en 256 KB.
- `evidencia`: video enlazado (sólo `https://`) y **retirar** con motivo (no se borra; se ve
  retirada y el archivo deja de entregarse). Un administrador también retira con motivo.
- `archivo` (pública, 300/min): entrega el archivo de una evidencia vigente de una fundación
  publicada; fotos en línea, PDF como descarga; `nosniff` y CSP `sandbox`.

### Declaración bajo protesta — `pro.declaracion`
`declaracion` (sólo dueño): nombre, cargo, ejercido, comentario y aceptar el texto (versión
`v1`, en `proyectos.php`). Exige al menos una evidencia vigente. Guarda lo recibido a ese
momento y la huella sha256 de la lista de evidencias vigentes. No se edita ni se borra. Hay
rendición por proyecto y una general de la fundación.

### Campañas especiales — `cam.campanas` (`servidor/campanas.php`)
Emergencias por desastre y eventos especiales. Las crea un administrador (`admin_campanas`:
crear, editar, cerrar, reabrir, ocultar, enlaces a fondos oficiales sólo `https://`, sacar un
proyecto con motivo). No reciben dinero: una fundación publicada suma un proyecto al crearlo o
editarlo (`proyectos` con `campana`, sólo si la campaña está abierta; una vez). La ruta pública
`campanas` lista las activas (y las cerradas de 90 días) con lo recibido por sus proyectos y da
el detalle con proyectos y fondos oficiales. Con `sin_comision`, lo donado a sus proyectos no
entra a la base del 1% (`fundacion_recibido_mes`). Web `/c/<slug>` y banda en la portada; app
igual. Cerrar una campaña no cierra sus proyectos.

# 4. Cobros CoDi — `mod.cobros`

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

# 5. Web (`web/`)

Una sola página con rutas: `/` portada (cómo donar sin app ni registro en tres pasos con foto,
campañas, «Proyectos con meta» estilo fondeo —foto, recibido de la meta, porcentaje, lo que
falta—, búsqueda y causa, mapa y tarjetas por causa con «Deducible» y «Ejemplo»; pie con «¿Eres
fundación?»), `/f/<slug>` página de la fundación
con donar ($100, $200, $500 u otro; QR o celular —en un teléfono propone el celular, porque no
puedes escanear tu propia pantalla—; se entera sola cuando llega), sus proyectos con
barra de avance y su rendición de cuentas; `/f/<slug>/<proyecto>` el proyecto con su donar, sus
evidencias y declaraciones; `/entrar` (precio
visible antes de registrarse, entrar y registrar) y `/panel`: Mi fundación (pasos, estado y
motivo, datos, pagar inscripción y comisiones con su QR), Donativos (recibido hoy y 30 días,
filtros, CSV; en simulado, botón para simular), Proyectos y evidencias (abrir y cerrar
proyectos, subir fotos, PDF o videos, retirar con motivo, firmar la declaración), Cobrar en persona, Mi CLABE y Revisar (sólo
administradores). Paleta violeta (#5b3fd1) con acento rosa en el avance. Claro por omisión; el botón ☾/☀ de la barra
pasa a oscuro y se recuerda en el navegador (`localStorage`, sin cookie ni servidor). La ficha y el proyecto llevan su foto
arriba; el panel sube la de la fundación (Mi fundación) y la de cada proyecto. Probada en claro,
oscuro y 375 px (11 dic 2026); el control de subir portada del panel se probó por la API, no a mano.

# 6. App Android (`app/`)

**Sólo para la fundación** (DECISIONES 11 dic 2026): quien dona lo hace en la web, sin app. Nativa,
sin librerías. Abre en «Codi para fundaciones» (entrar; ligas a registrarse en la web y, para quien
quiera donar, al directorio web) o, con sesión, en el panel: su estado y adeudos, donativos
recibidos (guardados sin red), cobrar en persona (QR o al celular), su página pública y pagos a
Codi en la web. Atrás del sistema regresa a la pantalla anterior o sale. Paracaídas, `BaseLocal` y
`aplicarOp` de la plantilla. Se compila en fulldi (`despliegue/compilar-app.sh`) y se instala desde
DeviceBridge, proyecto `codi` (0.6, versionCode 6, firmada con la llave de depuración estable de
`/srv/codi/.android`). **Compilada pero aún no probada en un teléfono.** Aún no pide `estado`
(freno y novedades) ni sincroniza `clientes`.

# 7. Rutas del servidor

**Públicas** (con `ruta_publica()`): `registro`, `login`, `fallo`, `webhook_pey`, `directorio`, `donar`, `archivo`, `campanas`.
**Con sesión**: `yo`, `estado`, `salir`, `banco`, `banco_registrar` (POST de `banco`),
`cobro_crear`, `cobros`, `simular_pago`, `fundacion`, `fundacion_editar` (POST de `fundacion`),
`cuota_pagar`, `admin_fundaciones`, `proyectos`, `evidencias` (rutas `evidencia` y `evidencia_subir`), `declarar` (ruta `declaracion`). **Sólo por línea de órdenes**: `migrar.php`, `limpiar.php`,
`comisiones.php`, `admin.php`.
**Lo que todo el equipo puede**: `yo`, `estado`, `salir`, `fallo`. **Lo que suma cada rol**:
`servidor/permisos.php`.

# 8. Defectos conocidos (lo que hace hoy y no debería)

Al arreglar uno, se borra de aquí.
- La firma de los avisos sigue Standard Webhooks (llave decodificada de `whsec_`); Pey no
  documenta la derivación. Se confirma con el primer aviso real (si falla, se ve en
  `cdi_avisos_pey` como `firma_invalida`).
- `cobros` sólo entrega los últimos 500 (sin paginar).
- La comisión toma también los pagos en `revision` (monto distinto al pedido): se cobra sobre lo que
  de verdad llegó.
- Si se borra una cuenta, sus archivos quedan en `/srv/codi/archivos/<cuenta>/` (hoy sólo las
  pruebas borran cuentas, y limpian también sus archivos).
- No hay correo: la fundación se entera de aprobación, corrección o comisión sólo al entrar.
- Un cobro `pendiente` que vence sólo se ve como `vencido` al leerlo; en la base sigue
  `pendiente` (no hay tarea que lo cierre).
