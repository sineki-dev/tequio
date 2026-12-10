<?php
declare(strict_types=1);
/*
 * Ruta `cobros`: lista de cobros de la cuenta con filtros combinables y CSV (lección 4).
 *   GET ?estado=pendiente|pagado|vencido|fallido&tipo=qr|push&desde=AAAA-MM-DD&hasta=AAAA-MM-DD&uid=…&formato=csv
 * Totales: lo cobrado (pagos confirmados) en el periodo. Es informativo: el dinero está en el banco.
 */
require_once __DIR__ . '/../codi.php';
require_once __DIR__ . '/../uso.php';

[$db, $sesion] = ruta_con_sesion('cobros');
$p = prefijo();
$donde = ['c.cuenta_id = ?', "c.proposito = 'donativo'"];   // las cuotas de Codi van aparte (ruta fundacion)
$args = [$sesion['cuenta_id']];
$f = static function (string $k): string { return (string)($_GET[$k] ?? ''); };
if (preg_match('/^[0-9a-f-]{36}$/', $f('uid')) === 1) { $donde[] = 'c.uid = ?'; $args[] = $f('uid'); }
if (in_array($f('tipo'), ['qr', 'push'], true)) { $donde[] = 'c.tipo = ?'; $args[] = $f('tipo'); }
if (in_array($f('estado'), ['pendiente', 'pagado', 'fallido', 'cancelado'], true)) { $donde[] = 'c.estado = ?'; $args[] = $f('estado'); }
if ($f('estado') === 'vencido') { $donde[] = "c.estado IN ('pendiente','creando') AND c.vence_en < UTC_TIMESTAMP()"; }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f('desde')) === 1) { $donde[] = 'c.creado_en >= ?'; $args[] = $f('desde') . ' 00:00:00'; }
// Instante exacto en UTC (la web manda la medianoche local de quien mira): «hoy» es el día de la persona, no el del servidor.
if (preg_match('/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2}:\d{2})Z$/', $f('desde'), $m) === 1) { $donde[] = 'c.creado_en >= ?'; $args[] = $m[1] . ' ' . $m[2]; }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f('hasta')) === 1) { $donde[] = 'c.creado_en < ? + INTERVAL 1 DAY'; $args[] = $f('hasta') . ' 00:00:00'; }
$where = implode(' AND ', $donde);
$q = $db->prepare("SELECT c.* FROM {$p}_cobros c WHERE $where ORDER BY c.id DESC LIMIT 500");
$q->execute($args);
$cobros = array_map(static function (array $r): array {
    $c = codi_cobro_publico($r);
    unset($c['qr_imagen']);
    return $c;
}, $q->fetchAll());

if ($f('formato') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="cobros.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['creado (UTC)', 'tipo', 'concepto', 'monto', 'pagado', 'estado', 'modo']);
    foreach ($cobros as $c) {
        $concepto = preg_match('/^[=+\-@]/', $c['concepto']) ? "'" . $c['concepto'] : $c['concepto'];   // sin fórmulas en hojas de cálculo
        fputcsv($out, [$c['creado_en'], $c['tipo'], $concepto, number_format($c['monto_centavos'] / 100, 2, '.', ''),
                       number_format($c['pagado_centavos'] / 100, 2, '.', ''), $c['estado'], $c['modo']]);
    }
    exit;
}

$t = $db->prepare("SELECT COALESCE(SUM(pg.monto_centavos), 0) AS cobrado, COUNT(*) AS pagos FROM {$p}_pagos pg
                    JOIN {$p}_cobros c ON c.id = pg.cobro_id WHERE $where AND pg.estado IN ('confirmado','revision')");
$t->execute($args);
$tot = $t->fetch();
try { uso_apuntar($db, $sesion, 'cobros'); } catch (Throwable $e) { error_log('uso: ' . $e->getMessage()); }
responder(['cobros' => $cobros, 'cobrado_centavos' => (int)$tot['cobrado'], 'pagos' => (int)$tot['pagos']]);
