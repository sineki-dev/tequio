<?php
declare(strict_types=1);
/*
 * Ruta `proyectos` (panel de la fundación): proyectos con meta.
 *   GET  → mis proyectos con avance, evidencias, declaraciones y el texto de la declaración.
 *   POST {"accion":"crear","uid","titulo","descripcion","meta_centavos","cierra_en":"AAAA-MM-DD"|""}
 *   POST {"accion":"editar","slug","titulo","descripcion","cierra_en"}   (la meta no cambia)
 *   POST {"accion":"cerrar","slug"}
 *   «campana» (slug, opcional) en crear o editar: suma el proyecto a una campaña abierta (una vez; no se cambia).
 * Sólo una fundación publicada abre proyectos, y no si debe la rendición de uno cerrado hace más
 * de 60 días. La meta es informativa: cada donativo llega directo a la CLABE de la fundación.
 */
require_once __DIR__ . '/../campanas.php';
require_once __DIR__ . '/../uso.php';

[$db, $sesion] = ruta_con_sesion('proyectos');
$p = prefijo();
$cuentaId = $sesion['cuenta_id'];
$f = fundacion_de_cuenta($db, $cuentaId);
if (!$f) responder_error('Primero completa los datos de tu fundación.', 409);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $d = leer_json();
    $accion = (string)($d['accion'] ?? '');
    $titulo = texto($d, 'titulo', 120);
    $desc = mb_substr(trim((string)($d['descripcion'] ?? '')), 0, 4000);
    $cierra = (string)($d['cierra_en'] ?? '');
    if ($cierra !== '' && (preg_match('/^\d{4}-\d{2}-\d{2}$/', $cierra) !== 1 || $cierra < hoy_mexico())) responder_error('La fecha de cierre debe ser de hoy en adelante.', 400);
    $campanaId = null;
    $campSlug = (string)($d['campana'] ?? '');
    if ($campSlug !== '') {
        $c = campana_por_slug($db, $campSlug);
        if (!$c || !campana_abierta($c)) responder_error('Esa campaña ya no acepta proyectos.', 409);
        $campanaId = (int)$c['id'];
    }
    if ($accion === 'crear' || $accion === 'editar') {
        if ($titulo === '' || mb_strlen($desc) < 40) responder_error('Escribe el título y una descripción de al menos 40 letras: qué van a hacer y en qué se usará el dinero.', 400);
    }
    if ($accion === 'crear') {
        $uid = (string)($d['uid'] ?? '');
        if (preg_match('/^[0-9a-f-]{36}$/', $uid) !== 1) responder_error('Petición inválida.', 400);
        $q = $db->prepare("SELECT slug FROM {$p}_proyectos WHERE cuenta_id = ? AND uid = ?");
        $q->execute([$cuentaId, $uid]);
        if ($q->fetchColumn() === false) {
            if (!in_array($f['estado'], ['aprobada', 'pausada'], true)) responder_error('Podrás abrir proyectos cuando tu fundación esté publicada.', 409);
            if ($atrasado = rendicion_atrasada($db, $cuentaId)) responder_error("Antes de abrir otro proyecto, rinde cuentas de «{$atrasado}».", 409);
            $meta = (int)($d['meta_centavos'] ?? 0);
            if ($meta < PROYECTO_META_MIN || $meta > PROYECTO_META_MAX) responder_error('La meta debe ser de al menos $1,000.', 400);
            $db->prepare("INSERT INTO {$p}_proyectos (cuenta_id, uid, slug, titulo, descripcion, meta_centavos, cierra_en, campana_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
               ->execute([$cuentaId, $uid, proyecto_slug($db, $cuentaId, $titulo), $titulo, $desc, $meta, $cierra ?: null, $campanaId]);
            bitacora($db, $cuentaId, $sesion['usuario_id'], 'proyecto_crear');
            try { uso_apuntar($db, $sesion, 'proyectos', true); } catch (Throwable $e) { error_log('uso: ' . $e->getMessage()); }
        }
    } else {
        $pr = proyecto_por_slug($db, $cuentaId, (string)($d['slug'] ?? ''));
        if (!$pr) responder_error('No encuentro ese proyecto.', 404);
        if ($pr['estado'] !== 'activo') responder_error('Ese proyecto ya está cerrado.', 409);
        if ($accion === 'editar') {
            $db->prepare("UPDATE {$p}_proyectos SET titulo = ?, descripcion = ?, cierra_en = ?, campana_id = COALESCE(campana_id, ?) WHERE id = ?")->execute([$titulo, $desc, $cierra ?: null, $campanaId, (int)$pr['id']]);
        } elseif ($accion === 'cerrar') {
            $db->prepare("UPDATE {$p}_proyectos SET estado = 'cerrado', cerrado_en = UTC_TIMESTAMP() WHERE id = ? AND estado = 'activo'")->execute([(int)$pr['id']]);
        } else {
            responder_error('Acción inválida.', 400);
        }
        bitacora($db, $cuentaId, $sesion['usuario_id'], 'proyecto_' . $accion, ['proyecto' => (int)$pr['id']]);
    }
}

$q = $db->prepare("SELECT * FROM {$p}_proyectos WHERE cuenta_id = ? ORDER BY estado = 'activo' DESC, id DESC");
$q->execute([$cuentaId]);
$lista = [];
foreach ($q->fetchAll() as $pr) {
    $lista[] = proyecto_publico($db, $f, $pr, true) + ['motivo' => $pr['motivo'], 'estado_real' => $pr['estado']];
}
[$recibido] = recibido($db, $cuentaId, null);
responder([
    'proyectos' => $lista,
    'general' => [
        'recibido_centavos' => $recibido,
        'evidencias' => evidencias_publicas($db, $cuentaId, null),
        'declaraciones' => declaraciones_publicas($db, $cuentaId, null),
        'declaracion_texto' => declaracion_texto($f['razon_social'], null),
        'declaracion_textos' => declaracion_textos($f['razon_social'], null),
    ],
    'tipos' => TIPOS_EVIDENCIA,
    'campanas' => array_map(static fn(array $c): array => campana_chica($c) + ['zona' => $c['zona'], 'sin_comision' => (bool)$c['sin_comision']], campanas_abiertas($db)),
    'rendicion_atrasada' => rendicion_atrasada($db, $cuentaId),
]);
