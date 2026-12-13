# Decisiones del producto

Cada decisión con **fecha** y quién la tomó. La más nueva manda; si reemplaza a otra, se dice
cuál. No se borran: se marcan como reemplazadas.

## 10 dic 2026 — La app nace con el motor de Sineki
Base lógica del motor v1.6: núcleo + segmentos en packs, todo en el binario y prendido desde el
servidor, local primero, roles por lista blanca, actualizaciones en seis capas.

## 10 dic 2026 — Fernando: «fondeadora» CoDi que reemplaza a Taro
- **Reemplaza a Taro** (Hackatón México 2026): «ya no será Taro». Taro no se borra; su servicio
  `taro-dev` se apaga y su código queda en `/srv/taro` y en `B:\Apps\HACKATON\taro`.
- **Web y app móvil**, montada en el server Ubuntu **fulldi** desde el primer día.

## 10 dic 2026 — Fernando: proveedor Pey
«Será con infra de Pey, ya me aprobaron la cuenta bancaria.» La API de Pey genera los mensajes
de cobro CoDi (QR y push) y avisa por webhook. Sin sandbox: se prueba en producción con $0.01.

## 10 dic 2026 — Fernando: cobros SIN custodia
Codi genera el cobro CoDi y concilia; **el dinero va directo del banco de quien paga a la CLABE
de la cuenta**. Codi no guarda saldos de nadie (el saldo que se ve es informativo: lo cobrado).
Por qué: custodiar fondos de usuarios es actividad de IFPE (Ley Fintech art. 22, sin umbral de
monto) y hacerlo sin autorización tiene pena de prisión (art. 124). Opciones descartadas por
ahora: fondear préstamos (crowdfunding/SOFOM) y monedero con saldo (IFPE o socio regulado).

## 10 dic 2026 — Fernando: nombre provisional «Codi» en codi.fulldi.com
«Fondeadora» es el nombre corto de una SOFIPO que ya participa en el SPEI: no se usa. El
nombre definitivo y el dominio los decide Fernando después. Ojo: «CoDi» es la marca de Banxico;
el nombre final no debe sugerir que la app es de Banxico ni una entidad autorizada
(Ley Fintech art. 129).

## 10 dic 2026 — Fernando: se reusa la llave de Pey de Taro
La llave y el secreto del webhook de Taro se movieron (sin imprimirlos) a la configuración
privada de Codi; `taro-dev` se apaga. **Codi arranca en modo simulado**: pasar a producción
(dinero real) lo autoriza Fernando, después de apuntar el webhook de esa llave en el portal de
Pey a `https://codi.fulldi.com/api/webhook_pey.php` y de la prueba de $0.01.

## 10 dic 2026 — Fernando: es fondeo de proyectos con recompensa (corrige «cobros»)
«La gente sube proyectos y el público fondea; yo genero los cobros con Pey pero llega a los
founders directo.» Reemplaza la lectura de «cobros de un negocio» del mismo día (el motor de
cobro CoDi sin custodia se queda: cambia el dominio).
- El público recibe **recompensa** (no participación, intereses ni regalías): así no es
  financiamiento colectivo reservado a una IFC (Ley Fintech art. 15-16).
- Cada founder registra su CLABE en Pey; cada aportación es un cobro CoDi dirigido a esa CLABE.
- **Fernando aprueba** cada proyecto antes de que se publique (CoDi no tiene contracargos).
- La app se publica al canal privado de **DeviceBridge** como las demás (sin descarga pública).

## 10 dic 2026 — PROPUESTA (pendiente de Fernando): «todo o nada» sin custodia
Problema: con CoDi el dinero llega directo al founder, así que no se puede retener hasta saber
si el proyecto llegó a la meta, y las recompensas dependen de llegar.
Propuesta:
1. Durante la campaña el público hace una **promesa** (monto + recompensa, celular y correo
   verificados). No se mueve dinero.
2. **Al llegar la meta en promesas** se manda a cada quien su cobro CoDi al celular, con 72 h y
   dos recordatorios. La recompensa sólo se gana pagando.
3. La campaña sigue abierta hasta su fecha; lo que se prometa después se cobra al momento.
4. Al cierre, **éxito = pagado ≥ meta**. Se ven aparte «prometido» y «pagado».
5. Si al cierre lo pagado no llega: el founder elige **entregar con lo juntado** o **devolver por
   SPEI** en 5 días hábiles (obligación en sus términos; Codi lleva la lista y las claves de
   rastreo).
