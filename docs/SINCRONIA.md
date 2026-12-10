# Sincronía de Codi

**Regla del protocolo: sólo se agregan campos.** Nunca se quita ni se cambia el significado de uno.

## Teléfono

- Cada fila lleva `uid` (generado en el teléfono). Triggers anotan cada alta, cambio o baja en
  `sync_pendientes(tabla, uid, op, hecho_en)` salvo que `sync_silencio` tenga una fila.
- Ciclo: **bajar → subir → bajar**, al abrir, al volver la red y cada 60 s con la app abierta sólo
  si hay pendientes. Tandas de hasta 800 filas o 1.5 MB comprimido; máximo 40 vueltas.
- Ligas entre tablas viajan como `uid`; un hijo sin padre espera como huérfano.

## Servidor

- `POST sync_subir {desde, filas[]}` → aplica cada fila **una vez** por `(cuenta_id, uid)`;
  contesta los `uid` aceptados.
- `POST sync_bajar {desde}` → filas cambiadas desde esa marca + `permisos` del rol + `modulos`.
- Conflictos: sumas (inventario, saldos) se suman como movimientos; lo demás gana el más reciente
  por reloj del servidor, y lo perdido queda en bitácora.
- Copias de la base: cada hora (10 últimas + una por día de 7) y antes de «empezar de cero».
- **Horas en UTC en los dos lados**: el teléfono manda `hecho_en` en ISO con Z; el servidor
  (`servidor/base.php`) pone PHP y la sesión de la base en UTC y compara con `sync_hora()`.

## Códigos

| Código | Significa | La app |
|---|---|---|
| 401 | Sesión vencida | Pide entrar; no borra nada |
| 403 | Rol sin permiso | «Eso lo hace el dueño»; no reintenta |
| 409 | Otro aparato empezó de cero | Pregunta qué copia manda |
| 410 | El servidor perdió el rastro | Sube todo de nuevo |
| 423 | Ya no pertenece a la cuenta | Borra lo local con `sync_silencio` |
| 426 | Bajo la versión mínima | Freno de emergencia |

## Tablas que viajan

Una tabla que viaja está en **cuatro** lugares, en el mismo commit: su migración del servidor,
`TABLAS_SYNC` de `servidor/sincronia.php`, `TABLAS_SYNC` de `app/BaseLocal.kt` y esta tabla.

| Tabla | Cómo resuelve conflicto | Desde versión |
|---|---|---|
| `clientes` | Gana el más reciente; lo que pierde queda en bitácora | 0.1 |
