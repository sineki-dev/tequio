# Seguimiento de uso, datos y estímulos de Codi

Base: `MOTOR.md` §11 del motor. Código: `servidor/uso.php`; tablas: `servidor/migraciones/004_uso.sql`;
poda: `servidor/limpiar.php`. Lo declarado aquí es lo que revisa la mesa USO del lanzamiento
(`motor.json → lanzamiento.uso`). **Si cambia el código, cambia este documento en el mismo commit;
si cambia un plazo o un tope, cambia también el aviso de privacidad.**

## 1. Estado

| | |
|---|---|
| ¿Se mide el uso? | (llenar: no / sí, desde AAAA-MM-DD) |
| Candado `uso_aviso_desde` (configuración privada) | (llenar: vacío = no se mide nada / fecha del aviso que lo nombra) |
| ¿Hay estímulos? | (llenar: no / sí, desde AAAA-MM-DD) |
| Candado `estimulos_aviso_desde` | (llenar: vacío = no sale ninguno / fecha del aviso que los nombra) |
| Tablero interno | (llenar: dónde se ve y quién entra) |
| Tareas programadas | (llenar: cálculo diario y envío de estímulos, con su hora local) |

## 2. Qué se guarda y qué no

**Se guarda**: qué día, por qué canal (app o web), con qué versión, qué **parte** de la app se
abrió, cuántas veces y cuántas operaciones salieron bien. Y, contando lo que ya existe, en qué va
cada función para cada cuenta: `nunca`, `vio`, `empezo`, `usa`, `dejo`.

**Nunca se guarda**: lo que se escribió, montos, nombres, teléfonos o correos, lo que se buscó,
la dirección con identificadores, coordenadas ni la dirección de red. Del dinero del negocio,
**cuántas** operaciones, nunca **cuánto**.

**No cuenta como uso**: lo que la app hace sola (sincronía, avisos en segundo plano, revisión de
versión), los ejemplos que siembra el registro, las cuentas de ejemplo y las del equipo.

| Tabla | Qué guarda | Con persona | Plazo |
|---|---|---|---|
| `uso_diario` | Persona, día, canal y parte: veces y guardados | Sí | 13 meses; después queda `uso_mensual` |
| `uso_mensual` | El mes cerrado por parte, canal y plan | No | Se queda |
| `uso_funciones` | Estado de cada función por cuenta | Cuenta | No acumula: se reescribe cada día |
| `estimulos_envios` | Cada estímulo y qué pasó con él | Sí | 13 meses |
| `consentimientos` | Qué aceptó o negó cada quien, y cuándo | Sí | Mientras exista la cuenta (es la prueba) |

(Agregar un renglón por cada tabla nueva que guarde uso, y declararla en `motor.json`.)

## 3. Con qué permiso

- Medir el uso y mandar estímulos son **usos secundarios**: el servicio funciona igual sin ellos.
  El aviso de privacidad los nombra por separado, dice cómo negarse y cuánto se guarda.
- **Candado**: nada corre hasta que la configuración privada trae la fecha del aviso que lo
  nombra, y sólo cuenta quien aceptó ese aviso o uno posterior.
- **Negarse** se hace desde donde la persona usa la app, en cualquier momento, y vale **hacia
  atrás**: se borra lo ya guardado de su uso (`uso_olvidar`). Sus datos de negocio no se tocan.
- **Borrar la cuenta** borra su rastro de uso. **A petición** (derechos de acceso y cancelación):
  (llenar: guion y quién lo corre).
- Datos de dinero o de salud de las personas: sólo con consentimiento expreso, y fuera del seguimiento de uso.

## 4. Qué cuenta como «la usa»

| Estado | Regla |
|---|---|
| `nunca` | Nunca abrió esa parte |
| `vio` | La abrió y no ha registrado nada |
| `empezo` | 1 o 2 registros |
| `usa` | 3 o más, el último en los últimos 30 días (lo que se configura una vez cuenta con tenerlo) |
| `dejo` | La usó y lleva más de 30 días sin registrar nada |

Catálogo de funciones: `USO_FUNCIONES` en `servidor/uso.php`. **Una función nueva agrega su
renglón en el mismo commit.** (Llenar: lista de funciones y de dónde se cuenta cada una.)

Etapa de la cuenta (si se usa): nueva (menos de 7 días), arrancando, activa, en riesgo (de 8 a
21 días sin entrar), dormida (más de 21).

Funciones que se siguen (`USO_FUNCIONES`): `clientes`, `cobros` (donativos), `banco` (CLABE) y
`fundacion` (perfil; se configura una vez). El directorio y donar son públicos: no se mide a
quien dona.

## 5. Lo que sale del equipo

Nada de esto se enseña fuera sin decisión con fecha en `DECISIONES.md`.

- Tablero interno: sólo conteos; sin nombres, correos ni teléfonos.
- Cada número publicado viene de **un mínimo de cuentas** ((llenar: 3 en lo interno; 5 por zona;
  10 si lleva dinero)), ninguna cuenta pesa más de la mitad, el dinero va como mediana y rango,
  redondeado (montos a 50, promedios a 5), y las zonas son gruesas (ciudad o estado, nunca colonia).
- Lo que se junta entre cuentas (catálogos, bancos de productos): sin de quién salió; nada aparece
  hasta que varias cuentas lo tienen; fotos sin datos del aparato ni del lugar y sin personas.
- Precios de un negocio nunca se le enseñan a otro.

## 6. Estímulos (consejos para usar más la app)

Nacen apagados. Cuando se prendan:

- **Renglones fijos** de un catálogo revisado por una persona. Sin IA (si un día la lleva, por `docs/IA.md`).
- Sólo de funciones que **su plan trae** y **su rol administra**. Sin montos, nombres de
  clientes, precios ni planes. No venden.
- **Topes** por persona: 1 cada 3 días, 2 por semana, 6 al mes; de 10 a 18 h de su hora, lunes a
  sábado; correr el envío dos veces no manda dos (`estimulo_puede`).
- **«Este no»** y ese no vuelve. Tres ignorados seguidos: descansa un mes.
- Se **apagan por separado**, sin apagar los avisos del negocio, desde donde la persona usa la app.
- A quien dejó de entrar sólo se le invita a volver.
- Se mide: enviado, visto, tocado, descartado y si usó la función en los 14 días siguientes. Un
  estímulo que no sirve o que muchas descartan se reescribe o se quita.
- Promociones propias: cada mensaje dice cómo dejar de recibirlas; nada de terceros.

| Clave | Función | Sale cuando | Para quién | Texto |
|---|---|---|---|---|
| (llenar) | | | | |

## 7. Compromisos del aviso que dependen de esto

Cada renglón del aviso de privacidad sobre el uso, con dónde lo cumple el código y qué prueba lo revisa.

| Compromiso | Dónde se cumple | Prueba |
|---|---|---|
| (llenar: «el detalle se guarda 13 meses») | `servidor/limpiar.php` | (llenar) |

## 8. Antes de prender (medición o estímulos)

- [ ] El aviso de privacidad publicado lo nombra, con su fecha; la ficha de la tienda dice lo mismo
- [ ] Candado puesto con esa fecha; con el candado vacío se probó que no sale ni se guarda nada
- [ ] Negarse probado: deja de contar y borra lo anterior
- [ ] Poda programada y probada con filas viejas
- [ ] Cobertura: ninguna pantalla sin parte asignada, ninguna tabla del negocio sin función
- [ ] (Estímulos) catálogo leído completo por el dueño; topes y horario probados; interruptor donde la persona usa la app
- [ ] Mesa USO del lanzamiento cerrada (`lanzar.py . encargo USO`)
