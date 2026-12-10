<?php
declare(strict_types=1);
/*
 * Ruta `declarar` (sólo el dueño: quien representa a la fundación): firma la declaración bajo
 * protesta de decir verdad de que los donativos se usaron para lo anunciado.
 *   POST {"uid","proyecto":<slug>|"","nombre","cargo","ejercido_centavos","comentario","acepto":true}
 * Guarda lo recibido a ese momento, la versión del texto y la huella de la lista de evidencias
 * públicas: así cualquiera puede ver si algo cambió después. No se edita ni se borra.
 */
require_once __DIR__ . '/../proyectos.php';

[$db, $sesion] = ruta_con_sesion('declarar');
exigir_metodo('POST');
$p = prefijo();
$cuentaId = $sesion['cuenta_id'];
$f = fundacion_de_cuenta($db, $cuentaId);
if (!$f || !in_array($f['estado'], ['aprobada', 'pausada'], true)) responder_error('Tu fundación debe estar publicada.', 409);
$d = leer_json();
$uid = (string)($d['uid'] ?? '');
if (preg_match('/^[0-9a-f-]{36}$/', $uid) !== 1) responder_error('Petición inválida.', 400);
$q = $db->prepare("SELECT 1 FROM {$p}_declaraciones WHERE cuenta_id = ? AND uid = ?");
$q->execute([$cuentaId, $uid]);
if ($q->fetchColumn()) responder(['ok_repetido' => true]);
if (($d['acepto'] ?? false) !== true) responder_error('Para firmar tienes que aceptar el texto de la declaración.', 400);
$nombre = texto($d, 'nombre', 120);
$cargo = texto($d, 'cargo', 80);
if (mb_strlen($nombre) < 5 || $cargo === '') responder_error('Escribe tu nombre completo y tu cargo en la fundación.', 400);
$ejercido = (int)($d['ejercido_centavos'] ?? -1);
if ($ejercido < 0) responder_error('Escribe cuánto se ha usado (ejercido) hasta hoy.', 400);
$proyectoId = null;
if (($d['proyecto'] ?? '') !== '') {
    $pr = proyecto_por_slug($db, $cuentaId, (string)$d['proyecto']);
    if (!$pr) responder_error('No encuentro ese proyecto.', 404);
    $proyectoId = (int)$pr['id'];
}
[$recibido] = recibido($db, $cuentaId, $proyectoId);
$ev = array_values(array_filter(evidencias_publicas($db, $cuentaId, $proyectoId), static fn($e) => $e['estado'] === 'publica'));
if (!$ev) responder_error('Antes de firmar, sube al menos una evidencia (foto, video, factura o recibo).', 409);
$huella = hash('sha256', implode("\n", array_map(static fn($e) => $e['uid'] . ':' . ($e['sha256'] ?? $e['url']), $ev)));
$db->prepare("INSERT INTO {$p}_declaraciones (cuenta_id, uid, proyecto_id, usuario_id, nombre, cargo, version_texto, recibido_centavos, ejercido_centavos, comentario, evidencias_sha256, evidencias_n)
              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
   ->execute([$cuentaId, $uid, $proyectoId, $sesion['usuario_id'], $nombre, $cargo, DECLARACION_VERSION, $recibido, $ejercido,
              texto($d, 'comentario', 1000), $huella, count($ev)]);
bitacora($db, $cuentaId, $sesion['usuario_id'], 'declarar', ['proyecto' => $proyectoId]);
responder(['declaraciones' => declaraciones_publicas($db, $cuentaId, $proyectoId)]);
