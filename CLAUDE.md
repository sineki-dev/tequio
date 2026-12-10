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
| Remoto git | (llenar: `servidor` = …) |
| Servidor | (llenar: host, ruta, base, pool) |
| Configuración privada | (llenar: ruta fuera del repo; nunca se imprime) |
| Compilar / publicar la app | (llenar: puente u orden) |
| Desplegar el servidor | (llenar: script) |
| Entorno del servidor | (llenar: ramales del caso en `motor.json → lanzamiento.entorno` y ficha de infraestructura; se monta y se revisa con `python <motor>/herramientas/entorno.py .`, que trae el protocolo vigente) |
| Tareas programadas | (llenar: cron diario de `servidor/limpiar.php --aplicar` y de los respaldos; quién se entera si no corren) |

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
