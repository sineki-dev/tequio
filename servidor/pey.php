<?php
declare(strict_types=1);
/*
 * Adaptador único con Pey (CoDi). Es el ÚNICO archivo que habla con el proveedor: cambiar de
 * proveedor es cambiar este archivo. Documentación: https://docs.pey.mx (API 2026-10-20).
 *
 * Modos (configuración privada → "pey": {"modo": …}):
 *   "simulado"   (por omisión) no sale nada a internet: ids falsos, y simular_pago.php manda un
 *                aviso firmado igual que Pey al mismo webhook. La consulta de vuelta lee
 *                cdi_pey_simulado. Ningún peso real se mueve.
 *   "produccion" https://api.pey.mx con la llave del proyecto. Pey NO tiene sandbox: la primera
 *                prueba real es con $0.01 y la autoriza Fernando.
 *
 * Reglas (motor §6, entorno P1–P3):
 * - La llave y el secreto viven en la configuración privada; nunca se imprimen ni van al teléfono.
 * - Todo aviso verifica su firma (Standard Webhooks) y SE VUELVE A CONSULTAR a Pey antes de creerlo
 *   (GET /transaction/{id}, GET /bank-account/{id}).
 * - Las llamadas salen forzando IPv4 (P2).
 * - Pey habla en pesos con decimales; aquí todo es centavos enteros. La conversión vive sólo aquí.
 */

require_once __DIR__ . '/base.php';

const PEY_BASE = 'https://api.pey.mx';

function pey_cfg(): array {
    $c = config_privada()['pey'] ?? [];
    $modo = ($c['modo'] ?? '') === 'produccion' ? 'produccion' : 'simulado';
    return [
        'modo' => $modo,
        'api_key' => (string)($c['api_key'] ?? ''),
        'secreto' => (string)($c['webhook_secret'] ?? ''),
        // bankAccountId de Pey de la CLABE de Codi (la registra Fernando): ahí llegan inscripciones y comisiones.
        'cuenta_plataforma' => (string)($c['cuenta_plataforma'] ?? ''),
        'secreto_simulado' => (string)($c['secreto_simulado'] ?? ('whsec_' . base64_encode(hash('sha256', 'sim:' . (config_privada()['sal'] ?? ''), true)))),
    ];
}

function pey_modo(): string {
    return pey_cfg()['modo'];
}

function pey_a_pesos(int $centavos): float {
    return round($centavos / 100, 2);
}

function pey_a_centavos($pesos): int {
    return (int)round(((float)$pesos) * 100);
}

/** Llamada a Pey. Lanza RuntimeException con ->getCode() = estado HTTP (0 = red). */
function pey_llamar(string $metodo, string $ruta, ?array $cuerpo = null): array {
    $cfg = pey_cfg();
    if ($cfg['modo'] !== 'produccion') throw new LogicException('pey_llamar en modo simulado');
    if ($cfg['api_key'] === '') throw new RuntimeException('Falta la llave de Pey en la configuración privada.', 0);
    $ch = curl_init(PEY_BASE . $ruta);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $metodo,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $cfg['api_key'], 'Content-Type: application/json', 'Accept: application/json'],
    ]);
    if ($cuerpo !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($cuerpo, JSON_UNESCAPED_UNICODE));
    $texto = curl_exec($ch);
    $estado = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($texto === false) throw new RuntimeException('Sin respuesta de Pey: ' . $err, 0);
    $json = json_decode((string)$texto, true);
    if ($estado < 200 || $estado >= 300) {
        $tipo = is_array($json) ? (string)($json['type'] ?? $json['error']['type'] ?? '') : '';
        $msg = is_array($json) ? (string)($json['message'] ?? $json['error']['message'] ?? '') : '';
        throw new RuntimeException(trim("Pey $estado $tipo $msg"), $estado);
    }
    return is_array($json) ? $json : [];
}

