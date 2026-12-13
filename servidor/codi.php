<?php
declare(strict_types=1);
/*
 * Lógica de cobros CoDi sin custodia (docs/APP.md §3). Una sola función aplica cada operación
 * (motor §1.4): la web, la app y el aviso de Pey llaman a estas mismas funciones.
 *
 * El dinero nunca pasa por nosotros: va del banco de quien paga a la CLABE de la cuenta
 * (registrada en Pey). Aquí sólo se genera el mensaje de cobro y se concilia lo que Pey confirma.
 */

require_once __DIR__ . '/sesion.php';
require_once __DIR__ . '/pey.php';

/** Tope por cobro: 6,000 UDIS obligatorio de Banxico desde 23-feb-2026 (~$52,800). Se deja abajo, con holgura. */
const COBRO_MAX_CENTAVOS = 5000000;          // $50,000.00
const COBRO_VENCE_MIN = 360;                 // Pey: mínimo 6 minutos
const COBRO_VENCE_DEFECTO = 1800;            // 30 minutos
const COBRO_VENCE_MAX = 7 * 86400;

/** Cuenta bancaria activa para recibir (la principal o la más nueva activa). */
/** Fundación ficticia de demostración (hackatón): con dinero real cobra sin CLABE propia, así Pey
 *  manda el dinero a la cuenta del titular de la llave (Fernando). DECISIONES 12 dic 2026. */
const DEMO_SLUG = 'fundacion-raices-comunitarias';
function codi_es_demo(PDO $db, int $cuentaId): bool {
    // Todas las ficticias (marcadas «Ejemplo») cobran así en la demo del hackatón.
    $q = $db->prepare('SELECT 1 FROM ' . prefijo() . '_fundaciones WHERE cuenta_id = ? AND ejemplo = 1');
    $q->execute([$cuentaId]);
    return (bool)$q->fetchColumn();
}

