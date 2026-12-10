<?php
declare(strict_types=1);
/*
 * Ruta `cobro_crear`: genera un cobro CoDi por QR o por notificación al celular.
 *   POST {"uid","tipo":"qr|push","monto_centavos","concepto","telefono","vence_seg"}
 * Idempotente por uid: el mismo uid devuelve el mismo cobro (no se cobra dos veces).
 */
require_once __DIR__ . '/../codi.php';
require_once __DIR__ . '/../uso.php';

[$db, $sesion] = ruta_con_sesion('cobro_crear');
exigir_metodo('POST');
$d = leer_json();
$uid = (string)($d['uid'] ?? '');
if (preg_match('/^[0-9a-f-]{36}$/', $uid) !== 1) responder_error('Petición inválida.', 400);
$cobro = codi_crear_cobro($db, $sesion, $uid, [
    'tipo' => (string)($d['tipo'] ?? 'qr'),
    'monto_centavos' => (int)($d['monto_centavos'] ?? 0),
    'concepto' => texto($d, 'concepto', 40),
    'telefono' => preg_replace('/\D/', '', (string)($d['telefono'] ?? '')),
    'vence_seg' => (int)($d['vence_seg'] ?? 0),
]);
try { uso_apuntar($db, $sesion, 'cobros', ($cobro['estado'] ?? '') === 'pendiente'); } catch (Throwable $e) { error_log('uso: ' . $e->getMessage()); }
responder(['cobro' => $cobro]);