6. Quien promete y no paga queda marcado: su siguiente promesa se paga al momento.
Reemplazaría a «se queda con lo que juntó» del mismo día.

## 10 dic 2026 — Fernando: modelo de negocio (llegó desde otra sesión; él dijo «Sí» a pasarlo tal cual)
Sus palabras: «en vez de % sería una cuota fija por inscripción... y por largar plazos... porque
no podemos retener dinero» y «una calculadora según su meta... la investigación y aprobación de
proyectos será con IA; aprovechamos para cobrar por investigación o no se lanza investigación
hasta que no paguen cuota».
1. **Sin retener dinero ni % sobre lo recaudado.** Las aportaciones van directo a la CLABE del
   founder; Codi sólo cobra sus cuotas, con cobros CoDi aparte a la cuenta propia de la plataforma.
2. **Calculadora de cuota por rango de meta × plazo** (ejemplo: hasta 10k / 10–50k / 50–200k /
   +200k; 30, 60 o 90 días, más barato por día a mayor plazo). Precio visible antes de
   registrarse. Subir de meta = pagar la diferencia al siguiente rango; más días = venta
   adicional. Nivel gratis o barato con tope de meta y días para campañas chicas.
3. **Revisión con IA cobrada antes, en dos pasos**: (a) cuota de revisión chica, no reembolsable;
   sin ese pago no arranca la investigación (identidad, documentos, coherencia, señales de
   fraude); (b) si se aprueba, cuota de publicación según la calculadora, menos lo ya pagado.
   Rechazo: motivos por escrito y una corrección gratis. Así no hay devoluciones.
4. **La IA no rechaza sola**: aprueba casos claros; rechazos y dudosos los confirma una persona
   (Fernando). Es la primera IA de Codi: se prende por el camino de `docs/IA.md` (motor §9).
5. **Identidad formal**: INE/CURP y CLABE a nombre del founder, con proveedor formal o lo que
   ofrezca Pey; no sólo IA leyendo fotos.
6. Extras opcionales: destacado, página con marca, recibos para aportantes, quitar la marca y
   propina voluntaria a la plataforma (cobro CoDi aparte).

**Pendiente de validar con abogado (Fernando):** que el apoyo sea sin retorno financiero
(donativo o recompensa en especie; con rendimiento, participación o regalías es financiamiento
colectivo de la Ley Fintech y requiere autorización de la CNBV), que lo que Pey confirmó por
correo cubre este uso, y el tratamiento fiscal (aportaciones al founder; cuotas de Codi
facturadas).

## 10 dic 2026 — Fernando cancela Codi
«No veo forma fácil de garantizar el proceso, cancela esto.» Sin pagos a cuenta de terceros no hay forma simple de condicionar las recompensas a la meta: las promesas no se cumplen y el depósito en garantía requiere un socio regulado. Se detiene el desarrollo. No se borró nada: el código, el servidor y el canal de DeviceBridge quedan como están hasta que Fernando diga qué apagar.

## 10 dic 2026 — Fernando: Codi renace como directorio de fundaciones con donativos por CoDi
Reemplaza el fondeo de proyectos (cancelado arriba). «Lo mismo pero sólo para fundaciones y que
sean donaciones; un directorio de fundaciones y la opción de donar con CoDi; transacciones
directas; sólo cuentas bancarias de personas morales tipo A.C.»
- **Donativo directo**: del banco de quien dona a la CLABE de la fundación por CoDi (Pey). Codi
  no custodia ni retiene; un donativo no depende de metas, así que no hay nada que garantizar.
- **Sólo personas morales sin fines de lucro**; para arrancar, **sólo donatarias autorizadas del
  SAT** (recomendación aceptada al pasar a precios; ampliar a cualquier A.C. es otra decisión).
  La CLABE debe estar a nombre de la fundación (RFC de la persona moral).
- Mensaje permitido: «pago directo con CoDi, llega íntegro a la fundación». No se insinúa
  respaldo de Banxico ni se usa su logo fuera de sus reglas.
