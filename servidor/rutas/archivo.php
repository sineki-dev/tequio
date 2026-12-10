<?php
declare(strict_types=1);
/*
 * Ruta pública `archivo`: entrega el archivo de una evidencia pública de una fundación publicada.
 *   GET ?e=<uid de la evidencia>
 * Fotos en línea; PDF como descarga. Sin ejecución posible: nosniff y CSP sandbox.
 * Límite: 300 por minuto por IP.
 */
require_once __DIR__ . '/../proyectos.php';

$db = base_datos();
$p = prefijo();
ruta_publica($db, $p, 'archivo', 300, 60, sal_privada());
exigir_metodo('GET');
$uid = (string)($_GET['e'] ?? '');
if (preg_match('/^[0-9a-f-]{36}$/', $uid) !== 1) responder_error('No existe.', 404);
$q = $db->prepare("SELECT e.cuenta_id, e.archivo, e.mime, e.sha256, e.titulo FROM {$p}_evidencias e JOIN {$p}_fundaciones f ON f.cuenta_id = e.cuenta_id
                    WHERE e.uid = ? AND e.estado = 'publica' AND e.archivo IS NOT NULL AND f.estado IN ('aprobada','pausada') LIMIT 1");
$q->execute([$uid]);
$e = $q->fetch();
if (!$e || preg_match('/^[0-9a-f]{32}\.(jpg|png|pdf)$/', (string)$e['archivo']) !== 1) responder_error('No existe.', 404);
$ruta = archivos_dir() . '/' . (int)$e['cuenta_id'] . '/' . $e['archivo'];
if (!is_file($ruta)) responder_error('No existe.', 404);
$pdf = $e['mime'] === 'application/pdf';
$nombre = preg_replace('/[^A-Za-z0-9 _-]/', '', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string)$e['titulo']) ?: 'evidencia') ?: 'evidencia';
header('Content-Type: ' . ($pdf ? 'application/pdf' : $e['mime']));
header('Content-Length: ' . filesize($ruta));
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");
header('ETag: "' . $e['sha256'] . '"');
header('Content-Disposition: ' . ($pdf ? 'attachment' : 'inline') . '; filename="' . substr($nombre, 0, 60) . '.' . pathinfo($e['archivo'], PATHINFO_EXTENSION) . '"');
readfile($ruta);
