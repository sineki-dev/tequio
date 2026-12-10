<?php
declare(strict_types=1);
/*
 * Ruta pública `webhook_pey`: avisos de Pey (Standard Webhooks).
 * 1) Firma y ventana de tiempo (con el secreto del modo vigente). Firma mala → se anota y 401.
 * 2) Idempotencia por webhook-id: el mismo aviso dos veces contesta lo mismo y no repite.
 * 3) codi_aplicar_aviso() SIEMPRE consulta de vuelta a Pey antes de creer.
 * Límite: 600 por minuto por IP (Pey reintenta; un atacante sin firma no llega lejos).
 */
require_once __DIR__ . '/../codi.php';

$db = base_datos();
$p = prefijo();
ruta_publica($db, $p, 'webhook_pey', 600, 60, sal_privada());
exigir_metodo('POST');

$raw = (string)file_get_contents('php://input', false, null, 0, 200000);
$cab = [
    'webhook-id' => (string)($_SERVER['HTTP_WEBHOOK_ID'] ?? ''),
    'webhook-timestamp' => (string)($_SERVER['HTTP_WEBHOOK_TIMESTAMP'] ?? ''),
    'webhook-signature' => (string)($_SERVER['HTTP_WEBHOOK_SIGNATURE'] ?? ''),
];
$cfg = pey_cfg();
[$ok, $motivo] = pey_verificar_firma($cfg['modo'] === 'produccion' ? $cfg['secreto'] : $cfg['secreto_simulado'], $cab, $raw);
$ev = json_decode($raw, true);
$tipo = is_array($ev) ? mb_substr((string)($ev['type'] ?? ''), 0, 60) : '';
$avisoId = mb_substr($cab['webhook-id'] !== '' ? $cab['webhook-id'] : 'sin-id-' . hash('sha256', $raw), 0, 80);

if (!$ok) {
    // Se registra (sin creerle) y se contesta 401. Si el id ya estaba, no se pisa el aviso bueno.
    $db->prepare("INSERT IGNORE INTO {$p}_avisos_pey (aviso_id, tipo, firma_ok, resultado, cuerpo) VALUES (?, ?, 0, ?, ?)")
       ->execute(['malo-' . substr(hash('sha256', $avisoId . microtime()), 0, 40), $tipo, $motivo, mb_substr($raw, 0, 20000)]);
    error_log("webhook_pey: firma rechazada ($motivo)");
    responder_error('Firma inválida.', 401);
}

$ins = $db->prepare("INSERT IGNORE INTO {$p}_avisos_pey (aviso_id, tipo, firma_ok, cuerpo) VALUES (?, ?, 1, ?)");
$ins->execute([$avisoId, $tipo, $raw]);
if ($ins->rowCount() === 0) {
    $q = $db->prepare("SELECT resultado FROM {$p}_avisos_pey WHERE aviso_id = ?");
    $q->execute([$avisoId]);
    $prev = (string)$q->fetchColumn();
    if ($prev !== '' && $prev !== 'error') responder(['resultado' => $prev, 'repetido' => true]);
}
try {
    $res = is_array($ev) ? codi_aplicar_aviso($db, $ev) : 'ignorado';
} catch (Throwable $e) {
    error_log('webhook_pey: ' . $e->getMessage());
    $db->prepare("UPDATE {$p}_avisos_pey SET resultado = 'error' WHERE aviso_id = ?")->execute([$avisoId]);
    responder_error('Error temporal.', 503);   // 5xx: que Pey reintente
}
$db->prepare("UPDATE {$p}_avisos_pey SET resultado = ? WHERE aviso_id = ?")->execute([$res, $avisoId]);
responder(['resultado' => $res]);
