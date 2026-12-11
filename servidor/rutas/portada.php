<?php
declare(strict_types=1);
/*
 * Ruta pública `portada`: entrega la foto de portada de una fundación publicada o de uno de sus
 * proyectos (no ocultos).   GET ?f=<slug>[&p=<proyecto>]
 * JPG sin metadatos, en línea y en caché (la URL cambia con la foto). Límite: 600 por minuto por IP.
 */
require_once __DIR__ . '/../proyectos.php';

$db = base_datos();
$p = prefijo();
ruta_publica($db, $p, 'portada', 600, 60, sal_privada());
exigir_metodo('GET');
$f = fundacion_por_slug($db, (string)($_GET['f'] ?? ''));
if (!$f || !in_array($f['estado'], ['aprobada', 'pausada'], true) || ((int)$f['ejemplo'] === 1 && pey_modo() !== 'simulado')) responder_error('No existe.', 404);
$nombre = $f['portada'] ?? null;
if (($_GET['p'] ?? '') !== '') {
    $pr = proyecto_por_slug($db, (int)$f['cuenta_id'], (string)$_GET['p']);
    if (!$pr || $pr['estado'] === 'oculto') responder_error('No existe.', 404);
    $nombre = $pr['portada'] ?? null;
}
if ($nombre === null || preg_match('/^p[0-9a-f]{30}\.jpg$/', (string)$nombre) !== 1) responder_error('No existe.', 404);
$ruta = archivos_dir() . '/' . (int)$f['cuenta_id'] . '/' . $nombre;
if (!is_file($ruta)) responder_error('No existe.', 404);
header_remove('Cache-Control');
header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize($ruta));
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");
header('Cache-Control: public, max-age=604800, immutable');
readfile($ruta);
