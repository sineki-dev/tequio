<?php
declare(strict_types=1);
/*
 * Ruta `portada_subir`: pone o cambia la foto de portada de la fundación o de un proyecto suyo.
 *   POST con la foto como cuerpo (image/jpeg|png|webp) y ?proyecto=<slug> opcional.
 * La web la achica antes (nginx deja 256 KB). La anterior se borra: la portada es adorno, no
 * evidencia. Mismo permiso que proyectos.
 */
require_once __DIR__ . '/../proyectos.php';
require_once __DIR__ . '/../uso.php';

[$db, $sesion] = ruta_con_sesion('proyectos');
exigir_metodo('POST');
origen_propio();
$p = prefijo();
$cuentaId = $sesion['cuenta_id'];
$f = fundacion_de_cuenta($db, $cuentaId);
if (!$f) responder_error('Primero completa los datos de tu fundación.', 409);
$pr = null;
if (($_GET['proyecto'] ?? '') !== '') {
    $pr = proyecto_por_slug($db, $cuentaId, (string)$_GET['proyecto']);
    if (!$pr || $pr['estado'] === 'oculto') responder_error('No encuentro ese proyecto.', 404);
}
$datos = (string)file_get_contents('php://input', false, null, 0, ARCHIVO_MAX_BYTES + 1);
$nombre = portada_guardar($cuentaId, $datos);
if ($pr) {
    $db->prepare("UPDATE {$p}_proyectos SET portada = ? WHERE id = ? AND cuenta_id = ?")->execute([$nombre, (int)$pr['id'], $cuentaId]);
    portada_borrar($cuentaId, $pr['portada'] ?? null);
} else {
    $db->prepare("UPDATE {$p}_fundaciones SET portada = ? WHERE cuenta_id = ?")->execute([$nombre, $cuentaId]);
    portada_borrar($cuentaId, $f['portada'] ?? null);
}
bitacora($db, $cuentaId, $sesion['usuario_id'], 'portada_subir', ['proyecto' => $pr ? (int)$pr['id'] : null]);
try { uso_apuntar($db, $sesion, $pr ? 'proyectos' : 'fundacion', true); } catch (Throwable $e) { error_log('uso: ' . $e->getMessage()); }
responder(['portada' => portada_url((string)$f['slug'], $pr ? (string)$pr['slug'] : null, $nombre)]);