function pey_id_simulado(string $prefijo): string {
    return $prefijo . strtoupper(bin2hex(random_bytes(8)));
}

/** Cobro por QR. Devuelve ['pey_id','qr_texto','qr_imagen']. */
function pey_crear_qr(int $centavos, string $concepto, string $numRef, int $venceSeg, array $metadata, ?string $bankAccountId): array {
    if (pey_modo() === 'simulado') {
        $id = pey_id_simulado('SIMQR');
        return ['pey_id' => $id, 'qr_texto' => json_encode(['TYP' => 19, 'v' => ['DEV' => 'SIMULADO'], 'IDC' => $id, 'simulado' => true]), 'qr_imagen' => null];
    }
    $cuerpo = ['amount' => pey_a_pesos($centavos), 'concept' => mb_substr($concepto, 0, 40), 'numRef' => $numRef,
               'expiration' => max(360, $venceSeg), 'generateImage' => true, 'metadata' => $metadata];
    if ($bankAccountId) $cuerpo['bankAccountId'] = $bankAccountId;
    $r = pey_llamar('POST', '/codi/qr', $cuerpo);
    return ['pey_id' => (string)($r['id'] ?? ''), 'qr_texto' => (string)($r['qrString'] ?? ''), 'qr_imagen' => isset($r['qrImage']) ? (string)$r['qrImage'] : null];
}

/** Cobro por notificación al celular. Devuelve ['pey_id' => transactionId, 'codi_id']. */
function pey_crear_push(int $centavos, string $telefono, string $concepto, string $numRef, int $venceSeg, array $metadata, ?string $bankAccountId): array {
    if (pey_modo() === 'simulado') return ['pey_id' => pey_id_simulado('SIMPN'), 'codi_id' => str_pad((string)random_int(1, PHP_INT_MAX), 20, '0', STR_PAD_LEFT)];
    $cuerpo = ['amount' => pey_a_pesos($centavos), 'phoneNumber' => $telefono, 'concept' => mb_substr($concepto, 0, 40),
               'numRef' => $numRef, 'expiration' => max(360, $venceSeg), 'metadata' => $metadata];
    if ($bankAccountId) $cuerpo['bankAccountId'] = $bankAccountId;
    $r = pey_llamar('POST', '/codi/pn', $cuerpo);
    return ['pey_id' => (string)($r['transactionId'] ?? ''), 'codi_id' => isset($r['codiId']) ? (string)$r['codiId'] : null];
}

/** Alta de CLABE (POST /bank-account). Devuelve ['pey_id','estado']. La CLABE no se guarda aquí. */
function pey_registrar_cuenta(string $alias, string $titular, string $clabe, string $tipo, string $rfc = ''): array {
    if (pey_modo() === 'simulado') return ['pey_id' => pey_id_simulado('SIMBA'), 'estado' => 'PENDING'];
    $cuerpo = ['alias' => mb_substr($alias, 0, 255), 'name' => mb_substr($titular, 0, 255), 'clabe' => $clabe, 'entity' => $tipo === 'BUSINESS' ? 'BUSINESS' : 'PERSON'];
    if ($rfc !== '') $cuerpo['taxId'] = $rfc;
    $r = pey_llamar('POST', '/bank-account', $cuerpo);
    return ['pey_id' => (string)($r['id'] ?? ''), 'estado' => (string)($r['codiStatus'] ?? 'PENDING')];
}

/** Consulta de vuelta de una cuenta. Devuelve ['estado','error'] o null si no existe. */
function pey_consultar_cuenta(PDO $db, string $peyId): ?array {
    if (pey_modo() === 'simulado' || strpos($peyId, 'SIM') === 0) {
        $r = pey_sim_leer($db, $peyId);
        return $r ? ['estado' => (string)($r['codiStatus'] ?? 'PENDING'), 'error' => ''] : ['estado' => 'PENDING', 'error' => ''];
    }
    try {
        $r = pey_llamar('GET', '/bank-account/' . rawurlencode($peyId));
    } catch (RuntimeException $e) {
        if ($e->getCode() === 404) return null;
        throw $e;
    }
    return ['estado' => (string)($r['codiStatus'] ?? ''), 'error' => (string)($r['errorMessage'] ?? '')];
}

