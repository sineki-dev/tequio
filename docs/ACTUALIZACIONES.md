# Cómo se actualiza Codi

Lema: **cada actualización es una mejora**, sin molestar al usuario.
Servidor: `servidor/versiones.php`. App: (archivo de actualización).

## Capas

| # | Capa | Quién la dispara | ¿Molesta? |
|---|---|---|---|
| 1 | Módulo por segmento (`MODULOS_SEGMENTO`) | Configuración + despliegue | No |
| 2 | Módulo por cuenta (tabla `modulos_cuenta`) | Una fila | No |
| 3 | Actualización automática de la tienda | La tienda | No |
| 4 | Descarga flexible dentro de la app | La app (días sin actualizar o bajo la recomendada) | Poco |
| 5 | Freno de emergencia (`APP_VERSION_MINIMA`) | Configuración | Sí: sólo error grave |
| 6 | Novedades (`APP_NOVEDADES`) | Al abrir tras actualizar, una vez | Un cuadro |

## Receta

1. Código nuevo **apagado** (`tiene("x")`); `APP.md` y grafo en el mismo commit.
2. `versionCode`/`versionName` arriba; publicar.
3. `APP_VERSION_RECOMENDADA` al nuevo `versionCode`; novedad con su `modulo`.
4. Piloto (capa 2) → segmento (capa 1).
5. Si sale mal: apagar. Sólo si es grave: subir la mínima.

## Reglas

- Nunca interrumpir la operación principal; el freno se revisa al volver a la app.
- Datos primero: esquema idempotente y versión de la base local arriba.
- Versiones mezcladas: la API sólo agrega campos.
- Módulo desconocido se ignora.
- Tren semanal; parche sólo si algo urgente se rompe.
- Teléfono callado: avisos de respaldo (24 h / 3 d / 7 d con cambios sin subir) y de mejoras
  (14 d / 30 d sin hablar con el servidor); plazos ajustables desde el servidor.

## Historial de versiones

| Versión | versionCode | Fecha | Qué trajo |
|---|---|---|---|
| 0.1 | 1 | 10 dic 2026 | Base del motor |
