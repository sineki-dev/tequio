# Codi — guía para sesiones de trabajo

Todo en **español**: código, comentarios, UI y documentación.
Creada con el motor de apps de Sineki (10 dic 2026). La base lógica (arquitectura, sincronía,
actualizaciones, roles) está en el motor; aquí sólo lo propio de esta app.

Antes de cambiar algo, lee lo que aplica:
- Qué hace la app **hoy**, función por función: `docs/APP.md` (quien cambie la app lo
  actualiza en el mismo commit, con el grafo).
- Lo que falta por segmento y su prioridad: `docs/FALTANTES.md`. Ideas que no se hacen ahora:
  `docs/IDEAS.md` (anótalas, no las construyas).
- Decisiones del dueño del producto, con fecha: `docs/DECISIONES.md`.
- Cómo se construye un módulo y su lista de seguridad: `docs/MODULO.md`.
- Cómo se actualiza y cómo se prende algo nuevo: `docs/ACTUALIZACIONES.md`.
- Protocolo de sincronía: `docs/SINCRONIA.md`.
- Motor de IA (nace apagado; qué trae y cómo se prende): `docs/IA.md`. No se agrega IA fuera
  de ese camino.
- Qué se mide del uso, con qué permiso, cuánto se guarda y cómo son los estímulos: `docs/USO.md`
  (nacen con candado; no se mide ni se manda nada fuera de ese camino).
- Funciones y módulos: `grafo/` (consultas puntuales con `grafo.py`, no leer completo).

## Dónde vive

| | |
|---|---|
| Remoto git | `servidor` = `fulldi:/srv/codi/repos/codi.git`, rama `dev` |
| Servidor | fulldi (Ubuntu 24.04 compartido): `/srv/codi/dev`, base MariaDB `codi_dev`, pool `codi-dev`, https://tequio.fulldi.com (codi.fulldi.com sólo atiende `/api/` y redirige lo demás). Ficha: `docs/INFRAESTRUCTURA.md` |
| Configuración privada | `/srv/codi/privado/config.json` (640, nunca se imprime): base, sal y Pey (`modo`, llave, secreto) |
| Compilar / publicar la app | En fulldi (SDK 36 en `/opt/android-sdk`, Gradle 8.11.1 en `/opt/gradle`, Java 21): `git push servidor dev` y `ssh fulldi bash /srv/codi/dev/despliegue/compilar-app.sh publicar` y luego, desde la PC, `bash despliegue/publicar-bridge.sh` → canal privado de DeviceBridge (proyecto `codi`, como las demás apps) |
| Desplegar el servidor | `git push servidor dev` y `ssh fulldi bash /srv/codi/dev/despliegue/desplegar.sh` |
| Entorno del servidor | Ramales `web, movil, compartido, correo, cobra, debian, ip-cambiante`; `python B:/Apps/SINEKI/motor-apps/herramientas/entorno.py .` |
| Tareas programadas | `/etc/cron.d/codi` como usuario `codi`: comisiones y cierre de proyectos 07:05 UTC, poda 09:30 UTC, respaldo 09:45 UTC y archivos de evidencias 09:50 UTC; alerta si no corren: pendiente |

## Lo propio de Codi

- **Es un directorio de fundaciones con donativos directos por CoDi** (DECISIONES 10 dic 2026).
  Codi cobra inscripción ($1,500) y 1% mensual con cobros CoDi aparte a su propia CLABE; nunca
  descuenta de un donativo. Lógica en `servidor/fundaciones.php`.
- **Proyectos con meta y rendición de cuentas pública** (`servidor/proyectos.php`): evidencias
  (fotos sin metadatos, videos enlazados, PDF) que nunca se borran, sólo se retiran con motivo, y
  declaración bajo protesta. Los archivos viven fuera de la web y sólo los entrega `api/archivo.php`.
- **Sin custodia**: Codi nunca recibe ni guarda dinero de terceros; genera cobros CoDi y concilia. Cualquier
  función que haga que el dinero pase por Codi o que guarde saldo de usuarios es otra decisión
  de Fernando (IFPE, Ley Fintech) y no se construye sin ella.
- **Pey sólo en `servidor/pey.php`**. Modo `simulado` por omisión; pasar a `produccion` (dinero
  real) sólo con Fernando. Pey no tiene sandbox.
- **Todo aviso de Pey se verifica y se consulta de vuelta** antes de creerse.
- Pruebas de punta a punta: `pruebas/recorrido.sh` y `pruebas/fundaciones.sh` (ver la ficha).

## Reglas

- **Grafo**: toda función, módulo o plan nuevo se da de alta en `grafo/` con `req`/`ali`/`inc`;
  luego `grafo.py validar`. Antes de construir para un segmento: `grafo.py reuso <familia>`.
- **Segmentos son configuración**: un segmento nuevo es un pack en `segmentos/`; lo que un pack
  no puede expresar pasa por `docs/MODULO.md`.
- **Todo nace apagado** detrás de `tiene("x")`, se prende por cuenta piloto y luego por segmento.
- **Migraciones**: numeradas, aditivas, idempotentes; **nunca se edita una ya aplicada**.
  Respaldo antes de aplicar.
- **El servidor autoriza** (lista blanca por rol y casillas); la pantalla sólo esconde. Toda
  consulta de cliente filtra por su cuenta. SQL preparado, salida escapada.
- **Toda ruta empieza por `servidor/base.php`** (UTC, errores al registro, conexión) y luego o
  autoriza (`api_autorizar`) o se declara pública con su límite (`ruta_publica`).
- **Una tabla que crece sola** entra a `servidor/limpiar.php` con su plazo en el mismo commit.
- **Una función nueva se mide desde que nace**: su renglón en `USO_FUNCIONES` (`servidor/uso.php`), su
  `uso_apuntar()` en la ruta y su línea en `docs/USO.md`. Del uso se guarda qué parte y cuántas
  veces; nunca el contenido.
- **App**: cada cambio sube `versionCode`/`versionName`; la API sólo agrega campos.
- **Git**: antes de trabajar `git pull --rebase`; al terminar commit en español y `git push`.
- Verificar en claro, oscuro y ancho de celular antes de dar algo por terminado.
- Revisión del motor: `python <motor>/herramientas/revisar.py .` antes de cerrar un encargo.
- **Antes de lanzar** (app nueva, segmento nuevo, cobro nuevo): `python <motor>/herramientas/lanzar.py .`
  hasta que diga «SE LANZA». El expediente vive en `lanzamiento/` (ver su `LEEME.md`); las mesas
  de expertos y sus reglas, en `LANZAMIENTO.md` del motor.
- Nada se publica ni se envía a clientes sin el visto bueno del dueño.