function codi_banco_activo(PDO $db, int $cuentaId): ?array {
    // Con dinero real no cuentan las CLABE que dio de alta el simulador (ids SIM…).
    $sinSim = pey_modo() === 'simulado' ? '' : " AND pey_id NOT LIKE 'SIM%'";
    $q = $db->prepare('SELECT id, pey_id, alias, banco, ultimos4 FROM ' . prefijo() . "_cuentas_banco
                        WHERE cuenta_id = ? AND estado = 'ACTIVE'{$sinSim} ORDER BY principal DESC, id DESC LIMIT 1");
    $q->execute([$cuentaId]);
    $r = $q->fetch();
    return $r ?: null;
}

/** Banco por los 3 primeros dígitos de la CLABE (catálogo corto; lo demás queda «Otro banco»). */
function codi_banco_de_clabe(string $clabe): string {
    $bancos = ['002' => 'Banamex', '012' => 'BBVA', '014' => 'Santander', '021' => 'HSBC', '030' => 'Bajío',
               '036' => 'Inbursa', '044' => 'Scotiabank', '058' => 'Banregio', '072' => 'Banorte', '127' => 'Azteca',
               '137' => 'BanCoppel', '638' => 'Nu', '646' => 'STP', '722' => 'Mercado Pago', '728' => 'Spin by OXXO'];
    return $bancos[substr($clabe, 0, 3)] ?? 'Otro banco';
}

/** Dígito verificador de la CLABE (algoritmo oficial 3-7-1). */
function codi_clabe_valida(string $clabe): bool {
    if (preg_match('/^\d{18}$/', $clabe) !== 1) return false;
    $pesos = [3, 7, 1];
    $suma = 0;
    for ($i = 0; $i < 17; $i++) $suma += ((int)$clabe[$i] * $pesos[$i % 3]) % 10;
    return (10 - ($suma % 10)) % 10 === (int)$clabe[17];
}

/** Registra la CLABE en Pey. Idempotente por uid. La CLABE completa no se guarda. */
function codi_registrar_banco(PDO $db, array $sesion, string $uid, string $alias, string $titular, string $clabe, string $tipo, string $rfc): array {
    $p = prefijo();
    $cuentaId = $sesion['cuenta_id'];
    $q = $db->prepare("SELECT id, estado, banco, ultimos4 FROM {$p}_cuentas_banco WHERE cuenta_id = ? AND uid = ?");
    $q->execute([$cuentaId, $uid]);
    if ($ya = $q->fetch()) return ['id' => (int)$ya['id'], 'estado' => $ya['estado'], 'banco' => $ya['banco'], 'ultimos4' => $ya['ultimos4']];

    $banco = codi_banco_de_clabe($clabe);
    $db->prepare("INSERT INTO {$p}_cuentas_banco (cuenta_id, uid, alias, titular, banco, ultimos4, tipo, estado) VALUES (?, ?, ?, ?, ?, ?, ?, 'PENDING')")
       ->execute([$cuentaId, $uid, $alias, $titular, $banco, substr($clabe, -4), $tipo]);
    $id = (int)$db->lastInsertId();
    try {
        $r = pey_registrar_cuenta($alias, $titular, $clabe, $tipo, $rfc);
        $db->prepare("UPDATE {$p}_cuentas_banco SET pey_id = ?, estado = ? WHERE id = ?")->execute([$r['pey_id'], $r['estado'] ?: 'PENDING', $id]);
        $estado = $r['estado'] ?: 'PENDING';
    } catch (RuntimeException $e) {
        error_log('codi_registrar_banco: ' . $e->getMessage());
        $db->prepare("UPDATE {$p}_cuentas_banco SET estado = 'ERROR', error = ? WHERE id = ?")->execute([mb_substr($e->getMessage(), 0, 255), $id]);
        $estado = 'ERROR';
    }
    bitacora($db, $cuentaId, $sesion['usuario_id'], 'banco_registrar', ['cuenta_banco' => $id, 'estado' => $estado]);
    return ['id' => $id, 'estado' => $estado, 'banco' => $banco, 'ultimos4' => substr($clabe, -4)];
}

/**
 * Crea un cobro CoDi. Idempotente por uid: si llega dos veces, contesta el mismo cobro (W4, SIN-23).
 * $datos: tipo (qr|push), monto_centavos, concepto, telefono (push), vence_seg,
 *         proposito (donativo | cuota) y cuota_id. Un donativo va a la CLABE de la fundación; una
 *         cuota (inscripción o comisión) va a la CLABE de Codi (pey.cuenta_plataforma).
 */
function codi_crear_cobro(PDO $db, array $sesion, string $uid, array $datos): array {
    $p = prefijo();
    $cuentaId = $sesion['cuenta_id'];
    $previo = codi_cobro_por_uid($db, $cuentaId, $uid);
    if ($previo) return $previo;

    $tipo = $datos['tipo'] === 'push' ? 'push' : 'qr';
    $centavos = (int)$datos['monto_centavos'];
    $concepto = $datos['concepto'];
    $telefono = (string)($datos['telefono'] ?? '');
    $vence = max(COBRO_VENCE_MIN, min(COBRO_VENCE_MAX, (int)($datos['vence_seg'] ?? COBRO_VENCE_DEFECTO)));
    if ($centavos < 0 || $centavos > COBRO_MAX_CENTAVOS) responder_error('El monto debe estar entre $0.01 y $50,000.00.', 400);
    if ($tipo === 'push' && ($centavos < 1 || preg_match('/^\d{10}$/', $telefono) !== 1)) responder_error('Para cobrar al celular pon el monto y un número de 10 dígitos.', 400);
    if ($concepto === '') responder_error('Escribe el concepto del cobro.', 400);

    $proposito = ($datos['proposito'] ?? '') === 'cuota' ? 'cuota' : 'donativo';
    $cuotaId = $proposito === 'cuota' ? (int)($datos['cuota_id'] ?? 0) : null;
    $modo = pey_modo();
    if ($proposito === 'cuota') {
        $banco = null;
        $bancoPey = pey_cfg()['cuenta_plataforma'] ?: null;
        if ($modo === 'produccion' && !$bancoPey) responder_error('Tequio todavía no tiene lista su cuenta para recibir cuotas. Intenta más tarde.', 409);
    } else {
        $banco = codi_banco_activo($db, $cuentaId);
        $bancoPey = $banco['pey_id'] ?? null;
        if ($modo === 'produccion' && !$banco && !codi_es_demo($db, $cuentaId)) responder_error('La fundación todavía no tiene su CLABE activa en Banxico.', 409);
    }

    $numRef = (string)random_int(1, 9999999);
    $proyectoId = $proposito === 'donativo' && !empty($datos['proyecto_id']) ? (int)$datos['proyecto_id'] : null;
    $db->prepare("INSERT INTO {$p}_cobros (cuenta_id, uid, usuario_id, cuenta_banco_id, tipo, monto_centavos, concepto, num_ref, telefono_ult4, modo, estado, vence_en, proposito, cuota_id, proyecto_id)
                  VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'creando', UTC_TIMESTAMP() + INTERVAL ? SECOND, ?, ?, ?)")
       ->execute([$cuentaId, $uid, $sesion['usuario_id'], $banco['id'] ?? null, $tipo, $centavos, $concepto, $numRef,
                  $tipo === 'push' ? substr($telefono, -4) : '', $modo, $vence, $proposito, $cuotaId, $proyectoId]);
    $id = (int)$db->lastInsertId();
    $meta = ['cuenta' => (string)$cuentaId, 'cobro' => $uid];
    try {
        if ($tipo === 'qr') {
            $r = pey_crear_qr($centavos, $concepto, $numRef, $vence, $meta, $bancoPey);
            $db->prepare("UPDATE {$p}_cobros SET pey_id = ?, qr_texto = ?, qr_imagen = ?, estado = 'pendiente' WHERE id = ?")
               ->execute([$r['pey_id'], $r['qr_texto'], $r['qr_imagen'], $id]);
        } else {
            $r = pey_crear_push($centavos, $telefono, $concepto, $numRef, $vence, $meta, $bancoPey);
            $db->prepare("UPDATE {$p}_cobros SET pey_id = ?, codi_id = ?, estado = 'pendiente' WHERE id = ?")
               ->execute([$r['pey_id'], $r['codi_id'], $id]);
        }
    } catch (RuntimeException $e) {
        // Sin respuesta buena de Pey nadie pudo pagar ese cobro: queda «fallido» y se puede volver a intentar con otro uid.
        error_log('codi_crear_cobro: ' . $e->getMessage());
        $db->prepare("UPDATE {$p}_cobros SET estado = 'fallido', error = ? WHERE id = ?")->execute([mb_substr($e->getMessage(), 0, 255), $id]);
    }
    bitacora($db, $cuentaId, $sesion['usuario_id'], 'cobro_crear', ['cobro' => $id, 'tipo' => $tipo, 'modo' => $modo]);
    return codi_cobro_por_uid($db, $cuentaId, $uid);
}

function codi_cobro_por_uid(PDO $db, int $cuentaId, string $uid): ?array {
    $q = $db->prepare('SELECT * FROM ' . prefijo() . '_cobros WHERE cuenta_id = ? AND uid = ?');
    $q->execute([$cuentaId, $uid]);
    $r = $q->fetch();
    return $r ? codi_cobro_publico($r) : null;
}

/** Lo que sale de un cobro hacia la web o la app (sin ids internos de otras cuentas). */
function codi_cobro_publico(array $r): array {
    $vencido = in_array($r['estado'], ['pendiente', 'creando'], true) && $r['vence_en'] && strtotime($r['vence_en'] . ' UTC') < time();
    return [
        'uid' => $r['uid'], 'tipo' => $r['tipo'], 'proposito' => $r['proposito'] ?? 'donativo', 'monto_centavos' => (int)$r['monto_centavos'], 'concepto' => $r['concepto'],
        'estado' => $vencido ? 'vencido' : $r['estado'], 'modo' => $r['modo'], 'telefono_ult4' => $r['telefono_ult4'],
        'qr_texto' => $r['qr_texto'] ?? null, 'qr_imagen' => $r['qr_imagen'] ?? null, 'error' => $r['error'] !== '' ? 'No se pudo generar el cobro. Intenta otra vez.' : '',
        'pagado_centavos' => (int)$r['pagado_centavos'], 'vence_en' => $r['vence_en'] ? $r['vence_en'] . 'Z' : null,
        'creado_en' => $r['creado_en'] . 'Z',
    ];
}

/**
 * Aplica un aviso de Pey ya verificado. SIEMPRE consulta de vuelta antes de creer (P1).
 * Devuelve el resultado que se anota en avisos_pey: pagado | revision | ya_estaba | cobro_desconocido |
 * no_pagada | cuenta_actualizada | ignorado.
 */
function codi_aplicar_aviso(PDO $db, array $ev): string {
    $p = prefijo();
    $tipo = (string)($ev['type'] ?? '');
    if ($tipo === 'bank.account.updated') {
        $peyId = (string)($ev['bankAccountId'] ?? '');
        if ($peyId === '') return 'ignorado';
        $c = pey_consultar_cuenta($db, $peyId);
        if (!$c || $c['estado'] === '') return 'cuenta_desconocida';
        $db->prepare("UPDATE {$p}_cuentas_banco SET estado = ?, error = ? WHERE pey_id = ?")->execute([$c['estado'], mb_substr($c['error'], 0, 255), $peyId]);
        return 'cuenta_actualizada';
    }
    if ($tipo !== 'codi.qr.payment_received' && $tipo !== 'codi.pn.payment_received') return 'ignorado';

    $tx = (string)($ev['transactionId'] ?? '');
    if ($tx === '') return 'ignorado';
    $t = pey_consultar_transaccion($db, $tx);
    if (!$t || !$t['pagada']) return 'no_pagada';

    // ¿De qué cobro? QR: por su IDC (codiQrId); push: por el transactionId que dio Pey al crearlo.
    $peyCobro = $tipo === 'codi.qr.payment_received' ? (string)($ev['codiQrId'] ?? '') : $tx;
    $q = $db->prepare("SELECT * FROM {$p}_cobros WHERE pey_id = ? LIMIT 1");
    $q->execute([$peyCobro]);
    $cobro = $q->fetch();
    if (!$cobro) return 'cobro_desconocido';

    $esperado = (int)$cobro['monto_centavos'];
    $estadoPago = ($esperado === 0 || $esperado === $t['centavos']) ? 'confirmado' : 'revision';
    $db->beginTransaction();
    try {
        $ins = $db->prepare("INSERT IGNORE INTO {$p}_pagos (cuenta_id, uid, cobro_id, pey_transaccion, monto_centavos, clave_rastreo, pagado_en, estado, motivo)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $ins->execute([(int)$cobro['cuenta_id'], uuid4(), (int)$cobro['id'], $tx, $t['centavos'], $t['rastreo'],
                       $t['pagado_en'] ?? gmdate('Y-m-d H:i:s'), $estadoPago, $estadoPago === 'revision' ? 'Llegó un monto distinto al del cobro' : '']);
        if ($ins->rowCount() === 0) { $db->commit(); return 'ya_estaba'; }
        $db->prepare("UPDATE {$p}_cobros SET pagado_centavos = pagado_centavos + ?, estado = 'pagado' WHERE id = ?")->execute([$t['centavos'], (int)$cobro['id']]);
        bitacora($db, (int)$cobro['cuenta_id'], null, 'pago_confirmado', ['cobro' => (int)$cobro['id'], 'estado' => $estadoPago]);
        if ($estadoPago === 'confirmado' && ($cobro['proposito'] ?? '') === 'cuota' && $cobro['cuota_id']) {
            codi_cuota_pagada($db, (int)$cobro['cuota_id'], (int)$cobro['cuenta_id']);
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
    return $estadoPago === 'confirmado' ? 'pagado' : 'revision';
}

/**
 * Una cuota pagada completa (dentro de la transacción del pago). Inscripción → la fundación pasa a
 * revisión. Comisión → si estaba pausada y ya no debe nada vencido, vuelve a recibir donativos.
 */
function codi_cuota_pagada(PDO $db, int $cuotaId, int $cuentaId): void {
    $p = prefijo();
    $q = $db->prepare("SELECT tipo FROM {$p}_cuotas WHERE id = ? AND cuenta_id = ?");
    $q->execute([$cuotaId, $cuentaId]);
    $tipo = (string)$q->fetchColumn();
    if ($tipo === '') return;
    $db->prepare("UPDATE {$p}_cuotas SET estado = 'pagada', pagada_en = UTC_TIMESTAMP() WHERE id = ? AND estado IN ('pendiente','vencida')")->execute([$cuotaId]);
    if ($tipo === 'inscripcion') {
        $db->prepare("UPDATE {$p}_fundaciones SET estado = 'en_revision', motivo = '' WHERE cuenta_id = ? AND estado = 'registro'")->execute([$cuentaId]);
    } else {
        $db->prepare("UPDATE {$p}_fundaciones SET estado = 'aprobada', motivo = '' WHERE cuenta_id = ? AND estado = 'pausada'
                        AND NOT EXISTS (SELECT 1 FROM {$p}_cuotas WHERE cuenta_id = ? AND estado = 'vencida')")->execute([$cuentaId, $cuentaId]);
    }
    bitacora($db, $cuentaId, null, 'cuota_pagada', ['cuota' => $cuotaId, 'tipo' => $tipo]);
}
