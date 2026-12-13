# Faltantes: lo que se va a pedir en plena operación

**Propuesta: nada de aquí está construido ni decidido.** Lo decidido pasa a `DECISIONES.md`;
lo construido, a `APP.md` (y se borra de aquí).

## Cómo leer las tablas

- **Prioridad**: **L** antes de lanzar · **M** primer mes · **D** después.
- **Config**: **Sí** con pack o ajuste del servidor · **Parcial** código genérico una vez y cada
  segmento lo configura · **No** código propio.
- **Tamaño**: **S** ≤ 1 día · **M** 2–4 días · **L** 1–2 semanas.
- Id del grafo entre paréntesis si ya existe como `idea`.

## Detrás del mostrador (repasar en cada segmento)

Mercancía que sale sin venta · el dueño se lleva algo · dinero que entra o sale sin ser venta ·
cosas que se rompen · gente que se equivoca o falta · recados perdidos · varios socios · lo que
pide el gobierno · lo de antes del sistema (saldos iniciales) · excepciones por persona ·
reportes con filtros y CSV · comprobantes después · notas por renglón · vocabulario del cliente.

## Transversal

| Función | Prioridad | Config | Tamaño | Nota |
|---|---|---|---|---|

## (Segmento)

| Función | Prioridad | Config | Tamaño | Nota |
|---|---|---|---|---|

## Núcleo y cobro (Codi, 10 dic 2026)

| Qué | Prioridad | Config | Tamaño |
|---|---|---|---|
| Pey ya en producción (12 dic 2026). Falta: webhook del portal a `tequio.fulldi.com`, CLABE de Fernando en la cuenta demo, primer donativo real chico y confirmar la firma de los avisos | L | Sí | S |
| Aviso de privacidad y términos (datos financieros = delicados; LFPDPPP 2025) aprobados por Fernando y aceptados al registrarse | L | No | M |
| Opinión legal: que orquestar donativos CoDi sin custodia y cobrar 1% aparte no requiere autorización (Ley Fintech, LFPIORPI y la reforma de agregadores), y que Pey cubre este uso | L | — | — |
| Recuperar contraseña y verificar el correo | L | No | M |
| Quitar la cuenta de demostración (`demo@demo.codi.test`, `pruebas/demo.py`) antes de lanzar con dinero real | L | Sí | S |
| Probar la app 0.6 en un teléfono real (entrar, donativos, cobrar en persona) y decidir la llave de firma de producción | L | No | S |
| La app pide `estado` al abrir (freno de versión, novedades) y `tiene()` por módulo | L | Parcial | S |
| Copia de la base fuera de fulldi y alerta si la poda o el respaldo no corren (T25, T28) | L | No | S |
| Pagos en revisión: aceptar, devolver o corregir con motivo (`cob.revision`) | M | No | M |
| Cerrar en la base los cobros vencidos (tarea diaria) | M | No | S |
| Invitar al equipo (cajeros) con roles | M | Parcial | M |
| QR fijo de mostrador sin monto (`cob.qr_fijo`) | M | No | S |
| Paginación de cobros arriba de 500 | M | No | S |
| Comprobante: enlace al CEP de Banxico con la clave de rastreo | M | No | S |
| Avisos al dueño cuando llega un pago (push/correo) | M | Parcial | M |
| Nombre y dominio definitivos (sin «Fondeadora» ni que parezca de Banxico) | L | Sí | S |
| **Fundaciones (10 dic 2026)** | | | |
| CLABE de Codi registrada en Pey y su `bankAccountId` en `pey.cuenta_plataforma` (sin ella no se cobran cuotas con dinero real) | L | Sí | S |
| CFDI mensual de la comisión y de la inscripción (las donatarias lo necesitan para justificar gasto de administración, tope 5%) | L | No | M |
| Avisos por correo a la fundación: aprobada, corrección, comisión generada y por vencer (`fun.avisos`) | L | No | S |
| Fernando como administrador: crear su cuenta y `php servidor/admin.php <correo>` | L | Sí | S |
| Documentos para revisar (acta constitutiva, constancia de donataria, estado de cuenta con la CLABE) y verificación de identidad del representante | L | No | M |
| Comprobante para donantes con la clave de rastreo (CEP) para pedir su recibo deducible (`fun.recibos`) | M | No | S |
| La fundación pone su punto en el mapa (ciudad, nunca domicilio) desde su panel (`fun.mapa`) | M | No | S |
| Proveedor de mosaicos del mapa para tráfico real (la política de tile.openstreetmap.org no es para uso intenso) | M | Sí | S |
| Antes de lanzar: `pruebas/ejemplos.py … quitar` (las de ejemplo ya se esconden solas en producción) | L | No | S |
| Copia de `/srv/codi/archivos` fuera de fulldi (hoy: tar diario 7 días en el mismo servidor) | L | No | S |
| Aviso a donantes de un proyecto cuando la fundación publica evidencias o declara (con su permiso) | M | No | M |
| Reportar una evidencia sospechosa (el público avisa a Codi) | M | No | S |
| Campañas: aviso a fundaciones de la zona cuando se abre una emergencia | M | No | M |
| Campañas: imagen o logo (con permiso del dueño de la marca) | L | No | S |
| Subir evidencias desde la app (cámara) | M | No | M |
| Fotos de la fundación y causa en la app nativa con diseño propio | D | No | M |
| Propina voluntaria del donante a Codi como cobro aparte | D | No | S |
