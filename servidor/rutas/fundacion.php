<?php
declare(strict_types=1);
/*
 * Ruta `fundacion` (panel de la fundación).
 *   GET  → perfil, estado y su motivo, pasos que faltan, cuotas y montos de Codi.
 *   POST {"accion":"guardar", nombre, razon_social, rfc, causa, descripcion, ciudad, estado_mx, sitio}
 *   POST {"accion":"enviar"}  después de una corrección: vuelve a revisión sin pagar otra vez.
 * POST es `fundacion_editar`, sólo el dueño. Razón social y RFC sólo cambian antes de aprobarse.
 */
require_once __DIR__ . '/../fundaciones.php';
require_once __DIR__ . '/../uso.php';

$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
[$db, $sesion] = ruta_con_sesion($post ? 'fundacion_editar' : 'fundacion');
$p = prefijo();
$cuentaId = $sesion['cuenta_id'];
$f = fundacion_de_cuenta($db, $cuentaId);

if ($post) {
    $d = leer_json();
    $accion = (string)($d['accion'] ?? 'guardar');
    if ($accion === 'enviar') {
        if (!$f || $f['estado'] !== 'correccion') responder_error('No hay nada que enviar a revisión.', 409);
        $db->prepare("UPDATE {$p}_fundaciones SET estado = 'en_revision' WHERE id = ? AND estado = 'correccion'")->execute([(int)$f['id']]);
        bitacora($db, $cuentaId, $sesion['usuario_id'], 'fundacion_enviar');
    } else {
        $nombre = texto($d, 'nombre', 120);
        $razon = texto($d, 'razon_social', 200);
        $rfc = strtoupper(preg_replace('/[^A-Za-z0-9&Ññ]/u', '', texto($d, 'rfc', 14)));
        $rfc = str_replace('ñ', 'Ñ', $rfc);
        $causa = array_key_exists((string)($d['causa'] ?? ''), CAUSAS) ? (string)$d['causa'] : 'otra';
        $desc = mb_substr(trim((string)($d['descripcion'] ?? '')), 0, 2000);
        $ciudad = texto($d, 'ciudad', 80);
        $estadoMx = texto($d, 'estado_mx', 40);
        $sitio = texto($d, 'sitio', 200);
        if ($sitio !== '' && !preg_match('#^https://[^\s<>"]+$#', $sitio)) responder_error('El sitio debe empezar con https://', 400);
        if ($nombre === '' || mb_strlen($desc) < 40) responder_error('Escribe el nombre y una descripción de al menos 40 letras.', 400);
        $legalEditable = !$f || in_array($f['estado'], ['registro', 'correccion'], true);
        if ($legalEditable) {
            if ($razon === '') responder_error('Escribe la razón social tal como aparece en el SAT.', 400);
            if (!fundacion_rfc_valido($rfc)) responder_error('El RFC debe ser de persona moral (12 caracteres).', 400);
            $q = $db->prepare("SELECT 1 FROM {$p}_fundaciones WHERE rfc = ? AND cuenta_id <> ?");
            $q->execute([$rfc, $cuentaId]);
            if ($q->fetchColumn()) responder_error('Ese RFC ya está registrado en Tequio. Si es tuyo, escríbenos.', 409);
        }
        if (!$f) {
            $db->prepare("INSERT INTO {$p}_fundaciones (cuenta_id, uid, slug, nombre, razon_social, rfc, causa, descripcion, ciudad, estado_mx, sitio)
                          VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
               ->execute([$cuentaId, uuid4(), fundacion_slug($db, $nombre, $cuentaId), $nombre, $razon, $rfc, $causa, $desc, $ciudad, $estadoMx, $sitio]);
            $db->prepare("UPDATE {$p}_cuentas SET nombre = ? WHERE id = ?")->execute([$nombre, $cuentaId]);
        } elseif ($legalEditable) {
            $db->prepare("UPDATE {$p}_fundaciones SET nombre = ?, razon_social = ?, rfc = ?, causa = ?, descripcion = ?, ciudad = ?, estado_mx = ?, sitio = ? WHERE id = ?")
               ->execute([$nombre, $razon, $rfc, $causa, $desc, $ciudad, $estadoMx, $sitio, (int)$f['id']]);
        } else {
            $db->prepare("UPDATE {$p}_fundaciones SET nombre = ?, causa = ?, descripcion = ?, ciudad = ?, estado_mx = ?, sitio = ? WHERE id = ?")
               ->execute([$nombre, $causa, $desc, $ciudad, $estadoMx, $sitio, (int)$f['id']]);
        }
        bitacora($db, $cuentaId, $sesion['usuario_id'], 'fundacion_guardar');
        try { uso_apuntar($db, $sesion, 'fundacion', true); } catch (Throwable $e) { error_log('uso: ' . $e->getMessage()); }
    }
    $f = fundacion_de_cuenta($db, $cuentaId);
}

$q = $db->prepare("SELECT * FROM {$p}_cuotas WHERE cuenta_id = ? ORDER BY id DESC LIMIT 60");
$q->execute([$cuentaId]);
responder([
    'fundacion' => $f ? fundacion_publica($db, $f) + ['estado' => $f['estado'], 'estado_nombre' => ESTADOS_FUNDACION[$f['estado']] ?? $f['estado'], 'motivo' => $f['motivo']] : null,
    'pasos' => fundacion_pasos($db, $f, $cuentaId),
    'cuotas' => array_map('fundacion_cuota_publica', $q->fetchAll()),
    'precios' => ['inscripcion_centavos' => INSCRIPCION_CENTAVOS, 'comision_porcentaje' => COMISION_PUNTOS_BASE / 100, 'dias_para_pagar' => COMISION_DIAS_PARA_PAGAR],
    'causas' => CAUSAS,
]);
