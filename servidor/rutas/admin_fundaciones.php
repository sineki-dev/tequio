<?php
declare(strict_types=1);
/*
 * Ruta `admin_fundaciones`: sólo administradores de la plataforma (usuarios.admin = 1; Fernando).
 *   GET ?estado=en_revision|aprobada|…  lista con lo que se revisa: RFC, razón social, titular y
 *       banco de la CLABE (••últimos 4), inscripción, lo recibido y las cuotas sin pagar.
 *   POST {"slug","accion":"aprobar|rechazar|correccion|pausar|reanudar","motivo","donataria_sat":true}
 *   POST {"slug","accion":"ocultar_proyecto","proyecto":<slug>,"motivo"}
 *   POST {"slug","accion":"retirar_evidencia","evidencia":<uid>,"motivo"}   (abuso o datos de terceros)
 * Aprobar exige inscripción pagada y haber visto la fundación en el padrón de donatarias del SAT.
 * Rechazar, corrección y pausa exigen motivo (se le enseña a la fundación). Para cualquier otra
 * persona la ruta no existe (404).
 */
require_once __DIR__ . '/../proyectos.php';

[$db, $sesion] = ruta_con_sesion('admin_fundaciones');
if (!es_admin($db, $sesion['usuario_id'])) responder_error('No existe.', 404);
$p = prefijo();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $d = leer_json();
    $f = fundacion_por_slug($db, (string)($d['slug'] ?? ''));
    if (!$f) responder_error('No encuentro esa fundación.', 404);
    $accion = (string)($d['accion'] ?? '');
    $motivo = texto($d, 'motivo', 500);
    if ($accion === 'ocultar_proyecto' || $accion === 'retirar_evidencia') {
        if ($motivo === '') responder_error('Escribe el motivo: se le enseña a la fundación y al público.', 400);
        if ($accion === 'ocultar_proyecto') {
            $q = $db->prepare("UPDATE {$p}_proyectos SET estado = 'oculto', motivo = ? WHERE cuenta_id = ? AND slug = ?");
            $q->execute([$motivo, (int)$f['cuenta_id'], (string)($d['proyecto'] ?? '')]);
        } else {
            $q = $db->prepare("UPDATE {$p}_evidencias SET estado = 'retirada', motivo = ?, retirada_en = UTC_TIMESTAMP() WHERE cuenta_id = ? AND uid = ? AND estado = 'publica'");
            $q->execute(['Tequio la retiró: ' . $motivo, (int)$f['cuenta_id'], (string)($d['evidencia'] ?? '')]);
        }
        if ($q->rowCount() === 0) responder_error('No encontré eso, o ya estaba así.', 404);
        bitacora($db, (int)$f['cuenta_id'], $sesion['usuario_id'], $accion);
        responder(['hecho' => $accion]);
    }
    $pasos = fundacion_pasos($db, $f, (int)$f['cuenta_id']);
    $desde = ['aprobar' => ['en_revision'], 'rechazar' => ['en_revision', 'correccion', 'aprobada', 'pausada'],
              'correccion' => ['en_revision'], 'pausar' => ['aprobada'], 'reanudar' => ['pausada']];
    $hacia = ['aprobar' => 'aprobada', 'rechazar' => 'rechazada', 'correccion' => 'correccion', 'pausar' => 'pausada', 'reanudar' => 'aprobada'];
    if (!isset($hacia[$accion])) responder_error('Acción inválida.', 400);
    if (!in_array($f['estado'], $desde[$accion], true)) responder_error('No se puede ' . $accion . ' una fundación ' . (ESTADOS_FUNDACION[$f['estado']] ?? $f['estado']) . '.', 409);
    if ($accion !== 'aprobar' && $accion !== 'reanudar' && $motivo === '') responder_error('Escribe el motivo: se le enseña a la fundación.', 400);
    if ($accion === 'aprobar') {
        if ($pasos['inscripcion'] !== 'pagada') responder_error('La inscripción no está pagada.', 409);
        if (empty($d['donataria_sat'])) responder_error('Por ahora sólo se aprueban donatarias autorizadas: confírmalo en el padrón del SAT.', 409);
        if (pey_modo() === 'produccion' && $pasos['clabe'] !== 'activa') responder_error('Su CLABE todavía no está activa en Banxico.', 409);
    }
    $db->prepare("UPDATE {$p}_fundaciones SET estado = ?, motivo = ?, donataria_sat = IF(? = 'aprobar', 1, donataria_sat),
                    revisado_por = ?, revisado_en = UTC_TIMESTAMP(), publicada_en = IF(? = 'aprobar' AND publicada_en IS NULL, UTC_TIMESTAMP(), publicada_en)
                  WHERE id = ?")
       ->execute([$hacia[$accion], $accion === 'reanudar' ? '' : $motivo, $accion, $sesion['usuario_id'], $accion, (int)$f['id']]);
    bitacora($db, (int)$f['cuenta_id'], $sesion['usuario_id'], 'fundacion_' . $accion);
    responder(['estado' => $hacia[$accion]]);
}

$estado = (string)($_GET['estado'] ?? 'en_revision');
$donde = array_key_exists($estado, ESTADOS_FUNDACION) ? 'f.estado = ?' : '1 = 1';
$q = $db->prepare("SELECT f.*, u.correo,
                     (SELECT CONCAT(b.banco, ' ••', b.ultimos4, ' · ', b.titular, ' · ', b.estado) FROM {$p}_cuentas_banco b
                       WHERE b.cuenta_id = f.cuenta_id ORDER BY b.id DESC LIMIT 1) AS clabe,
                     (SELECT estado FROM {$p}_cuotas c WHERE c.cuenta_id = f.cuenta_id AND c.tipo = 'inscripcion') AS inscripcion,
                     (SELECT COALESCE(SUM(monto_centavos), 0) FROM {$p}_cuotas c WHERE c.cuenta_id = f.cuenta_id AND c.estado IN ('pendiente','vencida') AND c.tipo = 'comision') AS debe
                   FROM {$p}_fundaciones f
                   JOIN {$p}_miembros m ON m.cuenta_id = f.cuenta_id AND m.rol = 'dueno'
                   JOIN {$p}_usuarios u ON u.id = m.usuario_id
                  WHERE $donde ORDER BY f.actualizado_en ASC LIMIT 200");
$q->execute($donde === '1 = 1' ? [] : [$estado]);
$lista = [];
foreach ($q->fetchAll() as $f) {
    $lista[] = fundacion_publica($db, $f) + [
        'estado' => $f['estado'], 'estado_nombre' => ESTADOS_FUNDACION[$f['estado']] ?? $f['estado'], 'motivo' => $f['motivo'],
        'correo' => $f['correo'], 'clabe' => (string)$f['clabe'], 'inscripcion' => (string)$f['inscripcion'] ?: 'sin generar',
        'debe_centavos' => (int)$f['debe'], 'creado_en' => $f['creado_en'] . 'Z',
    ];
}
responder(['fundaciones' => $lista, 'estados' => ESTADOS_FUNDACION]);
