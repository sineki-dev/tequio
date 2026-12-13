# Entrega al Hackatón México 2026 (12 dic 2026, 23:59 CDMX)

Borrador para que Fernando lo revise y lo pegue. Nada se envía sin su visto bueno.

- **Nombre:** Tequio
- **Demo pública:** https://tequio.fulldi.com (directorio, donar sin registro) · cuenta de demostración
  de fundación: credenciales en `B:\Apps\HACKATON\codi-demo-credenciales.txt` (fuera del repo).
- **Corre con Pey en producción (dinero real)** desde el 12 dic 2026: se puede donar de verdad a la
  fundación de demostración (ver «Estado honesto» abajo).

## Descripción (≈480 palabras)

**Tequio: donativos directos por CoDi, con cuentas claras.**

En los pueblos de México, el tequio es el trabajo que cada familia aporta para lo común: el camino,
la escuela, el agua. Tequio lleva esa idea a lo digital. Es un directorio de fundaciones verificadas
donde cualquier persona dona en dos minutos desde la app de su banco, sin descargar nada ni
registrarse, y ve en qué se gastó cada peso.

**El problema.** Donar en línea en México cuesta: las plataformas cobran de 3% a 8% por donativo, el
dinero tarda días en llegar y casi nunca se sabe qué pasó con él. Las fundaciones pequeñas no
tienen terminal ni presupuesto para comisiones, y la gente desconfía.

**Cómo usa la API de Pey.** CoDi es el centro de todo el flujo:
1. **Alta de la cuenta de la fundación** (`POST /bank-account`): la fundación registra su CLABE y
   Tequio consulta su estado (`GET /bank-account/{id}`) hasta que Banxico la activa. Sólo entonces
   puede recibir.
2. **Donar con QR** (`POST /codi/qr`): quien dona elige monto y Tequio genera un cobro CoDi con
   vencimiento, concepto y referencia, dirigido a la cuenta de la fundación. Se escanea con la app
   del banco.
3. **Donar al celular** (`POST /codi/pn`): en el teléfono, quien dona escribe su número y le llega
   la solicitud de cobro a su app bancaria; sólo confirma.
4. **Confirmación segura:** el aviso de Pey (webhook) se verifica con su firma HMAC, y **además** se
   consulta de vuelta la transacción (`GET /transaction/{id}`) antes de darla por pagada. Cada
   cobro es idempotente por un identificador único, así que reintentos o avisos repetidos no duplican
   nada.
5. **Cobro en persona:** desde la app Android, la fundación cobra en un evento o en su ventanilla
   con QR o solicitud al celular.

**Sin custodia.** El dinero nunca pasa por Tequio: va de la cuenta de quien dona a la cuenta de la
fundación. El modelo de negocio son cobros CoDi aparte a la fundación (inscripción y 1% mensual de lo
recibido), nunca un descuento al donativo. En emergencias por desastre, las campañas van sin
comisión.

**Rendición de cuentas.** Cada fundación crea proyectos con meta (estilo fondeo) y publica
evidencias: fotos sin metadatos, facturas en PDF y videos enlazados. Las evidencias nunca se borran,
sólo se retiran con un motivo público. Al final, una representante firma una declaración bajo
protesta de decir verdad que fija lo recibido y lo ejercido, con la huella de las evidencias. Quien
dona ve la barra de avance, lo comprobado y las pruebas.

**Ejecución técnica.** Servidor PHP 8.3 + MariaDB con migraciones, permisos del lado del servidor,
SQL preparado, límites por ruta y cabeceras de seguridad; web sin frameworks (mapa con Leaflet y
modo claro/oscuro) y app Android nativa para la fundación. Pruebas de punta a punta automatizadas.

**Impacto.** Más donativos que llegan completos, fundaciones pequeñas que cobran sin terminal, y
confianza basada en pruebas públicas. CoDi deja de ser «otra forma de pago» y se vuelve la forma de
ayudar.

## Estado honesto (para no sobreprometer)

- **Pey está en producción**: los cobros CoDi son reales. Las fundaciones que se ven son
  **ficticias** (marcadas «Ejemplo») y sus donativos y evidencias anteriores son de ejemplo.
- Sólo **«Fundación Raíces Comunitarias»** (la de demostración) recibe donativos reales, y su CLABE
  es la del titular de las llaves de Pey (Fernando), como piden las reglas (§7.3). La página lo
  avisa: el dinero llega al desarrollador, no a una fundación. Las demás fundaciones de ejemplo no
  reciben.
- Para que funcione hace falta: la CLABE de Fernando dada de alta desde el panel de la cuenta demo
  («Mi CLABE») y activa en Banxico, y el webhook del portal de Pey apuntando a
  `https://tequio.fulldi.com/api/webhook_pey.php`.
- La app Android (0.9) está compilada y en DeviceBridge, pero aún no se ha probado en un teléfono.

## Guion del video (2 a 3 minutos)

| Tiempo | Pantalla | Qué se dice |
|---|---|---|
| 0:00–0:15 | Portada de Tequio | «En los pueblos de México, el tequio es lo que cada quien aporta para lo común. Tequio lo lleva a lo digital: donativos directos por CoDi, con cuentas claras.» |
| 0:15–0:35 | Portada: proyectos con meta y mapa | «Es un directorio de fundaciones verificadas. Cada una tiene proyectos con meta, y se ven en el mapa.» |
| 0:35–1:05 | Elegir «Cocina comunitaria» → Donar $200 → QR | «Elijo un proyecto y un monto. Tequio crea un cobro CoDi con la API de Pey, directo a la cuenta de la fundación. Lo escaneo con la app de mi banco. Sin registro y sin comisión al donativo.» |
| 1:05–1:20 | Opción «Solicitud a mi celular» | «En el teléfono es más fácil: pongo mi número y me llega la solicitud de cobro a mi banco.» |
| 1:20–1:35 | Pago confirmado, barra de avance sube | «Pey avisa del pago; Tequio verifica la firma y vuelve a consultar la transacción antes de darla por buena.» |
| 1:35–2:05 | Evidencias: foto, factura PDF, declaración | «Lo más importante: en qué se gastó. La fundación sube fotos, facturas y firma una declaración bajo protesta. Nada se borra: si algo se retira, queda el motivo.» |
| 2:05–2:25 | Entrar con la cuenta demo → panel → app Android | «La fundación administra todo desde su panel y cobra en persona desde la app.» |
| 2:25–2:45 | Cierre con logo | «El dinero nunca pasa por Tequio: va de tu banco a la fundación. Tequio: ayudar, con cuentas claras.» |

Al grabar: decir en voz o en un letrero que **las fundaciones son ficticias y que el donativo de la
demo es real, pero llega a la cuenta del desarrollador** (reglas §7.3). Para la escena del QR, haz
un donativo real chico (por ejemplo $10) a «Cocina comunitaria» y graba cómo se confirma solo.
