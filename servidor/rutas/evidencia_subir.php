<?php
declare(strict_types=1);
/*
 * Ruta `evidencia_subir`: sube una foto o un PDF de evidencia (factura, recibo, documento).
 *   POST con el archivo como cuerpo (Content-Type del archivo) y los datos en la dirección:
 *   ?uid=…&tipo=foto|factura|recibo|documento&titulo=…&descripcion=…&proyecto=<slug>&gasto_centavos=…&fecha_gasto=AAAA-MM-DD
 * Hasta 10 MB (nginx deja pasar 12 MB sólo a esta ruta). Idempotente por uid. Queda pública.
 */
require_once __DIR__ . '/../proyectos.php';
require_once __DIR__ . '/../uso.php';

[$db, $sesion] = ruta_con_sesion('evidencias');
exigir_metodo('POST');
origen_propio();
$p = prefijo();
$cuentaId = $sesion['cuenta_id'];
$d = $_GET;
$uid = (string)($d['uid'] ?? '');
if (preg_match('/^[0-9a-f-]{36}$/', $uid) !== 1) responder_error('Petición inválida.', 400);
$q = $db->prepare("SELECT * FROM {$p}_evidencias WHERE cuenta_id = ? AND uid = ?");
$q->execute([$cuentaId, $uid]);
if ($ya = $q->fetch()) responder(['evidencia' => evidencia_publica($ya)]);

$tipo = (string)($d['tipo'] ?? '');
if (!in_array($tipo, ['foto', 'factura', 'recibo', 'documento'], true)) responder_error('Elige qué es: foto, factura, recibo o documento.', 400);
$titulo = texto($d, 'titulo', 120);
if ($titulo === '') responder_error('Ponle un título a la evidencia.', 400);
$desc = texto($d, 'descripcion', 1000);
$proyectoId = null;
if (($d['proyecto'] ?? '') !== '') {
    $pr = proyecto_por_slug($db, $cuentaId, (string)$d['proyecto']);
    if (!$pr || $pr['estado'] === 'oculto') responder_error('No encuentro ese proyecto.', 404);
    $proyectoId = (int)$pr['id'];
}
$gasto = ($d['gasto_centavos'] ?? '') !== '' ? max(0, (int)$d['gasto_centavos']) : null;
$fecha = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($d['fecha_gasto'] ?? '')) === 1 ? (string)$d['fecha_gasto'] : null;

$datos = (string)file_get_contents('php://input', false, null, 0, ARCHIVO_MAX_BYTES + 1);
[$nombre, $mime, $bytes, $sha] = evidencia_guardar_archivo($cuentaId, $datos);
$db->prepare("INSERT INTO {$p}_evidencias (cuenta_id, uid, proyecto_id, tipo, titulo, descripcion, gasto_centavos, fecha_gasto, archivo, mime, bytes, sha256, usuario_id)
              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
   ->execute([$cuentaId, $uid, $proyectoId, $tipo, $titulo, $desc, $gasto, $fecha, $nombre, $mime, $bytes, $sha, $sesion['usuario_id']]);
bitacora($db, $cuentaId, $sesion['usuario_id'], 'evidencia_subir', ['tipo' => $tipo, 'proyecto' => $proyectoId]);
try { uso_apuntar($db, $sesion, 'evidencias', true); } catch (Throwable $e) { error_log('uso: ' . $e->getMessage()); }
$q->execute([$cuentaId, $uid]);
responder(['evidencia' => evidencia_publica($q->fetch())]);
