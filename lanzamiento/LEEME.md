# Expediente de lanzamiento de Codi

Aquí queda la prueba de que la app se puede lanzar. El método, las mesas de expertos y las
reglas están en `LANZAMIENTO.md` del motor; la lista de controles, en su
`lanzamiento/controles.txt`.

| Archivo | Qué es | Quién lo escribe |
|---|---|---|
| `acta.txt` | Un renglón por control que no es automático: estado, fecha, quién y evidencia | Las mesas, quien hace las pruebas y el dueño |
| `hallazgos.txt` | Lo que encuentran las mesas, con su gravedad y su estado | Las mesas; quien arregla y quien comprueba cambian el estado |
| `vueltas.txt` | Qué versión del código (commit) leyó cada vuelta de mesas | `lanzar.py . vuelta completa\|delta\|segunda "<quién>" "<qué leyó>"` |
| `sellos.json` | Qué señales cubría cada descarte a mano, para que una señal nueva no pase tapada | `lanzar.py` (no se edita a mano) |
| `INFORME.md` | El veredicto y todo lo abierto, con el commit que se leyó | `lanzar.py . informe` (no se edita a mano) |

## Cómo se corre

```
python <motor>/herramientas/lanzar.py .                 veredicto de hoy
python <motor>/herramientas/lanzar.py . acta            agrega al acta lo que falte contestar
python <motor>/herramientas/lanzar.py . encargo lista   las mesas que le tocan a esta app
python <motor>/herramientas/lanzar.py . encargo SEG     encargo para la sesión experta de una mesa
python <motor>/herramientas/lanzar.py . --red           además revisa en vivo las ligas declaradas
python <motor>/herramientas/lanzar.py . vuelta delta "<quién>" "<qué leyó>"   anota la versión que juzgaron las mesas
python <motor>/herramientas/lanzar.py . informe         escribe INFORME.md para el dueño
```

Antes de la primera corrida se llena `motor.json → lanzamiento`: qué aplica a esta app
(`cobra`, `notificaciones`, `panel_web`, `equipo`, `correo` en `true` o `false`; `tienda` en
`"play"` o `"apk"`), las ligas (`url_api`, `url_panel`, aviso, términos, borrado de cuenta) y
el correo de soporte. Lo que no se declara cuenta como «sí aplica». Si la app tiene versión
web, sus carpetas van en `lanzamiento.web` y la revisa la mesa WEB.

## Reglas del expediente

- **Evidencia concreta**: qué se hizo, qué salió y dónde quedó la captura o el archivo y la
  línea. «Probado, funciona» no cuenta.
- **Sin datos personales ni secretos** en el acta ni en los hallazgos: se dice dónde están.
- **Un B no se acepta**: se cierra o no se lanza. Un A sólo lo acepta el dueño (`acepta`),
  con motivo, y pasa a «Defectos conocidos» de `docs/APP.md`.
- **Una señal automática falsa** se descarta con un renglón `pasa` o `na` que diga por qué;
  el informe la enseña como «descartado a mano». El descarte vale para las señales de ese día:
  si aparece una nueva, el control vuelve a fallar hasta que se juzgue otra vez y se actualice
  el renglón (fecha y evidencia).
- **Las mesas juzgan una versión**: cada vuelta se anota en `vueltas.txt` con su commit. Si el
  código cambia después, COH-11 falla y lo que cambió pasa por una vuelta de delta.
- **`arreglado` lleva su commit**; «publicado» no es un estado. Un defecto que vive en el
  servidor, la web y la app son tres hallazgos, uno por pieza.
- **Quien arregla no comprueba**: un hallazgo `arreglado` lo pasa a `verificado` otra persona
  u otra sesión.
- **La evidencia de pruebas caduca** (30 días de fábrica, `lanzamiento.vigencia_dias`).
- Cada lanzamiento grande (app nueva, segmento nuevo, cobro nuevo) abre expediente nuevo: el
  anterior se guarda en `lanzamiento/anteriores/AAAA-MM-DD/`.
