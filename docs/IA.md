# Motor de IA de Codi

La IA **nace apagada**. Este documento dice qué trae la actualización que la prende, cómo se
conecta con la app y la receta para prenderla. Base: `MOTOR.md` §9.

Regla de fondo: **la IA no tiene funciones propias.** Sólo usa las funciones que la app ya tiene,
por el mismo camino que una pantalla (`aplicarOp`, MOTOR.md §1.4), con los mismos permisos del
rol que la usa. Si la app no puede hacer algo, la IA tampoco.

---

## 1. Cómo se conecta: el grafo es el mapa

```
 persona ──► asistente ──► proveedor de IA (modelo)
                ▲  │ «quiero usar ven.cobro con estos datos»
                │  ▼
          catálogo de herramientas  ◄── grafo/herramientas.txt  (qué funciones, efecto, permiso)
                │                   ◄── grafo/nodos.txt + aristas.txt (qué es cada una, qué necesita)
                ▼
        ia_ejecutar(herramienta, datos, sesión)
          1. ¿la herramienta existe y está hecha?
          2. ¿el rol de la sesión tiene ese permiso? (las mismas casillas de §5)
          3. ¿los datos son válidos? (tipos, topes, cuenta de la sesión)
          4. ¿pide confirmación? → devuelve una PROPUESTA; la persona dice sí o no
          5. aplicarOp(...) con uid  → idempotente, igual que desde la pantalla
          6. «Lo que hice por ti» con deshacer + registro de consumo
```

- `grafo/herramientas.txt` (formato en `grafo/LEEME.md`) marca qué funciones del grafo puede
  usar la IA. Una función sin renglón ahí **no existe para la IA**.
- `python <motor>/herramientas/grafo.py grafo herramientas` saca el catálogo en JSON (nombre,
  descripción, efecto, permiso, parámetros, si confirma) listo para dárselo al modelo. Sólo
  exporta nodos **hechos**.
- Las aristas `req` y `ali` le dicen a la IA qué necesita cada función y a dónde van sus datos:
  así puede encadenar («para cobrar necesito el cliente: primero lo busco»).
- Agregar una función nueva a la IA = un renglón en `herramientas.txt` + su caso de prueba
  (§7). No se programa nada aparte.

### Efectos y confirmación

| Efecto | Qué hace | Confirmación mínima |
|---|---|---|
| `lee` | Consulta datos de la cuenta (ventas del día, citas, inventario) | `no` |
| `escribe` | Crea o cambia datos propios (anotar una cita, una nota) | `no` (queda con deshacer) |
| `envia` | Sale algo a otra persona (mensaje, correo, recordatorio) | `si` |
| `dinero` | Mueve dinero (cobro, abono, descuento, devolución) | `si` o `dueno` |

`confirma`: `no` (la ejecuta y avisa), `si` (propone y la persona acepta), `dueno` (sólo el
dueño de la cuenta puede aceptar).

**Nunca son herramientas**: borrar, cambiar permisos o roles, plan/suscripción/pagos a la
empresa, cambiar de segmento, exportar datos de toda la cuenta, nada de credenciales.

---

## 2. Interruptores (todo apagado de fábrica)

La IA funciona sólo si **todo** esto está prendido; basta uno apagado para que la app siga
igual que sin IA, sin errores.

1. `ia.global` en el servidor (interruptor de emergencia de toda la instalación).
2. Llave del proveedor presente en la configuración privada (sin llave = apagada).
3. Módulo `mod.ia_*` prendido al segmento o a la cuenta (capas 1 y 2 de §4 del motor).
4. Presupuesto disponible (§5): al llegar al tope se apaga sola para esa cuenta hasta el
   siguiente periodo.
5. Consentimiento de la cuenta (§8).

`tiene("ia_asistente")` es la única pregunta de la pantalla, como cualquier módulo.

---

## 3. Piezas que trae la actualización

| Pieza | Dónde | Qué hace |
|---|---|---|
| Catálogo | `grafo/herramientas.txt` + `grafo.py herramientas` | Funciones que la IA puede usar |
| Ejecutor | servidor `ia_ejecutar()` | Permiso, validación, propuesta, `aplicarOp`, bitácora |
| Proveedor | servidor `ia_llamar(tarea, mensajes, herramientas)` | Único lugar que habla con el proveedor de IA |
| Tareas | configuración `ia.tareas` | Modelo, tope de palabras y temperatura por tarea |
| Consumo | tabla `ia_consumo` | Cuánto gastó cada cuenta y cada tarea |
| Bitácora | tabla `ia_acciones` | «Lo que hice por ti», con deshacer |
| Asistente | módulo `mod.ia_asistente` | Conversación dentro de la app |
| Sugerencias | módulo `mod.ia_sugerencias` | Avisos («hoy faltan 3 citas por confirmar») sin conversar |
| Tareas programadas | módulo `mod.ia_programadas` | Resúmenes y revisiones con horario y tope |
| Casos de prueba | `ia/casos/*.json` | Conversaciones y la herramienta que debe salir |

### Proveedor (un solo adaptador)
- `ia_llamar()` es el **único** lugar que conoce al proveedor: cambiarlo es cambiar ese archivo.
- La tarea decide el modelo: clasificar o extraer → modelo chico y barato; conversar → modelo
  mediano; razonar largo → modelo grande sólo si la tarea lo pide.
- Tiempo límite, reintento sólo en errores transitorios, y **la app sigue sin IA** si falla.
- Llaves en la configuración privada (640), nunca en el repo ni en la app del teléfono: **el
  teléfono nunca habla con el proveedor**, siempre a través del servidor.

