<?php
declare(strict_types=1);
/*
 * Ruta `cuota_pagar` (sólo el dueño): genera el QR CoDi para pagarle a Codi una cuota.
 *   POST {"uid", "inscripcion": true}   la inscripción ($1,500, una vez; la crea si falta)
 *   POST {"uid", "cuota": <id>}          una comisión pendiente o vencida
 * El cobro va a la CLABE de Codi, nunca sale de los donativos. Idempotente por uid.
 */
require_once __DIR__ . '/../fundaciones.php';

[$db, $sesion] = ruta_con_sesion('cuota_pagar');
exigir_metodo('POST');
$p = prefijo();
$d = leer_json();
$uid = (string)($d['uid'] ?? '');
if (preg_match('/^[0-9a-f-]{36}$/', $uid) !== 1) responder_error('Petición inválida.', 400);
$cuentaId = $sesion['cuenta_id'];

if (!empty($d['inscripcion'])) {
    $cuota = fundacion_inscripcion($db, $cuentaId);
} else {
    $q = $db->prepare("SELECT * FROM {$p}_cuotas WHERE id = ? AND cuenta_id = ?");
    $q->execute([(int)($d['cuota'] ?? 0), $cuentaId]);
    $cuota = $q->fetch();
    if (!$cuota) responder_error('No encuentro esa cuota.', 404);
}
if (!in_array($cuota['estado'], ['pendiente', 'vencida'], true)) responder_error('Esa cuota ya está pagada.', 409);
$concepto = $cuota['tipo'] === 'inscripcion' ? 'Inscripcion Tequio' : 'Comision Tequio ' . $cuota['periodo'];
$cobro = codi_crear_cobro($db, $sesion, $uid, ['tipo' => 'qr', 'monto_centavos' => (int)$cuota['monto_centavos'], 'concepto' => $concepto,
                                              'proposito' => 'cuota', 'cuota_id' => (int)$cuota['id'], 'vence_seg' => 1800]);
if (($cobro['proposito'] ?? '') !== 'cuota') responder_error('Petición inválida.', 400);
responder(['cobro' => $cobro, 'cuota' => fundacion_cuota_publica($cuota)]);