- **Cobro de Codi** (a la cuenta propia de la plataforma, cobros CoDi aparte, nunca de los
  donativos): **inscripción única de $1,500 MXN, no reembolsable y no abonable**, que paga la
  verificación (sin pago no se revisa), **más 1% mensual de lo recibido** el mes anterior; si no
  recibió nada, no paga. Cobro el día 1; **a los 10 días sin pagar se pausa su botón de donar**
  hasta que pague. No se decidió lugar gratis para las primeras fundaciones (no hay).
- Fernando aprueba cada fundación antes de que salga en el directorio.
- Pendiente con abogado: que Pey cubra este uso, LFPIORPI (la obligación de donativos es de la
  fundación; reforma de agregadores en discusión), y CFDI mensual de la comisión (las donatarias
  pueden gastar hasta 5% en administración).

## 10 dic 2026 — Fernando: proyectos con meta y rendición de cuentas pública
«Sigue construyendo con opción de donación directa y lo que hicimos de proyectos con metas, y
opción de subir pruebas, evidencia fotográfica o enlazar videos, y se acepta como un juramento
de que se usó para lo que era; se pueden adjuntar facturas, recibos, etc. para que sea auditable
para el público.»
- Una fundación publicada abre **proyectos con meta**. El donativo a un proyecto llega directo a
  su CLABE como cualquier otro; **la meta es informativa** (se queda con lo que junte; no hay
  «todo o nada», que se descartó por no poder garantizarse sin custodia).
- **Evidencias públicas**: fotos (se les quitan los metadatos), videos enlazados, facturas,
  recibos y documentos en PDF, con el monto que amparan. No se borran: se retiran con motivo y el
  retiro también es público.
- **Declaración bajo protesta de decir verdad** firmada por quien representa a la fundación:
  fija lo recibido, lo ejercido y la huella de las evidencias vigentes. No se edita.
- Decidido por la sesión (ajustable por Fernando): un proyecto nuevo no necesita aprobación
  (la fundación ya está verificada; un administrador puede ocultarlo con motivo); si un proyecto
  cerrado con donativos pasa **60 días sin declaración**, no se abre otro y el público ve
  «rendición de cuentas pendiente».
- Pendiente con abogado: alcance real de la declaración ante el público (no es ante autoridad) y
  datos personales de terceros en facturas y fotos (LFPDPPP).

## 10 dic 2026 — Fernando: campañas especiales y fondos oficiales
«Campañas especiales o eventos reconocidos como donaciones al Teletón o en desastres naturales a
los fondos oficiales.»
- Un administrador de Codi crea **campañas** de tipo *emergencia* (desastre) o *evento especial*.
  La campaña **no recibe dinero**: agrupa proyectos de fundaciones ya verificadas (cada donativo
  va directo a la CLABE de esa fundación, con su rendición de cuentas) y suma lo recibido.
- **Fondos oficiales** (gobierno, Cruz Roja, el Teletón…) aparecen sólo como **enlace a su página
  oficial**, revisada por el administrador: ahí se dona; Codi no cobra, no recibe y no cuenta esos
  donativos. Codi **nunca cobra a nombre de otra organización**: si el Teletón o la Cruz Roja
  quieren recibir por Codi, se registran y verifican como cualquier fundación.
- Cada campaña puede marcarse **sin comisión** (la casilla viene marcada al crearla): lo donado
  a sus proyectos no entra a la base del 1%. La inscripción de $1,500 no cambia. **Confirmado por
  Fernando el 10 dic 2026**: «Sí, sin comisión» (las campañas de emergencia van sin su 1%).
- Decidido por la sesión (ajustable por Fernando): las fundaciones se suman solas con un
  proyecto; el administrador puede sacar uno con motivo.
- Pendiente: usar el nombre o logo de terceros (marca registrada) sólo con su permiso; en
  desastres, revisar con abogado los avisos que exige Profeco/SAT sobre colectas.

## 11 dic 2026 — Fernando: portada más bonita, mapa y fundaciones de ejemplo
«La página está bien culera: ponle un mapa y simula fundaciones inventadas. ¿La app es para la
fundación o para la persona? La persona debería poder hacer una donación simple sin tener app.»
- Portada nueva con mapa de México y tarjetas por causa. Se dona **sin app y sin registro**
  desde la web: QR en computadora, solicitud al celular en teléfono; se confirma en la app del
  banco. La portada lo dice en tres pasos.
