# Codi, función por función (al día con la 0.1, versionCode 1 · 10 dic 2026)

**Qué es**: la referencia exacta de lo que la app hace **hoy**. Si algo no está aquí, la app no
lo hace. Lo que falta: `FALTANTES.md`; lo que no se hará ahora: `IDEAS.md`.

**Regla**: quien cambie la app actualiza en el **mismo commit** este documento y el grafo, y
sube la versión del encabezado.

Código de la app: (ruta). Dinero en **centavos**; todo vive en la base local y funciona **sin
internet** salvo donde se dice. Servidor: (ruta de la API).

**Horas**: el servidor (PHP y base) trabaja en **UTC** (`servidor/base.php`) y el teléfono manda sus
horas en UTC; la hora local se pone al mostrar.

# 1. Cómo decide la app qué ve cada cuenta

- Módulos = los del segmento (pack) + extras del segmento ± excepciones de la cuenta. Llegan al
  abrir y en la revisión periódica. Un módulo desconocido se ignora.
- `tiene(x)`: (archivo:línea).

| Segmento | Familia | Módulos | Pack |
|---|---|---|---|
| (ejemplo) | mostrador | cobros, clientes | `segmentos/ejemplo.json` |

# 2. Núcleo: lo que tiene toda cuenta

### Acceso y cuenta — `nuc.acceso`
### Respaldo y sincronía — `nuc.sincronia` (último respaldo probado y restaurado: fecha)
### Actualización — `nuc.actualizar`
### Roles y permisos — `equ.roles`
### Reporte de fallos — `nuc.fallos`

`app/App.kt` instala el paracaídas al arrancar y manda la traza de la caída anterior a
`servidor/rutas/fallo.php` (pública, 20 por hora por IP). Sólo viaja la pila, la versión y el
identificador al azar de la instalación; nada del cliente.

### Plazos de guardado — `servidor/limpiar.php` (cron diario)

| Qué | Se guarda |
|---|---|
| Contadores de intentos por IP (`limites`) | 2 días |
| Fallos de la app (`fallos`) | 90 días |
| Operaciones ya aplicadas (`ops_hechas`) | 180 días |
| Bitácora (`bitacora`) | 365 días |

Son los plazos que promete el aviso de privacidad: se cambian en los dos lados.

# 3. Funciones comunes

# 4. Por segmento

# 5. Rutas del servidor

**Sin token**: `fallo`, `login`, `registro` (cada una con `ruta_publica()`: límite por IP).
**Con token**: `inicio`, `estado`, `sync_subir`, `sync_bajar`.
**Lo que todo el equipo puede**: (lista). **Lo que suma cada rol**: (archivo).

# 6. Defectos conocidos (lo que hace hoy y no debería)

Al arreglar uno, se borra de aquí.

# 7. Índice: función → grafo → archivo
