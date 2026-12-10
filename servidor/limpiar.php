<?php
declare(strict_types=1);
/*
 * Poda de las tablas que crecen solas. Sólo por línea de órdenes, una vez al día (cron):
 *   php limpiar.php              ensayo: dice cuánto borraría
 *   php limpiar.php --aplicar    borra
 *
 * No se podan (registro del dinero y rendición de cuentas): cobros, pagos, cuotas, proyectos,
 * evidencias con sus archivos y declaraciones.
 *
 * Plazos de guardado (días). Son los que promete el aviso de privacidad: si cambian aquí,
 * cambian allá. Una tabla nueva que crezca sola se agrega a esta lista en el mismo commit.
 *
 * - limites:    contadores de intentos por IP; pasados dos días ya no sirven.
 * - fallos:     trazas del paracaídas; un fallo de hace tres meses ya se arregló o ya se repitió.
 * - ops_hechas: memoria de operaciones aplicadas (idempotencia). 180 días cubren de sobra a un
 *               teléfono callado: reintentar algo más viejo no duplica, porque las sumas entran
 *               con INSERT IGNORE por uid y lo demás pierde por fecha.
 * - bitacora:   «lo que hice por ti» y lo que perdió un conflicto; un año para poder revisarlo.
 * - uso_diario:       qué parte usó cada quien (docs/USO.md); 13 meses de detalle. Antes de podar,
 *                     cada mes cerrado queda junto en uso_mensual, sin persona ni cuenta.
 * - estimulos_envios: cada estímulo mandado y qué pasó con él; 13 meses.
 * - sesiones:   las vencidas se borran 30 días después de vencer.
 * - avisos_pey: avisos del proveedor tal como llegaron; 13 meses (cobros y pagos no se podan).
 * - pey_simulado: respuestas del simulador de Pey; 30 días.
 *
 * Además, cada corrida con --aplicar recalcula en qué va cada función (uso_funciones), que no
 * acumula: se reescribe completa.
 *
 * Borra por tandas para no trabar la base. Si el cron deja de correr, alguien debe enterarse
 * (control OPE-30 del lanzamiento).
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }

require_once __DIR__ . '/base.php';
require_once __DIR__ . '/uso.php';

const PLAZOS_DIAS = [
    'limites'    => ['creado_en', 2],
    'fallos'     => ['creado_en', 90],
    'ops_hechas' => ['hecho_en', 180],
    'bitacora'   => ['creado_en', 365],
    'uso_diario'       => ['fecha', 395],
    'estimulos_envios' => ['creado_en', 395],
    'sesiones'         => ['vence_en', 30],      // sesiones vencidas hace más de un mes
    'avisos_pey'       => ['creado_en', 395],    // lo que importa ya quedó en cobros y pagos
    'pey_simulado'     => ['creado_en', 30],     // sólo modo simulado
];
const TANDA = 5000;

$aplicar = in_array('--aplicar', $argv, true);
$db = base_datos();
$prefijo = prefijo();

// Seguimiento de uso: primero el resumen de los meses cerrados (así el detalle se puede podar) y el estado de cada función.
if ($aplicar) {
    try {
        echo 'uso: ' . uso_resumir_meses($db) . ' meses resumidos, ' . uso_calcular_funciones($db) . " estados de función\n";
    } catch (Throwable $e) {
        error_log('limpiar: uso: ' . $e->getMessage());
        echo "uso: no se pudo resumir; hoy NO se poda uso_diario\n";
        $sinResumen = true;
    }
}

foreach (PLAZOS_DIAS as $tabla => [$campos, $dias]) {
    if ($tabla === 'uso_diario' && !empty($sinResumen)) continue;
    $corte = gmdate('Y-m-d H:i:s', time() - $dias * 86400);
    if (!$aplicar) {
        $q = $db->prepare("SELECT COUNT(*) FROM {$prefijo}_{$tabla} WHERE $campos < ?");
        $q->execute([$corte]);
        echo "$tabla: " . (int)$q->fetchColumn() . " filas de más de $dias días\n";
        continue;
    }
    $total = 0;
    $borrar = $db->prepare("DELETE FROM {$prefijo}_{$tabla} WHERE $campos < ? LIMIT " . TANDA);
    do {
        $borrar->execute([$corte]);
        $n = $borrar->rowCount();
        $total += $n;
    } while ($n === TANDA);
    echo "$tabla: $total filas borradas (más de $dias días)\n";
}
echo $aplicar ? "Listo.\n" : "Ensayo. Para borrar: php limpiar.php --aplicar\n";