/** Consulta de vuelta de una transacción. Devuelve ['pagada','centavos','pagado_en','rastreo','tipo','payable_id'] o null. */
function pey_consultar_transaccion(PDO $db, string $tx): ?array {
    if (pey_modo() === 'simulado' || strpos($tx, 'SIM') === 0) {
        $r = pey_sim_leer($db, $tx);
    } else {
        try {
            $r = pey_llamar('GET', '/transaction/' . rawurlencode($tx));
        } catch (RuntimeException $e) {
            if ($e->getCode() === 404) return null;
            throw $e;
        }
    }
    if (!$r) return null;
    $meta = is_array($r['metadata'] ?? null) ? $r['metadata'] : [];
    return [
        'pagada' => ($r['status'] ?? '') === 'PAID',
        'centavos' => pey_a_centavos($r['amount'] ?? 0),
        'pagado_en' => isset($r['datePaid']) ? gmdate('Y-m-d H:i:s', (int)$r['datePaid']) : null,
        'rastreo' => mb_substr((string)($meta['trackingKey'] ?? ''), 0, 40),
        'tipo' => (string)($r['payableType'] ?? ''),
        'payable_id' => (string)($r['payableId'] ?? ''),
    ];
}

// ---------------- Standard Webhooks (https://www.standardwebhooks.com) ----------------

/** Verifica firma y ventana de tiempo (5 min). $raw = cuerpo exacto recibido. */
function pey_verificar_firma(string $secreto, array $cab, string $raw, int $ahora = 0): array {
    $id = (string)($cab['webhook-id'] ?? '');
    $ts = (string)($cab['webhook-timestamp'] ?? '');
    $firmas = (string)($cab['webhook-signature'] ?? '');
    if ($secreto === '' || $id === '' || $ts === '' || $firmas === '') return [false, 'faltan_encabezados'];
    if (!ctype_digit($ts) || abs(($ahora ?: time()) - (int)$ts) > 300) return [false, 'fuera_de_tiempo'];
    $llave = base64_decode(preg_replace('/^whsec_/', '', $secreto), true);
    if ($llave === false) return [false, 'secreto_invalido'];
    $esperada = base64_encode(hash_hmac('sha256', "$id.$ts.$raw", $llave, true));
    foreach (explode(' ', $firmas) as $parte) {
        [$ver, $sig] = array_pad(explode(',', $parte, 2), 2, '');
        if ($ver === 'v1' && hash_equals($esperada, $sig)) return [true, 'ok'];
    }
    return [false, 'firma_invalida'];
}

function pey_firmar(string $secreto, string $id, string $ts, string $raw): string {
    $llave = (string)base64_decode(preg_replace('/^whsec_/', '', $secreto), true);
    return 'v1,' . base64_encode(hash_hmac('sha256', "$id.$ts.$raw", $llave, true));
}

// ---------------- Simulador (sólo modo simulado) ----------------

function pey_sim_guardar(PDO $db, string $id, array $datos): void {
    $db->prepare('INSERT INTO ' . prefijo() . '_pey_simulado (pey_id, cuerpo) VALUES (?, ?) ON DUPLICATE KEY UPDATE cuerpo = VALUES(cuerpo)')
       ->execute([$id, json_encode($datos, JSON_UNESCAPED_UNICODE)]);
}

function pey_sim_leer(PDO $db, string $id): ?array {
    $q = $db->prepare('SELECT cuerpo FROM ' . prefijo() . '_pey_simulado WHERE pey_id = ?');
    $q->execute([$id]);
    $c = $q->fetchColumn();
    return $c ? json_decode((string)$c, true) : null;
}
