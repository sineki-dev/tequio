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
| Pasar Pey a producción: webhook del portal a `codi.fulldi.com`, prueba real de $0.01 autorizada por Fernando, confirmar la firma de los avisos | L | Sí | S |
| Aviso de privacidad y términos (datos financieros = delicados; LFPDPPP 2025) aprobados por Fernando y aceptados al registrarse | L | No | M |
| Opinión legal: que orquestar cobros CoDi sin custodia no requiere autorización (Ley Fintech, PLD/agregadores) | L | — | — |
| Recuperar contraseña y verificar el correo | L | No | M |
| Probar la app en un teléfono real (entrar, cobrar, pagado) y decidir la llave de firma de producción | L | No | S |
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
| Calculadora de cuota (meta × plazo) con precio visible antes de registrarse; cobro de cuotas por CoDi a la cuenta de la plataforma | L | Parcial | M |
| Revisión de proyectos: cuota de revisión pagada → investigación con IA → aprobación clara o caso a persona; motivos y una corrección gratis | L | No | L |
| Verificación de identidad formal (INE/CURP, titular de la CLABE = founder) con proveedor | L | No | M |
| Extras: destacado, página con marca, recibos para aportantes, quitar marca, propina a la plataforma | D | Parcial | M |