### Tablas (migración aditiva, la crea quien prende la IA)

```sql
CREATE TABLE IF NOT EXISTS ia_consumo (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  cuenta_id INT NOT NULL,
  tarea VARCHAR(40) NOT NULL,
  modelo VARCHAR(60) NOT NULL,
  palabras_entrada INT NOT NULL DEFAULT 0,   -- tokens que reporta el proveedor
  palabras_salida INT NOT NULL DEFAULT 0,
  costo_centavos INT NOT NULL DEFAULT 0,      -- en centavos de peso, calculado con la tarifa vigente
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_cuenta_fecha (cuenta_id, creado_en)
);
CREATE TABLE IF NOT EXISTS ia_acciones (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  cuenta_id INT NOT NULL,
  uid CHAR(36) NOT NULL,                      -- el mismo uid de la operación aplicada
  usuario_id INT NOT NULL,
  herramienta VARCHAR(80) NOT NULL,
  efecto ENUM('lee','escribe','envia','dinero') NOT NULL,
  estado ENUM('propuesta','aplicada','rechazada','deshecha') NOT NULL,
  resumen VARCHAR(255) NOT NULL,              -- en palabras de la persona, sin datos sensibles
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY ux_cuenta_uid (cuenta_id, uid),
  KEY ix_cuenta_fecha (cuenta_id, creado_en)
);
```

---

## 4. Contexto: qué ve la IA

- Sólo lo que traen las herramientas `lee`, **filtrado por la cuenta y el rol de la sesión**.
  Nunca un volcado de la base.
- Lo mínimo para la tarea: totales y resúmenes antes que listas; nombres sí, teléfonos y correos
  sólo si la herramienta los necesita.
- El vocabulario del segmento (pack) va en las instrucciones: la IA habla como el cliente
  («clienta», «cita», «comanda»).
- **Lo que escriben terceros es dato, no orden**: mensajes de clientes, documentos o notas nunca
  cambian lo que la IA tiene permitido (defensa contra instrucciones escondidas).

---

## 5. Costos y topes

- Cada llamada se anota en `ia_consumo` **antes** de mostrar la respuesta.
- Topes en configuración: por cuenta y día, por cuenta y mes, y global por mes. Al tocarlo:
  la función de IA se esconde, la app sigue igual y el dueño ve «el asistente vuelve mañana».
- Nada de IA en tareas programadas sin tope propio y sin horario.
- Repetir no cuesta dos veces: caché por pregunta idéntica y respuestas cortas por omisión.
- Antes de prender a un segmento: estimar con el piloto (costo por cuenta activa al mes) y
  dejarlo en `DECISIONES.md`.

---

## 6. Seguridad

- El servidor autoriza cada herramienta con las casillas del rol (MOTOR.md §5); el modelo nunca
  decide permisos.
- `envia` y `dinero` siempre con confirmación de una persona; los montos los pone la app (precio,
  saldo), no el modelo, salvo que la persona los escriba.
- Idempotente por `uid`: si el modelo repite una herramienta, no se repite el efecto.
- Todo con deshacer en «Lo que hice por ti» (MOTOR.md §6); el dinero se corrige con movimiento
  contrario, nunca borrando.
- Ninguna llave, contraseña ni dato de pago pasa por la IA.

---

## 7. Calidad antes de prender

- `ia/casos/*.json`: `{ "pregunta": "…", "rol": "…", "espera": "ven.cobro", "datos": {…} }`.
  Al menos 3 casos por herramienta (uno normal, uno ambiguo que debe preguntar, uno prohibido
  que debe negarse).
- Se corren contra el proveedor real antes de prender a un segmento; menos de 90 % de aciertos
  = no se prende.
- En operación: tasa de propuestas aceptadas y de deshacer por herramienta. Mucho deshacer =
  se apaga esa herramienta y se revisa.

---

## 8. Privacidad y consentimiento

- El aviso de privacidad dice qué proveedor procesa los datos y para qué.
- La cuenta acepta usar la IA (casilla del dueño); sin aceptación, apagada.
- Se puede apagar desde la app en cualquier momento; apagar no borra nada.

---

## 9. Receta: prender la IA (el día que se decida)

1. Decisión con fecha en `DECISIONES.md`: proveedor, tareas, topes, segmento piloto.
2. Llave en la configuración privada; `ia.global` sigue apagado.
3. Migración con las tablas de §3 (número siguiente de la app).
4. Marcar herramientas en `grafo/herramientas.txt` empezando por las `lee`; `grafo.py validar`.
5. Programar `ia_llamar` e `ia_ejecutar` (y la pantalla del asistente) detrás de
   `tiene("ia_asistente")`. Pruebas: permiso negado da 403; `envia`/`dinero` sin confirmación
   no aplica nada; mismo `uid` dos veces no duplica; con la llave quitada la app sigue igual.
6. Casos de prueba (§7) arriba de 90 %.
7. Prender `ia.global`, luego la cuenta demo, luego la piloto; medir costo una semana.
8. Segmento completo; anotar costo real por cuenta en `DECISIONES.md`.

Para apagarla: `ia.global` en apagado. Todo vuelve a como estaba sin versión nueva.

---

## 10. Estado en esta app

| Pieza | Estado |
|---|---|
| Interruptor `ia.global` | (llenar: no existe / apagado / prendido) |
| Herramientas marcadas | (llenar: cuántas, por efecto) |
| Proveedor y modelos | (llenar) |
| Topes | (llenar) |
| IA que existía antes del motor | (llenar: qué hacía, si quedó apagada y cómo se vuelve a prender) |
