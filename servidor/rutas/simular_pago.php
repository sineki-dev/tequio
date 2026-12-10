<?php
declare(strict_types=1);
/*
 * Ruta `simular_pago` (sólo modo simulado, sólo el dueño): hace como si quien paga autorizara el
 * cobro en su banco. Guarda la transacción en el simulador y manda un aviso firmado igual que Pey
 * al webhook real, por HTTP, para probar el camino completo. En producción contesta 404.
 *   POST {"uid": "<uid del cobro>", "monto_centavos": opcional (para probar monto distinto)}
 * También activa en el simulador las CLABE pendientes ({"activar_bancos": true}).
 */
require_once __DIR__ . '/../codi.php';

[$db, $sesion] = ruta_con_sesion('simular_pago');
exigir_metodo('POST');
if (pey_modo() !== 'simulado') responder_error('No existe.', 404);
$p = prefijo();
$d = leer_json();
$secreto = pey_cfg()['secreto_simulado'];

$enviar = static function (array $ev) use ($secreto): array {
    $raw = json_encode($ev, JSON_UNESCAPED_UNICODE);
    $id = 'msg_' . bin2hex(random_bytes(12));
    $ts = (string)time();
    $ch = curl_init('https://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/api/webhook_pey.php');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $raw, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
        CURLOPT_RESOLVE => [($_SERVER['HTTP_HOST'] ?? 'localhost') . ':443:127.0.0.1'],
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', "webhook-id: $id", "webhook-timestamp: $ts", 'webhook-signature: ' . pey_firmar($secreto, $id, $ts, $raw)]]);
    $r = curl_exec($ch);
    $codigo = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return ['http' => $codigo, 'respuesta' => json_decode((string)$r, true)];
};

if (!empty($d['activar_bancos'])) {
    $q = $db->prepare("SELECT pey_id, titular, tipo FROM {$p}_cuentas_banco WHERE cuenta_id = ? AND estado = 'PENDING' AND pey_id LIKE 'SIM%'");
    $q->execute([$sesion['cuenta_id']]);
    $hechos = [];
    foreach ($q->fetchAll() as $b) {
        pey_sim_guardar($db, $b['pey_id'], ['id' => $b['pey_id'], 'codiStatus' => 'ACTIVE']);
        $hechos[] = $enviar(['type' => 'bank.account.updated', 'bankAccountId' => $b['pey_id'], 'name' => $b['titular'], 'ownerType' => 'API_KEY', 'codiStatus' => 'ACTIVE', 'entity' => $b['tipo']]);
    }
    responder(['avisos' => $hechos]);
}

$q = $db->prepare("SELECT * FROM {$p}_cobros WHERE cuenta_id = ? AND uid = ? AND modo = 'simulado'");
$q->execute([$sesion['cuenta_id'], (string)($d['uid'] ?? '')]);
$c = $q->fetch();
if (!$c || !$c['pey_id']) responder_error('No encuentro ese cobro simulado.', 404);
$monto = isset($d['monto_centavos']) ? max(1, (int)$d['monto_centavos']) : max(1, (int)$c['monto_centavos']);
$tx = $c['tipo'] === 'push' ? $c['pey_id'] : pey_id_simulado('SIMTX');
pey_sim_guardar($db, $tx, ['id' => $tx, 'status' => 'PAID', 'amount' => pey_a_pesos($monto), 'datePaid' => time(),
    'payableType' => $c['tipo'] === 'push' ? 'API_CODI_PN' : 'API_CODI_QR', 'payableId' => $c['pey_id'], 'metadata' => ['trackingKey' => 'SIM' . random_int(100000, 999999)]]);
$ev = ['type' => $c['tipo'] === 'push' ? 'codi.pn.payment_received' : 'codi.qr.payment_received', 'transactionId' => $tx,
       'amount' => pey_a_pesos($monto), 'concept' => $c['concepto'], 'numRef' => $c['num_ref'], 'datePaid' => time(), 'apiKeyId' => 'simulado',
       'metadata' => ['cuenta' => (string)$c['cuenta_id'], 'cobro' => $c['uid']]];
if ($c['tipo'] === 'qr') $ev['codiQrId'] = $c['pey_id'];
responder(['aviso' => $enviar($ev)]);
