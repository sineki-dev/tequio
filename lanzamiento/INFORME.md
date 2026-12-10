# Informe de lanzamiento

Lanzamiento de Codi · versionCode 1 · 10 dic 2026  
Código: commit 899cd34 · 2 archivos sin guardar  
Aplica: cobra sí · notificaciones no · panel_web sí · equipo sí · correo no · tienda apk · estimulos no  

## Veredicto

**NO SE LANZA: 55 bloqueos y 190 altos sin cerrar (25 mejoras abiertas)**

Sigue: arregla lo automático que falla y vuelve a correr (ronda 1).

| Gravedad | Abiertos | Cerrados | Total |
|---|---|---|---|
| B | 55 | 18 | 73 |
| A | 190 | 32 | 222 |
| M | 25 | 13 | 38 |

## Lo que frena el lanzamiento (B)

| Control | G | Estado | Qué pide | Detalle |
|---|---|---|---|---|
| DAT-10 | B | PEND. | Un respaldo del servidor se restauró de verdad en una copia y la app abrió con esos datos | Cómo: Restaurar el último respaldo en una base aparte, apuntar una app de prueba, comparar tres totales |
| DAT-11 | B | PEND. | Un cobro mal hecho se corrige con movimiento contrario, motivo y quién; nunca se edita ni se borra | Cómo: Cobrar, corregir, y ver los dos movimientos en el reporte y en el servidor |
| DAT-12 | B | PEND. | Los totales cuadran al centavo entre pantalla, reporte, CSV y servidor | Cómo: Día de prueba con 30 operaciones raras (descuento, devolución, abono, propina); sumar a mano |
| DAT-14 | B | PEND. | La misma operación enviada dos veces se aplica una sola vez | Cómo: Repetir a mano la misma petición con el mismo uid; el saldo no cambia |
| SIN-01 | B | FALLA | La app sabe qué hacer con cada código del protocolo: 401, 403, 409, 410, 423 y 426 | la app no menciona el código 403; la app no menciona el código 409; la app no menciona el código 410; la app no menciona el código 426 |
| SIN-10 | B | PEND. | Humo sin red: abrir, capturar y cobrar en modo avión; al volver la red sube sin duplicar | Cómo: Modo avión, 10 operaciones, red, contar filas en el servidor |
| SIN-11 | B | PEND. | Matar la app a media subida no duplica ni pierde | Cómo: Forzar cierre durante la sincronía con 200 pendientes; contar |
| SIN-12 | B | PEND. | Dos aparatos sin red editan lo mismo: gana el más reciente y lo que pierde queda en bitácora | Cómo: Editar el mismo cliente en dos teléfonos; revisar bitácora |
| SEG-23 | B | FALLA | Los avisos del proveedor de pagos verifican firma y vuelven a consultar antes de creer | servidor/rutas/webhook_pey.php: no veo que vuelva a consultar al proveedor |
| SEG-30 | B | PEND. | El servidor no entrega archivos delicados (.git, .env, configuración, guiones) | corre con --red o contesta en el acta |
| SEG-40 | B | PEND. | Una cuenta no ve ni cambia datos de otra | Cómo: Dos cuentas; con el token de A pedir, cambiar y borrar ids y uids de B en cada ruta |
| SEG-41 | B | PEND. | Un rol sin permiso recibe 403 en cada ruta prohibida, aunque la arme a mano | Cómo: Token de cajero y de ayudante contra todas las rutas de dueño y gerente |
| SEG-42 | B | PEND. | Sin token o con token vencido, alterado o de otra app, toda ruta privada contesta 401 | Cómo: Recorrer las rutas con token vacío, viejo y cambiado en una letra |
| SEG-43 | B | PEND. | Fuerza bruta frenada: 20 intentos seguidos de entrada, código o recuperación se bloquean | Cómo: Guion de 20 intentos; ver bloqueo y que se levante solo |
| PRI-01 | B | FALLA | Aviso de privacidad, términos, liga para borrar la cuenta y correo de soporte están declarados | motor.json → lanzamiento.url_privacidad vacío (aviso de privacidad); motor.json → lanzamiento.url_terminos vacío (términos); motor.json → lanzamiento.url_borrar_cuenta vacío (liga para borrar la cuenta); motor.json → lanzamiento.correo_soporte vacío |
| PRI-02 | B | FALLA | La app enseña el aviso de privacidad y los términos | la app no menciona el aviso de privacidad; la app no menciona los términos |
| PRI-03 | B | FALLA | La cuenta se puede borrar desde la app | no encuentro «borrar mi cuenta» en la app |
| PRI-10 | B | PEND. | Las ligas legales abren por https | corre con --red o contesta en el acta |
| PRI-20 | B | PEND. | El aviso de privacidad dice quién es el responsable, qué datos, para qué, con quién se comparten y cómo ejercer derechos | Cómo: Texto revisado y aprobado por el dueño, con fecha |
| PRI-21 | B | PEND. | Los términos dicen precio, renovación, cancelación, reembolso, qué pasa con los datos al irse y a quién reclamar | Cómo: Texto revisado y aprobado por el dueño, con fecha |
| PRI-22 | B | PEND. | El aviso y los términos se aceptan antes de crear la cuenta y queda guardado cuándo y qué versión | Cómo: Crear cuenta y ver el registro de la aceptación |
| PRI-23 | B | PEND. | Borrar la cuenta borra de verdad (o deja sólo lo que la ley obliga) y dice en cuánto tiempo | Cómo: Borrar una cuenta de prueba y buscar sus filas a los plazos dichos |
| USO-10 | B | PEND. | Con el permiso en «no», no se guarda ni se manda nada del uso de esa persona | Cómo: Negarse, usar la app diez minutos y contar sus filas en cada tabla de uso |
| USO-11 | B | PEND. | Negarse borra también lo que ya se había guardado de su uso, sin tocar los datos de su negocio | Cómo: Cuenta con historia: negarse y contar filas de uso (cero) y de negocio (las mismas) |
| USO-12 | B | PEND. | Borrar la cuenta borra su rastro de uso en el plazo que dice el aviso | Cómo: Borrar una cuenta de prueba, cumplir el plazo y buscar su número en cada tabla de uso |
| USO-20 | B | PEND. | Se guarda cuándo, desde dónde y qué parte se usó; nunca la dirección con identificadores, lo que se buscó ni el cuerpo de la petición | Cómo: Leer la función que apunta el uso y cada columna que llena |
| USO-30 | B | PEND. | El aviso de privacidad nombra cada uso secundario (estadísticas, consejos, estudios, promociones), dice cómo negarse y cuánto se guarda, y cada compromiso es cierto hoy | Cómo: Aviso contra docs/USO.md, renglón por renglón, con fecha |
| ACT-02 | B | FALLA | Fuera de la tienda hay liga de descarga definida | APP_APK_URL vacío o sin https |
| ACT-10 | B | PEND. | Freno de emergencia: subir la mínima en una copia hace que la app pida actualizar; bajarla la suelta | Cómo: Probar en copia; nunca a media operación |
| ACT-11 | B | PEND. | Apagar un módulo desde el servidor lo esconde en minutos, sin versión nueva, y los datos esperan | Cómo: Apagar por cuenta y por segmento; volver a prender |
| ACT-12 | B | PEND. | Actualizar desde cada versión que exista en manos de alguien conserva todos los datos | Cómo: Instalar la vieja con datos, actualizar encima, comparar |
| ACT-13 | B | PEND. | Misma firma que la versión anterior: se instala encima sin desinstalar | Cómo: Instalar encima de la publicada |
| EXP-10 | B | PEND. | Alguien que nunca vio la app llega a su primera operación real sin ayuda | Cómo: Tres personas del giro, sin explicación; anotar dónde se atoran |
| EXP-14 | B | PEND. | Tocar dos veces rápido no cobra ni guarda doble | Cómo: Doble toque en cada botón que escribe |
| CTA-10 | B | PEND. | Registro completo de principio a fin en teléfono limpio, con correo o teléfono reales | Cómo: Crear tres cuentas con datos distintos |
| CTA-11 | B | PEND. | Recuperar el acceso funciona de punta a punta y el mensaje llega en menos de un minuto | Cómo: Olvidar la contraseña en teléfono limpio |
| COB-10 | B | PEND. | Pago real de punta a punta con la llave de producción: se cobra una vez, el plan se prende y llega el recibo | Cómo: Un pago real chico y su devolución |
| COB-11 | B | PEND. | El mismo aviso del proveedor repetido o en desorden no cobra ni prende doble | Cómo: Reenviar el aviso tres veces y fuera de orden |
| COB-12 | B | PEND. | Pago rechazado, a medias o en efectivo que vence: el plan no se prende y el usuario sabe qué hacer | Cómo: Tarjetas de prueba de rechazo y una ficha vencida |
| COB-13 | B | PEND. | Cancelar es tan fácil como contratar y dice hasta cuándo sigue el servicio | Cómo: Cancelar desde la app; ver fecha de corte |
| COB-14 | B | PEND. | Al vencer o bajar de plan nadie pierde datos: queda lectura y exportación | Cómo: Vencer una cuenta con datos por encima del tope |
| COB-18 | B | PEND. | Las llaves de producción viven sólo en la configuración privada del servidor; ninguna llave de prueba en producción | Cómo: Leer la configuración privada (sin imprimirla) y el adaptador |
| SOP-10 | B | PEND. | El canal de soporte funciona hoy: se escribe y alguien contesta | Cómo: Mensaje real por cada canal publicado; anotar cuánto tardó |
| OPE-02 | B | PEND. | Hay fecha de la última restauración probada | docs/APP.md no dice cuándo se restauró un respaldo («último respaldo probado y restaurado: …») |
| OPE-10 | B | PEND. | La API responde por https con certificado vigente por más de 30 días | corre con --red o contesta en el acta |
| OPE-20 | B | PEND. | Respaldos automáticos corriendo, con copia fuera del servidor, y alguien se entera si fallan | Cómo: Ver las copias de hoy, la copia externa y forzar una falla |
| OPE-21 | B | PEND. | Alguien recibe una alerta si el servidor se cae, se llena el disco o suben los errores | Cómo: Apagar el servicio de prueba y esperar la alerta |
| OPE-40 | B | PEND. | Al servidor sólo se entra con llave: ninguna cuenta acepta contraseña por ssh | Cómo: Desde fuera, una conexión nueva sin llave debe contestar sólo «publickey»; en la máquina, sshd -T (protocolo de servidores T1 a T5) |
| OPE-41 | B | PEND. | Cortafuegos con entrada negada por defecto: sólo abre lo que la app publica | Cómo: Comparar lo que escucha hacia fuera con las reglas; desde fuera, un puerto interno (base, caja de pruebas) no abre (T7 a T12) |
| WEB-30 | B | PEND. | Cada rol ve y puede en la web lo que el servidor le permite, ni más ni menos | Cómo: Entrar con cada rol, abrir por liga directa cada pantalla que no le toca y repetir a mano la petición prohibida |
| REN-10 | B | PEND. | Con un año de datos sintéticos, en teléfono barato, las pantallas pesadas y los reportes siguen instantáneos | Cómo: Sembrar el año y medir la operación principal, la búsqueda y el reporte mayor |
| COH-02 | B | FALLA | No quedan marcas de la plantilla ni huecos «(llenar…)» | docs/ACTUALIZACIONES.md:4: Servidor: `servidor/versiones.php`. App: (archivo de actualización).; docs/IA.md:207: / Interruptor `ia.global` / (llenar: no existe / apagado / prendido) /; docs/IA.md:208: / Herramientas marcadas / (llenar: cuántas, por efecto) /; docs/IA.md:209: / Proveedor y modelos / (llenar) / |
| COH-03 | B | FALLA | FALTANTES.md no tiene pendientes de prioridad L | docs/FALTANTES.md:35: Pasar Pey a producción: webhook del portal a `codi.fulldi.com`, prueba real de $0.01 autor; docs/FALTANTES.md:36: Aviso de privacidad y términos (datos financieros = delicados; LFPDPPP 2025) aprobados por; docs/FALTANTES.md:37: Opinión legal: que orquestar cobros CoDi sin custodia no requiere autorización (Ley Fintec; docs/FALTANTES.md:38: Recuperar contraseña y verificar el correo |
| COH-05 | B | PEND. | Los permisos tienen las mismas claves en la app y en el servidor | no encuentro PERMISO_PANTALLAS en la app |
| VB-01 | B | PEND. | El dueño del producto dio el visto bueno para lanzar, con fecha y versión, después de leer el informe | Cómo: Renglón en docs/DECISIONES.md con fecha, versión y riesgos aceptados |

## Altos sin cerrar (A)

| Control | G | Estado | Qué pide | Detalle |
|---|---|---|---|---|
| DAT-00 | A | PEND. | La mesa hizo su cacería completa y anotó lo que halló | Cómo: Ronda de la mesa DAT según LANZAMIENTO.md; hallazgos en lanzamiento/hallazgos.txt |
| DAT-02 | A | FALLA | Toda tabla de cliente lleva cuenta_id, uid, creado_en y actualizado_en | servidor/migraciones/006_codi.sql: tabla pey_simulado sin cuenta_id, uid, actualizado_en; servidor/migraciones/006_codi.sql: tabla avisos_pey sin cuenta_id, uid, actualizado_en |
| DAT-13 | A | PEND. | Lo de antes del sistema entra como saldo inicial marcado y el primer reporte no miente | Cómo: Alta de saldos iniciales y reporte del primer mes |
| DAT-15 | A | PEND. | «Empezar de cero» saca copia antes y se puede regresar | Cómo: Empezar de cero en una cuenta de prueba y recuperar la copia |
| DAT-16 | A | PEND. | Ninguna operación de dinero «reemplaza el estado»: son sumas o valores absolutos con uid | Cómo: Leer aplicarOp y cada escritura de saldos, inventario y caja |
| DAT-17 | A | PEND. | Redondeos y repartos (descuento por renglón, impuesto, propina entre varios) no pierden ni inventan centavos | Cómo: Leer cada división y porcentaje sobre dinero; probar 3 entre 100.00 |
| DAT-18 | A | PEND. | Borrar es marcar (borrado = 1) y lo borrado no reaparece ni rompe reportes viejos | Cómo: Leer los DELETE del código y probar borrar algo con historia |
| DAT-19 | A | PEND. | Exportar los datos del negocio (CSV) funciona y abre bien en hoja de cálculo, con acentos | Cómo: Exportar clientes y movimientos; abrir en Excel y en Google |
| DAT-20 | A | PEND. | Nombres con apóstrofe, emoji, 200 letras o sólo espacios no rompen ni la base ni la pantalla | Cómo: Capturar O'Brien, 🎂, un nombre larguísimo y uno vacío en cada formulario |
| SIN-00 | A | PEND. | La mesa hizo su cacería completa y anotó lo que halló | Cómo: Ronda de la mesa SIN según LANZAMIENTO.md |
| SIN-13 | A | PEND. | Teléfono con la hora mal (un día atrás, un año adelante) no rompe ni gana conflictos que no debe | Cómo: Cambiar el reloj del teléfono y sincronizar |
| SIN-14 | A | PEND. | Sesión vencida (401) pide entrar otra vez sin borrar nada de lo capturado | Cómo: Vencer el token en el servidor con pendientes sin subir |
| SIN-15 | A | PEND. | Quitar a alguien del equipo (423) borra su copia local sin tocar el servidor | Cómo: Quitar al miembro y sincronizar su teléfono; nada cambia en el servidor |
| SIN-16 | A | PEND. | Versiones mezcladas: la versión anterior y la nueva conviven sobre la misma cuenta | Cómo: Un teléfono con la versión previa y otro con la nueva, mismas operaciones |
| SIN-17 | A | PEND. | Red mala (lenta, se corta, portal cautivo de Wi-Fi) no cuelga la pantalla ni marca error definitivo | Cómo: Limitar la red a 2G y cortar a media tanda |
| SIN-18 | A | PEND. | Los errores definitivos se muestran y se sueltan; los transitorios reintentan con espera creciente y tope | Cómo: Leer el ciclo de sincronía |
| SIN-19 | A | PEND. | Un hijo cuyo padre no ha llegado espera como huérfano y se resuelve solo | Cómo: Leer cómo viajan las ligas entre tablas; probar subir el hijo antes |
| SIN-20 | A | PEND. | Instalar en teléfono nuevo y entrar trae todo lo de la cuenta, completo y en orden | Cómo: Cuenta con un año de datos sintéticos en un teléfono limpio |
| SIN-22 | A | PEND. | Avisos de teléfono callado salen a tiempo, uno a la vez, y no culpan al usuario si falla el servidor | Cómo: Adelantar el reloj 24 h, 3 d y 7 d con pendientes; tumbar el servidor de prueba |
| SIN-23 | A | PEND. | El candado contra repetidos del servidor dura más que la espera del cliente antes de rendirse, o cada operación viaja con su identificador único; y una repetida se le dice al usuario, no se calla | Cómo: Comparar la ventana del candado con el tiempo de espera de cada cliente (teléfono y web); buscar quién lee la marca de «repetida» y qué pasa con dos movimientos legítimos iguales seguidos |
| SEG-00 | A | PEND. | La mesa hizo su cacería completa y anotó lo que halló | Cómo: Ronda de la mesa SEG según LANZAMIENTO.md |
| SEG-12 | A | FALLA | Toda consulta de datos de cliente filtra por su cuenta, también UPDATE, DELETE e INSERT | servidor/codi.php:60: UPDATE {$p}_cuentas_banco SET pey_id = ?, estado = ? WHERE id = ?… (tabla cuentas_banco); servidor/codi.php:64: UPDATE {$p}_cuentas_banco SET estado = 'ERROR', error = ? WHERE id = ?… (tabla cuentas_banco); servidor/codi.php:104: UPDATE {$p}_cobros SET pey_id = ?, qr_texto = ?, qr_imagen = ?, estado… (tabla cobros); servidor/codi.php:108: UPDATE {$p}_cobros SET pey_id = ?, codi_id = ?, estado = 'pendiente' W… (tabla cobros) |
| SEG-14 | A | PEND. | Todo POST del panel lleva protección CSRF | no sé dónde está el panel (motor.json → lanzamiento.panel_php) |
| SEG-18 | A | FALLA | El token de sesión se guarda cifrado en el teléfono | app/src/main/java/com/cadpel/codi/Api.kt:22: set(v) { prefs.edit().apply { if (v == null) remove("token") else putString("token", v) }.apply() } |
| SEG-31 | A | PEND. | El panel manda cabeceras de protección y cookies seguras | corre con --red o contesta en el acta |
| SEG-44 | A | PEND. | Ninguna respuesta revela si un correo o teléfono tiene cuenta | Cómo: Comparar texto y tiempo de respuesta con cuenta que existe y que no |
| SEG-45 | A | PEND. | Recuperar acceso: código de un solo uso, caduca, y al cambiar la contraseña mueren las otras sesiones | Cómo: Usar el código dos veces; usarlo tarde; revisar el otro aparato |
| SEG-46 | A | PEND. | Cerrar sesión mata el token en el servidor | Cómo: Guardar el token, cerrar sesión, volver a usarlo |
| SEG-47 | A | PEND. | La entrada rara no rompe: textos enormes, negativos, tipos cambiados, JSON roto, campos de más | Cómo: Mandar a cada ruta cantidades negativas, 1 MB de texto y arreglos donde va texto |
| SEG-48 | A | PEND. | Subir archivos: sólo tipos permitidos, tamaño con tope, nombre propio y fuera de la carpeta pública | Cómo: Subir un .php disfrazado de imagen y un archivo de 50 MB |
| SEG-49 | A | PEND. | Las lecturas por id también piden la cuenta y no hay ids adivinables expuestos | Cómo: Leer cada ruta que recibe id o uid |
| SEG-50 | A | PEND. | El servidor decide precios, totales, plan y rol; nunca cree lo que manda el teléfono | Cómo: Leer cada escritura que toca dinero, plan o permisos |
| SEG-51 | A | PEND. | Invitaciones: respuesta siempre igual, límite por hora y día, código que caduca y con tope de intentos | Cómo: Leer y probar la ruta de invitar |
| SEG-52 | A | PEND. | Lo que escribe un tercero (cliente final, mensaje, archivo) se trata como dato y sale escapado en app, panel, correo y CSV | Cómo: Meter <script>, =SUMA(1) y saltos de línea en cada campo libre |
| SEG-53 | A | PEND. | Teléfono perdido: el dueño puede cerrar esa sesión desde otro aparato o el panel | Cómo: Cerrar la sesión remota y ver que el teléfono «perdido» ya no entra |
| SEG-54 | A | PEND. | Lo delicado en pantalla (saldos, datos de clientes) no sale en la vista de apps recientes ni en capturas donde no debe | Cómo: Revisar pantallas delicadas y la decisión tomada |
| SEG-55 | A | PEND. | Las dependencias (Android y servidor) no traen fallas conocidas ni versiones abandonadas | Cómo: Listar versiones y cruzarlas con avisos de seguridad |
| SEG-56 | A | PEND. | Quién tiene llaves, acceso al servidor y a la consola de la tienda está escrito, con doble factor | Cómo: Lista de accesos con fecha en DECISIONES.md |
| PRI-00 | A | PEND. | La mesa hizo su cacería completa y anotó lo que halló | Cómo: Ronda de la mesa PRI según LANZAMIENTO.md |
| PRI-24 | A | PEND. | El dueño puede llevarse todos sus datos antes de irse | Cómo: Exportar todo desde una cuenta con datos |
| PRI-25 | A | PEND. | Las métricas se mandan sólo con consentimiento, redondeadas y sin coordenadas; apagarlas las apaga | Cómo: Leer qué se manda con el consentimiento en no |
| PRI-26 | A | PEND. | Sólo se piden los datos que se usan; lo delicado (salud, menores, identificaciones) tiene trato aparte | Cómo: Recorrer cada formulario y cada columna |
| PRI-27 | A | PEND. | Los datos de los clientes del negocio son del negocio: la app no les escribe ni los usa para otra cosa | Cómo: Leer cada envío de mensajes y cada uso de esos datos |
| PRI-28 | A | PEND. | Cada proveedor que toca datos (servidor, correo, mensajes, pagos) está nombrado en el aviso | Cómo: Lista de proveedores contra el aviso |
| PRI-29 | A | PEND. | Lo fiscal está resuelto: quién factura, con qué datos y cómo pide su factura el cliente | Cómo: Decisión con fecha |
| PRI-31 | A | PEND. | Marca, nombre, ícono, imágenes, letras y bibliotecas: todo con derecho de uso y sin parecerse a otra marca | Cómo: Lista de materiales con su licencia |
| PRI-32 | A | PEND. | La versión que se guarda al aceptar es la que dice el documento publicado, y quien recibe una cuenta creada por otro acepta en su primera entrada | Cómo: Comparar la versión escrita en el código con la fecha que enseña cada página legal; crear a alguien del equipo desde otra cuenta y entrar con ella |
| PRI-33 | A | PEND. | Cada función publicada que guarda o manda un dato nuevo ya está en el aviso antes de publicarse: el dato, para qué, el proveedor que lo recibe y el plazo | Cómo: Por cada función nueva desde la última vuelta: listar datos, archivos y proveedores nuevos y buscarlos uno por uno en el aviso y en los términos |
| USO-00 | A | PEND. | La mesa hizo su cacería completa y anotó lo que halló | Cómo: Ronda de la mesa USO según LANZAMIENTO.md |
| USO-13 | A | PEND. | La poda corre de verdad: el detalle más viejo que su plazo se borra y antes queda su resumen sin persona | Cómo: Sembrar filas viejas, correr la poda y comparar el resumen con lo borrado |
| USO-14 | A | PEND. | Una solicitud de borrar el uso de una persona se atiende con un guion, que primero dice cuánto hay y luego lo borra | Cómo: Correr el guion contra una cuenta de prueba, en ensayo y en firme |
| USO-15 | A | PEND. | Lo que corre solo (avisos en segundo plano, revisión de versión, sincronía) no cuenta como que la persona usó la app | Cómo: App cerrada una hora con la sesión viva: cero visitas nuevas |
| USO-16 | A | PEND. | Ninguna pantalla ni función nueva queda sin medir: la revisión de cobertura sale limpia | Cómo: Correr la cobertura: cero rutas en «otro» y cero tablas del negocio sin función que las cuente |
| USO-17 | A | PEND. | Un intento que falló no cuenta como uso de la función | Cómo: Mandar una operación inválida y ver que el conteo de registros no sube |
| USO-21 | A | PEND. | Cada número que sale del equipo (estudio, panorama, comparación) viene de un mínimo de cuentas, ninguna pesa más de la mitad y el dinero va como mediana y rango, redondeado | Cómo: Leer cada consulta de lo que se publica: el mínimo, el peso máximo y los redondeos |
| USO-22 | A | PEND. | El tablero interno enseña conteos, no personas: sin nombres, correos ni teléfonos | Cómo: Abrir el tablero con datos reales y leer su respuesta completa |
| USO-23 | A | PEND. | Lo que se junta entre cuentas (catálogos, bancos de productos o precios) no guarda de quién salió, y nada se enseña hasta que varias cuentas lo tienen | Cómo: Leer las tablas comunes: sin columna de cuenta; leer la regla del mínimo |
| USO-24 | A | PEND. | Las fotos que pasan a algo común van sin datos del aparato ni del lugar y sin personas | Cómo: Leer cómo se guarda la foto; revisar diez al azar |
| USO-25 | A | PEND. | Donde no hay cuenta, el uso se mide por instalación con un identificador al azar que no sale de ningún dato del aparato y que la persona puede reiniciar | Cómo: Leer de dónde sale el identificador y dónde se reinicia |
| USO-27 | A | PEND. | Del dinero del negocio, el seguimiento de uso guarda cuántas operaciones, nunca cuánto | Cómo: Leer cada conteo que toca cobros, ventas o gastos |
| USO-32 | A | PEND. | Está decidido qué se hace con los datos juntos (estudios, panoramas, comparaciones, venta) y con qué mínimos; lo que no está decidido no se hace | Cómo: Decisión con fecha en DECISIONES.md |
| ACT-00 | A | PEND. | La mesa hizo su cacería completa y anotó lo que halló | Cómo: Ronda de la mesa ACT según LANZAMIENTO.md |
| ACT-03 | A | FALLA | La app lee la mínima y la recomendada y sabe actualizarse | la app no lee «minima» y «recomendada» de la respuesta de estado |
| ACT-14 | A | PEND. | La descarga flexible se instala al salir y no interrumpe una venta o una cita | Cómo: Bajar la recomendada a media operación |
| ACT-15 | A | PEND. | Las novedades salen una vez, sólo de lo que esa cuenta tiene | Cómo: Dos cuentas con módulos distintos |
| ACT-16 | A | PEND. | Módulo que el servidor prende y la app no conoce: se ignora sin error | Cómo: Prender un módulo inventado a la cuenta de prueba |
| ACT-17 | A | PEND. | Sin red al abrir, la app arranca con sus valores de fábrica | Cómo: Instalar limpia en modo avión |
| ACT-18 | A | PEND. | Plan de regreso escrito: qué se apaga, quién decide y en cuánto tiempo, si el lanzamiento sale mal | Cómo: Receta en docs/ACTUALIZACIONES.md |
| ACT-19 | A | PEND. | API y protocolo sólo agregan campos frente a la versión anterior | Cómo: Comparar las respuestas contra la versión publicada |
| ACT-21 | A | PEND. | Lo preparado sin publicar no choca con lo publicado: números de migración, versionCode y sellos de versión de la web no se repiten, y está escrito en qué orden entra cada rama | Cómo: En cada rama o copia de trabajo sin publicar: listar sus migraciones nuevas, su versionCode y sus sellos ?v=, y compararlos con producción y entre sí |
| ACT-22 | A | PEND. | Toda migración se puede correr dos veces sin daño: la segunda no vuelve a marcar, mover ni borrar datos | Cómo: Leer cada UPDATE, DELETE e INSERT de las migraciones nuevas e imaginar la segunda corrida con datos ya vivos |
| NOT-00 | A | PEND. | La mesa hizo su cacería completa y anotó lo que halló | Cómo: Ronda de la mesa NOT según LANZAMIENTO.md |
| NOT-19 | A | PEND. | Los mensajes al cliente final (WhatsApp, SMS) salen sólo si el dueño los prendió, con su nombre y con costo conocido | Cómo: Leer cada envío y su interruptor |
| NOT-20 | A | PEND. | Los textos automáticos llevan el vocabulario del segmento y los datos correctos; sin llaves { } a la vista | Cómo: Disparar cada plantilla de cada pack |
| NOT-22 | A | PEND. | Está decidido qué se avisa, a quién y por qué canal; lo que no está en la lista no se manda | Cómo: Tabla de avisos en DECISIONES.md |
| EXP-00 | A | PEND. | La mesa hizo su cacería completa y anotó lo que halló | Cómo: Ronda de la mesa EXP según LANZAMIENTO.md |
| EXP-11 | A | PEND. | Cada pantalla tiene sus cuatro caras: vacía, cargando, con error y sin red; ninguna queda en blanco | Cómo: Recorrer todas con cuenta nueva, red lenta y modo avión |
| EXP-12 | A | PEND. | Los errores dicen qué pasó y qué hacer, en palabras del usuario, sin códigos ni culpas | Cómo: Provocar cada error y leerlo en voz alta |
| EXP-13 | A | PEND. | Lo que borra o cobra pide confirmar o se puede deshacer; el botón peligroso no queda junto al de siempre | Cómo: Recorrer cada acción destructiva |
| EXP-15 | A | PEND. | Girar el teléfono, recibir una llamada o salir y volver no pierde lo que se estaba capturando | Cómo: A media captura: girar, ir a otra app 10 minutos, volver |
| EXP-16 | A | PEND. | El teclado no tapa el campo ni el botón; cada campo abre el teclado que le toca | Cómo: Cada formulario en teléfono chico |
| EXP-17 | A | PEND. | Con letra del sistema al máximo y pantalla chica nada se corta ni se encima | Cómo: Letra a 200 % en el teléfono más chico soportado |
| EXP-18 | A | PEND. | Claro y oscuro: todo se lee, ningún texto gris sobre gris ni imagen con fondo blanco | Cómo: Recorrer todas las pantallas en los dos temas |
| EXP-19 | A | PEND. | El botón atrás hace lo esperado en cada pantalla y nunca saca a media operación sin avisar | Cómo: Atrás en cada pantalla y cada cuadro |
| EXP-20 | A | PEND. | Con lector de pantalla se puede hacer la operación principal; zonas de toque de buen tamaño | Cómo: Hacer una venta o cita con TalkBack |
| EXP-21 | A | PEND. | Toda la app habla con la palabra del cliente (vocabulario del pack), igual en menú, pantallas, avisos y correos | Cómo: Recorrer con dos segmentos distintos |
| EXP-22 | A | PEND. | Dinero, fechas y teléfonos se escriben igual en todos lados y como aquí se acostumbra | Cómo: Comparar cinco pantallas, un reporte y un CSV |
| EXP-23 | A | PEND. | La operación principal se hace con una mano y en pocos toques; contados | Cómo: Contar toques de la operación más repetida |
| EXP-25 | A | PEND. | Ninguna pantalla promete algo que la app no hace todavía | Cómo: Leer cada texto contra docs/APP.md |
| EXP-27 | A | PEND. | El rol más limitado entiende por qué no puede algo y a quién pedirlo | Cómo: Recorrer como ayudante |
| CTA-00 | A | PEND. | La mesa hizo su cacería completa y anotó lo que halló | Cómo: Ronda de la mesa CTA según LANZAMIENTO.md |
| CTA-01 | A | FALLA | Se puede cerrar sesión | no encuentro «cerrar sesión» en la app |
| CTA-12 | A | PEND. | Cambiar correo, teléfono o contraseña pide la actual y avisa al dato anterior | Cómo: Cambiar cada uno |
| CTA-13 | A | PEND. | Registrarse dos veces con el mismo dato no crea dos cuentas ni revela nada | Cómo: Repetir el registro |
| CTA-14 | A | PEND. | Cerrar sesión con cambios sin subir avisa antes de borrar lo local | Cómo: Cerrar sesión en modo avión con pendientes |
| CTA-15 | A | PEND. | Entrar en un segundo aparato no tumba ni mezcla al primero | Cómo: Misma cuenta en dos teléfonos |
| CTA-16 | A | PEND. | Invitar, aceptar, cambiar de rol y quitar a alguien funciona y el cambio se nota en su siguiente sincronía | Cómo: Ciclo completo con dos personas |
| CTA-17 | A | PEND. | Está decidido cómo se pasa el negocio a otro dueño y qué pasa si el dueño ya no puede entrar | Cómo: Decisión con fecha y camino en soporte |
| CTA-18 | A | PEND. | Una misma persona en dos negocios no mezcla datos | Cómo: Mismo correo en dos cuentas |
| CTA-20 | A | PEND. | Correo con mayúsculas, espacios al final o teléfono con lada se reconoce como el mismo | Cómo: Entrar escribiéndolo de tres formas |
| CTA-21 | A | PEND. | Quien sale del equipo y se queda sin negocio todavía puede entrar a lo suyo (ver sus datos y borrar su cuenta), se entera de la baja, y está escrito qué pasa con lo que capturó como propio | Cómo: Dar de baja a alguien que sólo tenía ese negocio y entrar con su cuenta; leer la decisión escrita sobre lo que era suyo |
| COB-00 | A | PEND. | La mesa hizo su cacería completa y anotó lo que halló | Cómo: Ronda de la mesa COB según LANZAMIENTO.md |
| COB-15 | A | PEND. | Renovación: avisa antes, cobra una vez, y si falla da días de gracia con avisos claros | Cómo: Adelantar la fecha de renovación con tarjeta que falla |
| COB-16 | A | PEND. | Subir y bajar de plan cobra lo justo y la misma función decide en los dos sentidos | Cómo: Subir a medio mes y bajar |
| COB-17 | A | PEND. | Los precios dentro de la app, en la página y en el cobro son los mismos, con impuestos dichos | Cómo: Comparar los tres |
| COB-19 | A | PEND. | Lo cobrado cuadra contra el tablero del proveedor | Cómo: Conciliar una semana de pagos de prueba |
| COB-20 | A | PEND. | Política de reembolsos, prueba gratis y contracargos escrita y en los términos | Cómo: Decisión con fecha |
| COB-22 | A | PEND. | Los topes del plan avisan antes de tocarse (80 %) y nunca frenan una venta a media operación | Cómo: Llenar una cuenta hasta el tope |
| COB-23 | A | PEND. | Ningún dato de tarjeta toca el servidor propio ni queda en registros | Cómo: Leer el flujo de pago y los registros |
| COB-24 | A | PEND. | Hay camino para deshacer: una devolución, un contracargo y un comprobante mal emitido tienen pasos escritos y una orden que los ejecuta sin tocar la base a mano | Cómo: Seguir cada uno hasta el final: qué cambia en saldo, plan y comprobante, y quién lo hace |
| SOP-00 | A | PEND. | La mesa hizo su cacería completa y anotó lo que halló | Cómo: Ronda de la mesa SOP según LANZAMIENTO.md |
| SOP-01 | A | FALLA | Dentro de la app hay cómo contactar a soporte | no encuentro contacto de soporte dentro de la app |
| SOP-11 | A | PEND. | «Reportar un problema» manda versión, aparato y cuenta sin que el usuario los escriba, y sin datos de sus clientes | Cómo: Mandar un reporte y leer lo que llegó |
| SOP-12 | A | PEND. | Un fallo de la app llega al equipo y alguien se entera el mismo día | Cómo: Tirar la app de prueba adrede; ver la traza y el aviso |
| SOP-13 | A | PEND. | Quién atiende, en qué horario y en cuánto tiempo responde está escrito y dicho al usuario | Cómo: Decisión con fecha; texto en la pantalla de ayuda |
| SOP-14 | A | PEND. | Hay ayuda dentro de la app para lo más preguntado y funciona sin red | Cómo: Leer la ayuda contra las diez dudas más probables |
| SOP-15 | A | PEND. | Hay manual de incidentes: qué hacer si se cae el servidor, si se cobra mal o si se filtran datos, y a quién avisar | Cómo: Documento con nombres y teléfonos |
| SOP-16 | A | PEND. | Soporte puede ver el estado de una cuenta (versión, última subida, módulos, errores) sin pedir contraseñas ni ver más de lo necesario | Cómo: Revisar la herramienta de soporte y su bitácora |
| SOP-19 | A | PEND. | El correo de soporte recibe, no rebota y no cae en correo no deseado; el número publicado es de la marca | Cómo: Escribirle desde Gmail y Outlook |
| SOP-20 | A | PEND. | Capacidad reservada para el primer mes: quién arregla y cuánto tiempo hay apartado para la ráfaga de pedidos | Cómo: Decisión con fecha |
| SOP-21 | A | PEND. | Todo estado que le promete al usuario «lo revisamos nosotros» le avisa a alguien del equipo ese mismo día; «se está haciendo» y «quedó por revisar» se dicen distinto, y una falla propia no se dice como culpa del usuario | Cómo: Listar cada estado intermedio (en proceso, por revisar, atorado, rechazado): quién recibe aviso, qué texto ve el usuario y cómo sale de ahí |
| OPC-00 | A | PEND. | La mesa hizo su cacería completa y anotó lo que halló | Cómo: Ronda de la mesa OPC según LANZAMIENTO.md |
| OPC-10 | A | PEND. | Ajustes trae lo básico: datos del negocio, mi cuenta, avisos, tema, respaldo, exportar, ayuda, legal, versión, cerrar sesión y borrar cuenta | Cómo: Recorrer Ajustes contra esta lista |
| OPC-11 | A | PEND. | Cada ajuste dice si es del negocio o sólo de este aparato, y los del negocio llegan a los demás aparatos | Cómo: Cambiar cada uno y mirar el otro teléfono |
| OPC-12 | A | PEND. | Los valores de fábrica son los que usaría la mayoría: nadie tiene que configurar para empezar | Cómo: Cuenta nueva sin tocar Ajustes; hacer la operación principal |
| OPC-13 | A | PEND. | «Respaldar ahora» existe, dice cuándo fue la última copia y qué falta | Cómo: Tocarlo con y sin red |
| OPC-14 | A | PEND. | Cambiar un ajuste a media operación no la rompe ni cambia lo ya cobrado | Cómo: Cambiar impuesto o precio con una venta abierta |
| OPC-16 | A | PEND. | Los ajustes sobreviven a actualizar la app y a entrar en teléfono nuevo | Cómo: Actualizar y reinstalar |
| OPC-17 | A | PEND. | Lo que sólo el dueño puede cambiar no lo cambia nadie más, ni desde la pantalla ni por la API | Cómo: Token de gerente contra las rutas de plan y negocio |
| OPE-00 | A | PEND. | La mesa hizo su cacería completa y anotó lo que halló | Cómo: Ronda de la mesa OPE según LANZAMIENTO.md |
| OPE-11 | A | PEND. | http manda a https y el servidor obliga a https | corre con --red o contesta en el acta |
| OPE-22 | A | PEND. | El despliegue se hace con un guion repetible y se puede regresar a la versión anterior en minutos | Cómo: Desplegar y regresar en el entorno de prueba |
| OPE-23 | A | PEND. | Hay entorno de prueba separado: nada se prueba contra datos reales | Cómo: Ver base y dominio de prueba |
| OPE-24 | A | PEND. | El servidor aguanta el primer mes: 10 veces las cuentas esperadas sincronizando a la vez | Cómo: Prueba de carga corta contra el entorno de prueba |
| OPE-25 | A | PEND. | Los registros rotan, no llenan el disco y no guardan datos personales | Cómo: Leer la rotación y una muestra de registros |
| OPE-26 | A | PEND. | Certificado, dominio, llaves y cuentas de proveedores tienen fecha de vencimiento anotada y dueño | Cómo: Tabla de vencimientos en docs/APP.md |
| OPE-27 | A | PEND. | Si un proveedor externo se cae (pagos, correo, mensajes), la app sigue con lo demás y lo dice | Cómo: Simular cada caída |
| OPE-28 | A | PEND. | El servidor corre con usuario propio y permisos mínimos; la base no es alcanzable desde fuera | Cómo: Revisar usuario, permisos de archivos (640 en lo privado) y puertos |
| OPE-29 | A | PEND. | Más de una persona puede entrar al servidor y sabe restaurar; no depende de una sola | Cómo: Lista con fecha |
| OPE-31 | A | PEND. | Las migraciones pendientes se aplicaron en producción y coinciden con el repo | Cómo: php migrar.php en ensayo: «Sin migraciones pendientes» |
| OPE-32 | A | PEND. | Cada tarea programada corre a la hora del negocio, no a la del servidor, y con el usuario de la app, no como administrador | Cómo: Comparar el huso del servidor con el de la app; por cada tarea: a qué hora local cae, con qué usuario corre y qué pasa si corre dos veces o no corre |
| OPE-42 | A | PEND. | Todo lo que pide contraseña hacia fuera tiene bloqueo de intentos, probado y con la ventana medida | Cómo: Bloquear y soltar una dirección de ejemplo (192.0.2.x); ver que la propia máquina y la red privada nunca se bloquean (T19 a T24) |
| OPE-43 | A | PEND. | El entorno se revisó contra el protocolo vigente de seguridad y entorno de servidores, tronco y ramales del caso, y la ficha de infraestructura dice lo mismo que la máquina | Cómo: python herramientas/entorno.py <app>; cada punto marcado midiendo en la máquina, no de memoria |
| OPE-44 | A | PEND. | Hay camino de rescate si se pierden las llaves y copia de las llaves fuera de la máquina de trabajo | Cómo: Escrito dónde está la consola del proveedor, quién guarda la contraseña de rescate y dónde vive la copia de las llaves (T4 y T6) |
| TIE-00 | A | PEND. | La mesa hizo su cacería completa y anotó lo que halló | Cómo: Ronda de la mesa TIE según LANZAMIENTO.md |
| TIE-19 | A | PEND. | La liga de descarga directa baja la versión correcta, por https, y explica cómo instalar | Cómo: Bajar e instalar en teléfono limpio |
| TIE-20 | A | PEND. | Página pública de la app lista: qué hace, precio, contacto, aviso y términos | Cómo: Abrir la página desde un celular |
| WEB-00 | A | PEND. | La mesa hizo su cacería completa y anotó lo que halló | Cómo: Ronda de la mesa WEB según LANZAMIENTO.md; hallazgos en lanzamiento/hallazgos.txt |
| WEB-20 | A | PEND. | La web manda una política de contenido que no deja correr guiones pegados ni de cualquier sitio | corre con --red o contesta en el acta |
| WEB-21 | A | PEND. | La página de entrada no se queda guardada en el navegador | corre con --red o contesta en el acta |
| WEB-31 | A | PEND. | Al vencer la sesión la web lleva a entrar y no pierde lo que se estaba escribiendo | Cómo: Revocar la sesión a media captura y guardar |
| WEB-32 | A | PEND. | Después de salir, el botón de atrás y las otras pestañas no enseñan datos | Cómo: Salir, atrás, recargar; repetir con una segunda pestaña abierta |
| WEB-33 | A | PEND. | Dos pestañas o dos personas sobre lo mismo no se pisan sin aviso | Cómo: Editar el mismo registro en dos pestañas y guardar las dos |
| WEB-34 | A | PEND. | Doble clic o Enter repetido no duplica ventas, cobros ni registros | Cómo: Doble clic en cada botón que guarda, con la red lenta |
| WEB-35 | A | PEND. | La web sirve en celular, tableta y computadora, y en los navegadores de mayor uso | Cómo: Recorrer el camino principal a 360, 768 y 1280 de ancho en Chrome, Safari y Firefox |
| WEB-36 | A | PEND. | Quien tiene la web abierta cuando se publica una versión no queda con media versión | Cómo: Dejar una pestaña abierta, publicar y seguir usándola |
| WEB-37 | A | PEND. | Sin red o con el servidor caído la web lo dice y no pierde lo capturado | Cómo: Cortar la red a media captura y al guardar |
| WEB-38 | A | PEND. | Una liga directa a una pantalla interna pide entrar y luego lleva a esa pantalla | Cómo: Abrir ligas internas sin sesión y con la sesión de otro rol |
| WEB-39 | A | PEND. | Lo que se hace en la web aparece en la app y al revés | Cómo: Crear, cambiar y borrar en un lado y verlo en el otro |
| WEB-41 | A | PEND. | Listas, búsquedas y reportes de la web responden con los datos de un cliente grande | Cómo: Probar con la cuenta de más movimiento o con datos sembrados |
| WEB-42 | A | PEND. | Subir archivos tiene límite de peso y tipo, y un archivo malo no rompe la pantalla | Cómo: Subir uno enorme, uno de otro tipo y uno con nombre raro |
| WEB-50 | A | PEND. | Está escrito qué se puede en la app, qué en la web y qué en las dos, y cada diferencia es una decisión | Cómo: Comparar pantalla por pantalla contra la lista de funciones |
| WEB-51 | A | PEND. | Las mismas reglas valen en los dos lados porque las aplica el servidor, no la pantalla | Cómo: Buscar validaciones y cálculos que sólo viven en el JS o sólo en la app |
| WEB-52 | A | PEND. | Textos, nombres de las cosas y avisos dicen lo mismo en la web y en la app | Cómo: Leer lado a lado los textos de las mismas funciones |
| WEB-53 | A | PEND. | Las páginas públicas (inicio, privacidad, términos, borrar cuenta) dicen lo mismo que la app y la ficha de la tienda | Cómo: Leer las tres fuentes lado a lado |
| REN-00 | A | PEND. | La mesa hizo su cacería completa y anotó lo que halló | Cómo: Ronda de la mesa REN según LANZAMIENTO.md |
| REN-11 | A | PEND. | Arranque en frío en teléfono barato en menos de 3 segundos hasta poder operar | Cómo: Cronómetro, tres arranques |
| REN-12 | A | PEND. | Funciona en el Android más viejo soportado y en el más nuevo | Cómo: Un teléfono o emulador de cada extremo |
| REN-13 | A | PEND. | Con el teléfono casi lleno la app avisa y no corrompe la base | Cómo: Llenar el almacenamiento y operar |
| REN-14 | A | PEND. | Una jornada completa abierta no se pone lenta ni se come la batería | Cómo: Ocho horas de uso simulado; memoria y batería |
| REN-16 | A | PEND. | Las listas largas cargan por partes, en el teléfono y en el servidor | Cómo: Leer cada lista con más de 100 renglones posibles |
| REN-17 | A | PEND. | Las consultas pesadas del servidor tienen índice y no recorren tablas completas | Cómo: EXPLAIN de las diez consultas más usadas con datos de un año |
| FUT-00 | A | PEND. | La mesa hizo su cacería completa y anotó lo que halló | Cómo: Ronda de la mesa FUT según LANZAMIENTO.md |
| FUT-10 | A | PEND. | Cambio de año, 29 de febrero, fin de mes y cambio de horario no rompen reportes, vencimientos ni cortes | Cómo: Adelantar el reloj a cada fecha |
| FUT-11 | A | PEND. | Nada del negocio está fijo en el código: impuestos, topes, plazos, textos y ligas viajan como ajuste | Cómo: Buscar números y ligas escritos a mano |
| FUT-12 | A | PEND. | Los contadores y tablas grandes aguantan cinco años de la cuenta más grande imaginable | Cómo: Calcular filas por año y tamaño de cada id |
| FUT-13 | A | PEND. | Todo lo que caduca tiene fecha anotada y aviso: certificados, llaves, tokens largos, dominio, nivel de Android exigido | Cómo: Tabla de vencimientos |
| FUT-14 | A | PEND. | Cada interruptor tiene dueño y fecha de retiro; ninguno queda prendido a medias para siempre | Cómo: Lista de interruptores contra el grafo |
| FUT-15 | A | PEND. | Lo que hoy se hace a mano y no escala está nombrado, con su límite | Cómo: Lista en docs/FALTANTES.md con prioridad |
| FUT-16 | A | PEND. | Cambiar de proveedor (pagos, correo, mensajes, servidor) toca un solo archivo por proveedor | Cómo: Leer los adaptadores |
| FUT-18 | A | PEND. | Las doce lecciones de operación real (MOTOR.md §7) se repasaron contra cada segmento que se lanza | Cómo: Tabla lección por segmento |
| COH-00 | A | PEND. | La mesa hizo su cacería completa y anotó lo que halló | Cómo: Ronda de la mesa COH según LANZAMIENTO.md |
| COH-04 | A | FALLA | Cada defecto conocido está juzgado: ninguno pierde datos, cobra mal ni expone información | defecto conocido por juzgar: - La firma de los avisos sigue Standard Webhooks (llave decodificada de `whsec_`); Pey no; defecto conocido por juzgar: documenta la derivación. Se confirma con el primer aviso real (si falla, se ve en; defecto conocido por juzgar: `cdi_avisos_pey` como `firma_invalida`).; defecto conocido por juzgar: - `cobros` sólo entrega los últimos 500 (sin paginar). |
| COH-11 | A | PEND. | Lo que juzgaron las mesas es lo que se lanza: ningún archivo de código cambió después de la última vuelta | falta lanzamiento/vueltas.txt: anota qué versión leyeron las mesas (lanzar.py <app> vuelta completa "<quién>" "<qué leyó>") |
| COH-20 | A | PEND. | docs/APP.md dice lo que el código hace: se toman diez funciones al azar y se comprueban | Cómo: Diez funciones, documento contra código y contra pantalla |
| COH-21 | A | PEND. | Ninguna decisión vigente contradice a otra ni al código | Cómo: Leer DECISIONES.md de la más nueva a la más vieja |
| COH-22 | A | PEND. | Términos, aviso, ficha, página y app dicen lo mismo sobre precio, datos y funciones | Cómo: Leer los cinco lado a lado |
| COH-23 | A | PEND. | Cada regla de negocio ambigua está resuelta por escrito (¿qué pasa si…?) | Cómo: Lista de preguntas de las mesas con su respuesta en DECISIONES.md |
| COH-25 | A | PEND. | No hay código muerto ni rutas que nadie llama expuestas en el servidor | Cómo: Cruzar rutas del servidor con las que usa la app y el panel |
| COH-26 | A | PEND. | Las pruebas propias del proyecto pasan completas dos veces seguidas en limpio; ninguna «falla desde antes» | Cómo: Correr la batería entera dos veces sin limpiar a mano entre una y otra; la que falla por vieja se arregla o se borra, no se ignora |

## Mejoras abiertas (M) → docs/FALTANTES.md

| Control | G | Estado | Qué pide | Detalle |
|---|---|---|---|---|
| DAT-21 | M | PEND. | Las fechas se guardan en ISO con zona clara y un corte de día a medianoche local no parte mal el reporte | Cómo: Venta a las 23:59 y a las 00:01; reporte del día |
| SIN-21 | M | PEND. | El usuario ve cuándo fue la última subida y qué falta por subir | Cómo: Buscar el indicador con 5 pendientes y sin red |
| SEG-32 | M | PEND. | El servidor no presume versiones | corre con --red o contesta en el acta |
| PRI-30 | M | PEND. | Los plazos de guardado están dichos: bitácoras, fallos, respaldos y cuentas inactivas | Cómo: Buscar la tabla de plazos y su poda |
| USO-26 | M | PEND. | Está escrito qué cuenta como «la usa» en cada función (cuántos registros, en cuánto tiempo) y qué como «la dejó» | Cómo: Leer el catálogo de funciones contra docs/USO.md |
| ACT-20 | M | PEND. | Publicar se niega si la firma cambia o el versionCode no sube | Cómo: Leer el guion de publicación |
| NOT-21 | M | PEND. | Hay un solo lugar donde ver los avisos recientes aunque la notificación se haya descartado | Cómo: Buscar el historial de avisos |
| EXP-24 | M | PEND. | Buscar tolera acentos, mayúsculas y pedazos de palabra | Cómo: Buscar «jose», «JOSÉ» y «osé» |
| EXP-26 | M | PEND. | Lo apagado no deja huecos: sin menús vacíos ni botones que no hacen nada | Cómo: Recorrer con el plan y el rol más limitados |
| CTA-19 | M | PEND. | Candado opcional de la app (huella o PIN) para quien presta el teléfono | Cómo: Decisión tomada: se hace o va a IDEAS.md |
| SOP-02 | M | FALLA | La app enseña su versión | la app no enseña su versión |
| SOP-17 | M | PEND. | Cuando el servidor está en mantenimiento o caído, la app lo dice | Cómo: Tumbar el servidor de prueba y abrir la app |
| SOP-18 | M | PEND. | Hay un lugar para sugerencias y se anotan en FALTANTES.md | Cómo: Mandar una sugerencia y seguirle el rastro |
| OPC-15 | M | PEND. | Ningún ajuste que nadie usa: cada opción responde a un pedido o decisión | Cómo: Cruzar Ajustes con DECISIONES.md |
| OPC-18 | M | PEND. | Los datos del negocio (nombre, logo, teléfono) salen bien en tickets, mensajes y reportes | Cómo: Cambiarlos y revisar cada salida |
| OPE-30 | M | PEND. | Las tareas programadas avisan si no corrieron | Cómo: Detener una y esperar el aviso |
| TIE-21 | M | PEND. | Lo que dice la ficha y la página es lo que la app hace hoy, sin prometer lo que falta | Cómo: Leer contra docs/APP.md |
| WEB-40 | M | PEND. | La web se usa con teclado y con la letra al doble | Cómo: Recorrer el camino principal sin ratón y con el navegador a 200 % |
| REN-02 | M | FALLA | Las rutas que devuelven listas traen tope | servidor/rutas/banco.php:31: SELECT uid, alias, titular, banco, ultimos4, tipo, estado, principal, …; servidor/rutas/simular_pago.php:34: SELECT pey_id, titular, tipo FROM {$p}_cuentas_banco WHERE cuenta_id =…; servidor/rutas/webhook_pey.php:40: SELECT resultado FROM {$p}_avisos_pey WHERE aviso_id = ?… |
| REN-15 | M | PEND. | El paquete pesa lo razonable y no trae recursos sin usar | Cómo: Peso del paquete y análisis de contenido |
| REN-18 | M | PEND. | La primera sincronía de una cuenta grande avanza a la vista y se puede seguir trabajando | Cómo: Cuenta de un año en teléfono limpio |
| FUT-17 | M | PEND. | Segundo idioma, segunda moneda u otro país: está decidido que no, o no hay nada que lo impida | Cómo: Decisión en DECISIONES.md o IDEAS.md |
| FUT-19 | M | PEND. | Cada biblioteca ajena copiada al repositorio dice de dónde salió, qué versión es y su licencia, y está declarada en lanzamiento.terceros | Cómo: Listar las carpetas con código que no es de la casa; cada una con su procedencia y su licencia; nadie la edita a mano |
| COH-09 | M | FALLA | Cada ruta nombrada en los permisos existe | permisos.php nombra la ruta «ayuda» y no existe su archivo; permisos.php nombra la ruta «banco_registrar» y no existe su archivo; permisos.php nombra la ruta «borrar_cuenta» y no existe su archivo; permisos.php nombra la ruta «cambiar_segmento» y no existe su archivo |
| COH-24 | M | PEND. | Un mismo concepto tiene un solo nombre en código, base, API y documentos | Cómo: Glosario corto y búsqueda de sinónimos |

## Por mesa

| Mesa | Bien | No aplica | Aceptado | Falla | Pendiente |
|---|---|---|---|---|---|
| DAT · Datos y dinero | 2 | 0 | 0 | 1 | 13 |
| SIN · Sincronía y trabajo sin red | 1 | 0 | 0 | 1 | 15 |
| SEG · Seguridad | 21 | 0 | 0 | 3 | 22 |
| PRI · Privacidad y legal | 1 | 0 | 0 | 3 | 16 |
| USO · Seguimiento de uso y estímulos | 3 | 0 | 0 | 0 | 19 |
| ACT · Actualización y versiones | 4 | 0 | 0 | 2 | 14 |
| NOT · Notificaciones y mensajes | 1 | 0 | 0 | 0 | 5 |
| EXP · Experiencia de uso | 4 | 0 | 0 | 0 | 19 |
| CTA · Cuenta y acceso | 1 | 0 | 0 | 1 | 13 |
| COB · Cobro y planes | 0 | 0 | 0 | 0 | 15 |
| SOP · Soporte y contacto | 1 | 0 | 0 | 2 | 13 |
| OPC · Opciones y ajustes | 0 | 0 | 0 | 0 | 10 |
| OPE · Operación del servidor | 3 | 0 | 0 | 0 | 22 |
| TIE · Tienda y publicación | 1 | 0 | 0 | 0 | 4 |
| WEB · Versión web | 9 | 0 | 0 | 0 | 20 |
| REN · Rendimiento y aparato | 2 | 0 | 0 | 1 | 10 |
| FUT · Futuro | 4 | 0 | 0 | 0 | 11 |
| COH · Coherencia y ambigüedades | 5 | 0 | 0 | 4 | 10 |
| VB · Visto bueno | 0 | 0 | 0 | 0 | 1 |

## Todo lo cerrado, con su evidencia

| Control | G | Estado | Qué pide | Detalle |
|---|---|---|---|---|
| DAT-01 | B | BIEN | El dinero nunca vive en decimales: centavos enteros en teléfono, servidor y base |  |
| DAT-03 | B | BIEN | Actualizar la app nunca borra la base del teléfono |  |
| SIN-02 | A | BIEN | Las tablas que viajan son las mismas en el teléfono y en el servidor |  |
| SEG-01 | B | BIEN | Ningún secreto en el código ni en el repo (llaves, contraseñas, tokens) |  |
| SEG-02 | B | BIEN | El manifiesto no permite depuración ni tráfico en claro |  |
| SEG-03 | A | BIEN | La copia automática de Android está decidida: apagada o con reglas (para que no restaure una base vieja) |  |
| SEG-04 | A | BIEN | Ningún componente queda abierto a otras apps sin necesidad |  |
| SEG-05 | B | BIEN | Nadie apaga la verificación del certificado (ni la app ni el servidor) |  |
| SEG-06 | A | BIEN | Todo va por https: ninguna liga http en el código |  |
| SEG-07 | B | BIEN | Las contraseñas se guardan con password_hash, nunca md5, sha1 ni en claro |  |
| SEG-08 | A | BIEN | Códigos y tokens salen de azar seguro (random_bytes, SecureRandom) |  |
| SEG-09 | B | BIEN | El servidor no enseña errores ni vuelca datos |  |
| SEG-10 | A | BIEN | Nada ejecuta órdenes del sistema ni carga archivos con datos del cliente |  |
| SEG-11 | B | BIEN | Nada de lo que manda el usuario se imprime sin escapar |  |
| SEG-13 | B | BIEN | Entrar, registrarse y recuperar tienen límite de intentos |  |
| SEG-15 | A | BIEN | La sesión del panel viaja en cookie HttpOnly, Secure y SameSite |  |
| SEG-16 | A | BIEN | La API no acepta peticiones de cualquier origen |  |
| SEG-17 | B | BIEN | Los guiones de mantenimiento (migrar, respaldar) sólo corren por línea de órdenes |  |
| SEG-19 | A | BIEN | Los registros no llevan contraseñas, tokens ni datos personales |  |
| SEG-20 | A | BIEN | Las vistas web dentro de la app están acotadas |  |
| SEG-21 | A | BIEN | La versión de producción sale reducida y ofuscada |  |
| SEG-22 | B | BIEN | La firma no deja contraseñas en el repo |  |
| SEG-24 | A | BIEN | La app pide sólo los permisos que usa y cada uno delicado está justificado |  |
| SEG-57 | B | BIEN | Toda ruta del servidor comprueba quién llama antes de hacer nada, o está declarada pública |  |
| PRI-04 | A | BIEN | Cada biblioteca que manda datos fuera (medición, anuncios, fallos) está declarada |  |
| USO-01 | A | BIEN | Lo que la app mide está declarado: su documento de uso y cada tabla que guarda uso, con los días que se guarda |  |
| USO-02 | A | BIEN | Cada tabla de uso con plazo tiene quién la pode |  |
| USO-03 | A | BIEN | Las tablas de uso no tienen columnas de contenido: ni textos, ni montos, ni nombres, ni contacto, ni coordenadas, ni direcciones de red |  |
| ACT-01 | B | BIEN | La versión mínima y la recomendada del servidor no rebasan la versión que se lanza |  |
| ACT-04 | A | BIEN | versionCode y versionName definidos, y APP.md al día con esa versión |  |
| ACT-05 | M | BIEN | El historial de versiones trae la que se lanza |  |
| ACT-07 | A | BIEN | La versión escrita a mano en el código dice lo mismo que el paquete |  |
| NOT-01 | A | BIEN | Lo que la app notifica coincide con lo declarado: permiso en el manifiesto, se pide en su momento y hay canales |  |
| EXP-01 | A | BIEN | Sin textos de relleno ni de prueba a la vista |  |
| EXP-02 | M | BIEN | Hay tema oscuro |  |
| EXP-03 | M | BIEN | Íconos e imágenes con descripción para lector de pantalla |  |
| EXP-04 | M | BIEN | Nada a la vista en inglés |  |
| CTA-02 | A | BIEN | Si hay contraseña, se puede recuperar |  |
| SOP-03 | A | BIEN | El paracaídas de fallos está instalado y el servidor los recibe |  |
| OPE-01 | B | BIEN | «Dónde vive» está lleno: remoto, servidor, configuración privada, cómo compilar y cómo desplegar |  |
| OPE-03 | M | BIEN | Las tablas que crecen sin fin (fallos, bitácora, operaciones) tienen poda |  |
| OPE-04 | M | BIEN | El servidor fija su zona horaria |  |
| TIE-01 | B | BIEN | El identificador de la app es el definitivo |  |
| WEB-01 | B | BIEN | La sesión de la web no se guarda donde un guion ajeno la pueda leer |  |
| WEB-02 | A | BIEN | Ningún dato se pinta como HTML sin escapar |  |
| WEB-03 | A | BIEN | La web no ejecuta texto como código ni lleva guiones pegados en la página |  |
| WEB-04 | A | BIEN | Lo que la web carga de otro sitio lleva candado de integridad |  |
| WEB-05 | A | BIEN | Cada página declara idioma, juego de caracteres, título y ancho de celular |  |
| WEB-06 | A | BIEN | Al publicar una versión nueva el navegador no se queda con guiones o estilos viejos |  |
| WEB-07 | M | BIEN | Las ligas que abren otra pestaña no le dan control de la página |  |
| WEB-08 | M | BIEN | No quedan rastros de depuración en la web |  |
| WEB-09 | A | BIEN | Los campos de contraseña dejan trabajar al llavero del navegador |  |
| REN-01 | M | BIEN | Nada bloquea el hilo de la pantalla |  |
| REN-03 | M | BIEN | Toda tabla con cuenta_id tiene un índice que empieza por él |  |
| FUT-01 | A | BIEN | Las sumas de dinero caben: centavos en Long, no en Int (un Int truena a los 21 millones de pesos) |  |
| FUT-02 | M | BIEN | Sin pendientes escondidos en el código |  |
| FUT-03 | M | BIEN | Fechas y textos no dependen del idioma del teléfono |  |
| FUT-04 | M | BIEN | Ningún error se traga en silencio fuera de lo no esencial |  |
| COH-01 | B | BIEN | El revisor del motor (revisar.py) no encuentra críticos |  |
| COH-06 | A | BIEN | Todo módulo que la app pregunta existe en el servidor o en un pack |  |
| COH-07 | B | BIEN | Está declarado qué aplica a esta app: cobro, notificaciones, panel, equipo, correo, tienda y estímulos |  |
| COH-08 | A | BIEN | La IA está apagada de verdad (o prendida por su camino) |  |
| COH-10 | A | BIEN | Ningún módulo «hecho» incluye funciones a medias |  |

Escrito por `lanzar.py informe`. No se edita a mano: se vuelve a generar.
