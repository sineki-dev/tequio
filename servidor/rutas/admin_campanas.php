<?php
declare(strict_types=1);
/*
 * Ruta `admin_campanas`: sólo administradores de la plataforma (usuarios.admin = 1).
 *   GET  → todas las campañas con sus enlaces
 *   POST {"accion":"crear","titulo","tipo":"emergencia|evento","descripcion","zona","termina_en","sin_comision":bool}
 *   POST {"accion":"editar","slug", …lo mismo}
 *   POST {"accion":"cerrar|reabrir|ocultar","slug"}
 *   POST {"accion":"enlace","slug","nombre","url":"https://…","nota"}      fondo oficial (sólo enlace)
 *   POST {"accion":"quitar_enlace","slug","id"}
 *   POST {"accion":"quitar_proyecto","slug","fundacion","proyecto","motivo"} saca un proyecto de la campaña
 * Los enlaces oficiales los pone Codi tras verificar que la página es la oficial: nunca se cobra a
 * nombre de otra organización. Para cualquier otra persona la ruta no existe (404).
 */
require_once __DIR__ . '/../campanas.php';

[$db, $sesion] = ruta_con_sesion('admin_fundaciones');
if (!es_admin($db, $sesion['usuario_id'])) responder_error('No existe.', 404);
$p = prefijo();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $d = leer_json();
    $accion = (string)($d['accion'] ?? '');
    $c = null;
    if ($accion !== 'crear') {
        $c = campana_por_slug($db, (string)($d['slug'] ?? ''));
        if (!$c) responder_error('No encuentro esa campaña.', 404);
    }
    if ($accion === 'crear' || $accion === 'editar') {
        $titulo = texto($d, 'titulo', 120);
        $desc = mb_substr(trim((string)($d['descripcion'] ?? '')), 0, 4000);
        $tipo = (string)($d['tipo'] ?? '');
        $zona = texto($d, 'zona', 160);
        $termina = (string)($d['termina_en'] ?? '');
        if ($titulo === '' || mb_strlen($desc) < 40) responder_error('Escribe el título y una descripción de al menos 40 letras.', 400);
        if (!array_key_exists($tipo, TIPOS_CAMPANA)) responder_error('Tipo inválido.', 400);
        if ($termina !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $termina) !== 1) responder_error('Fecha inválida.', 400);
        $sin = !empty($d['sin_comision']) ? 1 : 0;
        if ($accion === 'crear') {
            $db->prepare("INSERT INTO {$p}_campanas (slug, tipo, titulo, descripcion, zona, termina_en, sin_comision, creada_por) VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
               ->execute([campana_slug($db, $titulo), $tipo, $titulo, $desc, $zona, $termina ?: null, $sin, $sesion['usuario_id']]);
        } else {
            $db->prepare("UPDATE {$p}_campanas SET tipo = ?, titulo = ?, descripcion = ?, zona = ?, termina_en = ?, sin_comision = ? WHERE id = ?")
               ->execute([$tipo, $titulo, $desc, $zona, $termina ?: null, $sin, (int)$c['id']]);
        }
    } elseif (in_array($accion, ['cerrar', 'reabrir', 'ocultar'], true)) {
        $nuevo = ['cerrar' => 'cerrada', 'reabrir' => 'activa', 'ocultar' => 'oculta'][$accion];
        $db->prepare("UPDATE {$p}_campanas SET estado = ? WHERE id = ?")->execute([$nuevo, (int)$c['id']]);
    } elseif ($accion === 'enlace') {
        $nombre = texto($d, 'nombre', 120);
        $url = trim((string)($d['url'] ?? ''));
        if ($nombre === '' || !campana_url_valida($url)) responder_error('Escribe el nombre del fondo y su página oficial (https://).', 400);
        $db->prepare("INSERT INTO {$p}_campana_enlaces (campana_id, nombre, url, nota) VALUES (?, ?, ?, ?)")
           ->execute([(int)$c['id'], $nombre, $url, texto($d, 'nota', 300)]);
    } elseif ($accion === 'quitar_enlace') {
        $db->prepare("DELETE FROM {$p}_campana_enlaces WHERE id = ? AND campana_id = ?")->execute([(int)($d['id'] ?? 0), (int)$c['id']]);
    } elseif ($accion === 'quitar_proyecto') {
        $motivo = texto($d, 'motivo', 500);
        if ($motivo === '') responder_error('Escribe el motivo: se le enseña a la fundación.', 400);
        $f = fundacion_por_slug($db, (string)($d['fundacion'] ?? ''));
        if (!$f) responder_error('No encuentro esa fundación.', 404);
        $q = $db->prepare("UPDATE {$p}_proyectos SET campana_id = NULL, motivo = ? WHERE cuenta_id = ? AND slug = ? AND campana_id = ?");
        $q->execute(['Tequio lo sacó de la campaña «' . $c['titulo'] . '»: ' . $motivo, (int)$f['cuenta_id'], (string)($d['proyecto'] ?? ''), (int)$c['id']]);
        if ($q->rowCount() === 0) responder_error('Ese proyecto no está en la campaña.', 404);
        bitacora($db, (int)$f['cuenta_id'], $sesion['usuario_id'], 'campana_quitar_proyecto');
    } else {
        responder_error('Acción inválida.', 400);
    }
}

$lista = $db->query("SELECT * FROM {$p}_campanas ORDER BY estado = 'activa' DESC, id DESC LIMIT 100")->fetchAll();
responder(['campanas' => array_map(static fn(array $c): array => campana_publica($db, $c, true) + ['estado_real' => $c['estado']], $lista), 'tipos' => TIPOS_CAMPANA]);