- Decidido por la sesión (ajustable por Fernando): las fundaciones inventadas llevan
  `ejemplo = 1`, insignia «Ejemplo» y aviso de ficticia; sólo se ven con Pey en simulado, nunca
  reciben con dinero real ni generan comisión. El mapa usa mosaicos de OpenStreetMap.
- **La app Android es sólo para fundaciones** (Fernando: «Sí, sólo fundaciones»). App 0.6: se
  quitan directorio, campañas y donar; quien dona usa la web.

## 11 dic 2026 — Fernando: colores nuevos, proyectos tipo fondeo y fotos
«Mejora la web, cambia los colores; funciona con cuentas fijas (el registro normal) pero también
como si las fundaciones crearan proyectos de fondeadora, proyectos especiales con metas; pon fotos
con Seedream de fal, 6 imágenes por cada imagen que mandes hacer, para ahorrar.»
- Se queda la cuenta fija de la fundación (donativo general) y sus proyectos con meta pasan al
  frente de la portada como fondeo: foto, recibido de la meta, porcentaje y lo que falta. Sigue sin
  «todo o nada»: el donativo llega directo y la fundación se queda con lo que junte.
- Fotos de portada para fundación y proyecto (la sube la fundación; reemplazable). Paleta violeta
  con acento rosa.
- Fotos de ejemplo: Seedream 5.5 en fal, hojas de 6 viñetas ($0.0405 cada una, 5 hojas ≈ $0.20),
  con la llave `fal:tadan` que Fernando autorizó para esto el 11 dic 2026.

## 12 dic 2026 — Fernando: modo claro y evidencias de ejemplo
«Hazle light mode y algunas evidencias de ejemplo.»
- La web abre en claro siempre (ya no sigue al sistema); el oscuro queda en un botón de la barra.
- Seis proyectos de ejemplo traen foto de avance (Seedream, una hoja de 6 ≈ $0.04 con `fal:tadan`)
  y una factura PDF que dice «DOCUMENTO DE EJEMPLO - FICTICIO, sin validez fiscal»; dos de ellos
  traen la declaración bajo protesta firmada por una representante ficticia.

## 12 dic 2026 — Fernando: el nombre público es Tequio
«Codi» se parecía demasiado a CoDi (marca de Banxico); «Sumamos» está registrada en la clase 45.
Fernando eligió **Tequio** (trabajo comunitario de los pueblos, sobre todo de Oaxaca) y pidió logo.
- Búsqueda informativa en Marcanet 2.0 (12 dic 2026, clases 9, 35, 36, 42 y 45): «TEQUIO» clase 45
  (exp. 1264636) venció el 10/04/2022; «TEQUIO» clase 35 (exp. 1734109) venció el 08/04/2026 (podría
  renovarse en el periodo de gracia); el IMPI trata «trabajo comunitario» como parte no protegida.
  Parecidas en otros giros: TECKIO (36, 42), TEKIO (35, 42). Antes de registrar: abogado de marcas.
- Sólo cambia lo que ve la gente; los nombres internos (Codi, cdi_, dominio) se quedan.
- Logo (12 dic 2026): Fernando no quiso el degradado («parece de Insta»); eligió la variante B
  (blanco con violeta) en claro y la E (noche y rosa) en oscuro.

## 12 dic 2026 — Fernando: dinero real en la demo y dominio tequio.fulldi.com
«Cambia a producción» y «cambia todo al sub tequio.fulldi.com».
- Pey pasa a **producción**. La fundación ficticia de demostración («Raíces Comunitarias») recibe
  donativos reales en la CLABE de Fernando, titular de las llaves (reglas del hackatón §7.3), para
  que el jurado y él prueben una transacción real. Su página avisa que el dinero llega al
  desarrollador, no a una fundación. Esto reemplaza la regla anterior «ficticia: nunca con dinero
  real»: ahora decide la CLABE (las del simulador no cuentan), no la marca de ejemplo.
- Las demás fundaciones ficticias se siguen enseñando marcadas «Ejemplo», sin poder recibir.
- Las pruebas automáticas y las sembradoras se niegan a correr si el entorno no está en simulado.
- La casa es https://tequio.fulldi.com; codi.fulldi.com sólo atiende `/api/` (webhook y apps ≤0.8)
  y redirige lo demás. Los nombres internos (codi, cdi_) se quedan.
