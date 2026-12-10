<?php
declare(strict_types=1);
/*
 * Ruta `evidencias`: lo que no es subir un archivo.
 *   POST {"accion":"video","uid","titulo","descripcion","url":"https://…","proyecto":<slug>}
 *   POST {"accion":"retirar","uid","motivo"}   no se borra: queda «retirada» y el motivo es público
 */
require_once __DIR__ . '/../proyectos.php';

[$db, $sesion] = ruta_con_sesion('evidencias');
exigir_metodo('POST');
$p = prefijo();
$cuentaId = $sesion['cuenta_id'];
$d = leer_json();
$uid = (string)($d['uid'] ?? '');
if (preg_match('/^[0-9a-f-]{36}$/', $uid) !== 1) responder_error('Petición inválida.', 400);
$q = $db->prepare("SELECT * FROM {$p}_evidencias WHERE cuenta_id = ? AND uid = ?");
$accion = (string)($d['accion'] ?? '');

if ($accion === 'retirar') {
    $motivo = texto($d, 'motivo', 500);
    if ($motivo === '') responder_error('Escribe por qué la retiras: se ve en público.', 400);
    $db->prepare("UPDATE {$p}_evidencias SET estado = 'retirada', motivo = ?, retirada_en = UTC_TIMESTAMP() WHERE cuenta_id = ? AND uid = ? AND estado = 'publica'")
       ->execute(['La fundación la retiró: ' . $motivo, $cuentaId, $uid]);
    bitacora($db, $cuentaId, $sesion['usuario_id'], 'evidencia_retirar');
} elseif ($accion === 'video') {
    $q->execute([$cuentaId, $uid]);
    if (!$q->fetch()) {
        $url = texto($d, 'url', 300);
        if (preg_match('#^https://[a-z0-9.-]+\.[a-z]{2,}(/[^\s<>"]*)?$#i', $url) !== 1) responder_error('Pega el enlace completo del video (https://…).', 400);
        $titulo = texto($d, 'titulo', 120);
        if ($titulo === '') responder_error('Ponle un título al video.', 400);
        $proyectoId = null;
        if (($d['proyecto'] ?? '') !== '') {
            $pr = proyecto_por_slug($db, $cuentaId, (string)$d['proyecto']);
            if (!$pr || $pr['estado'] === 'oculto') responder_error('No encuentro ese proyecto.', 404);
            $proyectoId = (int)$pr['id'];
        }
        $db->prepare("INSERT INTO {$p}_evidencias (cuenta_id, uid, proyecto_id, tipo, titulo, descripcion, url, usuario_id) VALUES (?, ?, ?, 'video', ?, ?, ?, ?)")
           ->execute([$cuentaId, $uid, $proyectoId, $titulo, texto($d, 'descripcion', 1000), $url, $sesion['usuario_id']]);
        bitacora($db, $cuentaId, $sesion['usuario_id'], 'evidencia_video', ['proyecto' => $proyectoId]);
    }
} else {
    responder_error('Acción inválida.', 400);
}
$q->execute([$cuentaId, $uid]);
$e = $q->fetch();
if (!$e) responder_error('No encuentro esa evidencia.', 404);
responder(['evidencia' => evidencia_publica($e)]);
