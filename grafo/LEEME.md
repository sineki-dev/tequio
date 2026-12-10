# Grafo de Codi

Fuente única de funciones, módulos y planes. **No leas los .txt completos**: pregunta lo que necesitas.

```
python <motor>/herramientas/grafo.py grafo validar
python <motor>/herramientas/grafo.py grafo ver nuc.sincronia
python <motor>/herramientas/grafo.py grafo buscar respaldo
python <motor>/herramientas/grafo.py grafo reuso mostrador
python <motor>/herramientas/grafo.py grafo pendientes      # idea y diseño
```

## nodos.txt — `id|tipo|estado|nombre|desc`
- **id**: `rama.funcion` (el prefijo es la rama), `mod.x`, `plan.x`.
- **tipo**: `plan` · `rama` · `fn` · `mod`.
- **estado**: `idea` · `diseño` · `hecho`.

## aristas.txt — `de|rel|a1,a2,…`
- `req` necesita (sin ciclos) · `ali` le pasa datos · `inc` el módulo o plan la incluye.

## reuso.txt — `id|familias|nota`
Qué pieza **hecha** le sirve a qué familias (`todos` o las de `familias.txt`). Nota ≤ 120 caracteres.

## familias.txt — una familia por renglón

## herramientas.txt — `id|efecto|permiso|params|confirma`
Qué funciones del grafo puede usar la IA (`docs/IA.md`). Sin renglón aquí, la IA no la ve.
- **id**: una `fn` de `nodos.txt`. Sólo se exportan las que están `hecho`.
- **efecto**: `lee` · `escribe` · `envia` (sale algo a otra persona) · `dinero`.
- **permiso**: la casilla del rol que la autoriza (la misma clave que usa el servidor), o `todos`.
- **params**: `nombre:tipo` separados por coma; tipo `texto` · `entero` · `centavos` · `fecha` ·
  `uid` · `si_no`; `?` al final = opcional (`nota:texto?`). Vacío = sin datos.
- **confirma**: `no` · `si` · `dueno`. `envia` y `dinero` nunca pueden ser `no`.

```
python <motor>/herramientas/grafo.py grafo herramientas   # catálogo en JSON para el modelo
```
