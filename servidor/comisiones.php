<?php
declare(strict_types=1);
/*
 * Comisión mensual de Codi (1% de lo recibido) y pausa por no pagar. Sólo por línea de órdenes,
 * a diario (cron): el primer día que corre en un mes genera la comisión del mes anterior a cada
 * fundación que recibió donativos (idempotente: una por mes) y, todos los días, marca vencidas
 * las de más de 10 días y pausa el botón de donar de quien deba. Pagar la reanuda sola.
 *   php comisiones.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/proyectos.php';

$db = base_datos();
$cerrados = proyectos_cerrar_vencidos($db);
$r = fundacion_cobrar_comisiones($db);
echo gmdate('c') . " periodo {$r['periodo']}: {$r['comisiones_nuevas']} comisiones nuevas, {$r['vencidas']} vencidas, {$r['pausadas']} fundaciones pausadas, {$cerrados} proyectos cerrados por fecha\n";
