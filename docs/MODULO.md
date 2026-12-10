# El módulo estándar de Codi

La biblia de construcción. **Se automejora**: cuando un módulo tope con algo que este estándar no
cubre, primero se escribe aquí (bitácora al final, con fecha) y después se construye.

## Cómo nace un módulo

1. **Señal o hueco**: un cliente lo pide, o `FALTANTES.md` lo marca **L** o **M**.
2. **Reuso**: `grafo.py reuso <familia>`; si ya existe una pieza, se configura en el pack.
3. **Construcción con estas piezas**, austero: lo mínimo que resuelve el hueco.
4. **Lista de seguridad** (abajo). Lo que no pasa, no entra.
5. **Apagado** en el binario; piloto; segmento.

## Las piezas

| # | Pieza | Qué debe tener |
|---|---|---|
| 1 | Grafo | Nodo `mod.x` con sus `fn`, `req`/`ali`/`inc`; `validar` limpio; fila en `reuso.txt` si sirve a otras familias |
| 2 | Interruptor | Clave del módulo, valor de fábrica, en qué segmentos se prende |
| 3 | Datos | Migración nueva `NNN_x.sql` (servidor) + `crearTablas` idempotente y versión de base arriba (teléfono). Toda tabla: `cuenta_id`, `uid`, `creado_en`, `actualizado_en` |
| 4 | Operación | Una sola función que aplica cada acción (`aplicarOp`), idempotente por `uid`, como suma o valor absoluto |
| 5 | Servidor | Ruta con sesión + cuenta + rol (lista blanca); SQL preparado con `cuenta_id = ?`; bitácora |
| 6 | Pantalla | `tiene("x")` + `puedeVer`; vocabulario del pack; claro, oscuro, celular |
| 7 | Permisos | Clave de permiso → pantallas (app) y → rutas (servidor), la misma en los dos lados |
| 8 | Sin red | Qué guarda local y qué funciona sin internet; si nada, se dice |
| 9 | Documento | `APP.md` en el mismo commit; novedad ligada al módulo |

## Lista de seguridad

1. Toda ruta revisa sesión, cuenta y rol antes de leer nada.
2. Toda consulta de cliente filtra por `cuenta_id`, también en `UPDATE`, `DELETE` y lecturas por id.
3. Sólo sentencias preparadas.
4. Toda entrada validada y recortada; dinero en centavos enteros; fechas con expresión regular.
5. Toda salida escapada (también atributos).
6. POST del panel con CSRF; endpoints públicos con honeypot u Origin y límite por IP.
7. Bitácora en cada escritura, con ids y sin datos personales.
8. Secretos sólo en la configuración privada del servidor.
9. Nada de ejecutar órdenes del sistema ni rutas de archivos que vengan del cliente.
10. Nada de segundo plano puede tirar la app.

## Evolución de un módulo en uso

Clon con la mejora → prueba con cuenta demo → anclaje gradual por lotes → sustitución. Nunca se
modifica en caliente; nunca se cambia el significado de una columna.

## Bitácora de la biblia

- 10 dic 2026: nace con la plantilla del motor de Sineki v1.0.
