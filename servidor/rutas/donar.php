<?php
declare(strict_types=1);
/*
 * Ruta pública `donar`: quien dona (sin cuenta) pide el QR CoDi o la solicitud a su celular.
 *   POST {"slug","uid","tipo":"qr|push","monto_centavos","telefono","proyecto":<slug opcional>}
 *   GET  ?slug=…&uid=…   estado de ese donativo (para que la página vea cuándo llegó)
 * El cobro va a la CLABE de la fundación: el dinero nunca pasa por Codi. QR con monto 0 = quien
 * dona escribe el monto en su banco. Idempotente por uid. Del celular sólo se guardan 4 dígitos.
 * Límites por IP: 20 donativos cada 10 minutos; 300 consultas por minuto.
 */
require_once __DIR__ . '/../proyectos.php';

$db = base_datos();
$p = prefijo();
$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
ruta_publica($db, $p, $post ? 'donar' : 'donar_estado', $post ? 20 : 300, $post ? 600 : 60, sal_privada());
if ($post) origen_propio();
$d = $post ? leer_json() : $_GET;
$f = fundacion_por_slug($db, (string)($d['slug'] ?? ''));
$uid = (string)($d['uid'] ?? '');
if (!$f || preg_match('/^[0-9a-f-]{36}$/', $uid) !== 1) responder_error('No encontramos esa fundación.', 404);

$q = $db->prepare("SELECT * FROM {$p}_cobros WHERE cuenta_id = ? AND uid = ?");
$q->execute([(int)$f['cuenta_id'], $uid]);
$previo = $q->fetch();
if ($previo && $previo['proposito'] !== 'donativo') responder_error('Petición inválida.', 400);

$salida = static function (array $c): array {
    return ['uid' => $c['uid'], 'tipo' => $c['tipo'], 'monto_centavos' => $c['monto_centavos'], 'estado' => $c['estado'],
            'pagado_centavos' => $c['pagado_centavos'], 'qr_texto' => $c['qr_texto'], 'qr_imagen' => $c['qr_imagen'],
            'telefono_ult4' => $c['telefono_ult4'], 'modo' => $c['modo'], 'error' => $c['error'], 'vence_en' => $c['vence_en']];
};
if (!$post) {
    if (!$previo) responder_error('No encontramos ese donativo.', 404);
    $c = $salida(codi_cobro_publico($previo));
    unset($c['qr_imagen'], $c['qr_texto']);
    responder(['donativo' => $c]);
}
if (!$previo && !fundacion_puede_donar($db, $f)) responder_error('Esta fundación no está recibiendo donativos en este momento.', 409);
$tipo = ($d['tipo'] ?? '') === 'push' ? 'push' : 'qr';
$monto = (int)($d['monto_centavos'] ?? 0);
if ($tipo === 'push' && $monto < 100) responder_error('Para enviarlo a tu celular, el donativo mínimo es de $1.00.', 400);
$proyectoId = null;
$concepto = mb_substr('Donativo ' . $f['nombre'], 0, 40);
if (!$previo && ($d['proyecto'] ?? '') !== '') {
    $pr = proyecto_por_slug($db, (int)$f['cuenta_id'], (string)$d['proyecto']);
    if (!$pr || !proyecto_abierto($pr)) responder_error('Ese proyecto ya no está recibiendo donativos.', 409);
    $proyectoId = (int)$pr['id'];
    $concepto = mb_substr('Donativo ' . $pr['titulo'], 0, 40);
}
$cobro = codi_crear_cobro($db, ['cuenta_id' => (int)$f['cuenta_id'], 'usuario_id' => null], $uid, [
    'tipo' => $tipo, 'monto_centavos' => $monto, 'concepto' => $concepto, 'proposito' => 'donativo',
    'telefono' => preg_replace('/\D/', '', (string)($d['telefono'] ?? '')), 'vence_seg' => $tipo === 'push' ? 900 : 1800,
    'proyecto_id' => $proyectoId,
]);
responder(['donativo' => $salida($cobro)]);
