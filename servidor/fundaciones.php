<?php
declare(strict_types=1);
/*
 * Fundaciones: perfil público, inscripción, comisión mensual y aprobación (DECISIONES 10 dic 2026).
 * El dinero de los donativos va directo a la CLABE de la fundación; lo que cobra Codi (inscripción
 * única y 1% mensual de lo recibido) son cobros CoDi aparte a la CLABE de Codi. Nunca se descuenta
 * nada de un donativo.
 */

require_once __DIR__ . '/codi.php';

const INSCRIPCION_CENTAVOS = 150000;      // $1,500 MXN, única, no reembolsable ni abonable
const COMISION_PUNTOS_BASE = 100;         // 1% = 100 puntos base sobre lo recibido en el mes
const COMISION_DIAS_PARA_PAGAR = 10;      // después se pausa el botón de donar
const ZONA_MEXICO = 'America/Mexico_City';

const CAUSAS = [
    'asistencia' => 'Asistencia social', 'salud' => 'Salud', 'educacion' => 'Educación', 'ninez' => 'Niñez y juventud',
    'ambiente' => 'Medio ambiente', 'animales' => 'Animales', 'cultura' => 'Arte y cultura', 'desastres' => 'Desastres',
    'derechos' => 'Derechos humanos', 'comunidad' => 'Desarrollo comunitario', 'otra' => 'Otra',
];

const ESTADOS_FUNDACION = [
    'registro' => 'Falta completar y pagar la inscripción', 'en_revision' => 'En revisión',
    'correccion' => 'Te pedimos una corrección', 'aprobada' => 'Publicada', 'pausada' => 'Pausada',
    'rechazada' => 'Rechazada',
];

/** RFC de persona moral: 3 letras, fecha AAMMDD y homoclave de 3. */
function fundacion_rfc_valido(string $rfc): bool {
    return preg_match('/^[A-ZÑ&]{3}\d{6}[A-Z0-9]{3}$/u', $rfc) === 1;
}

function fundacion_de_cuenta(PDO $db, int $cuentaId): ?array {
    $q = $db->prepare('SELECT * FROM ' . prefijo() . '_fundaciones WHERE cuenta_id = ?');
    $q->execute([$cuentaId]);
    $r = $q->fetch();
    return $r ?: null;
}

function fundacion_por_slug(PDO $db, string $slug): ?array {
    if (preg_match('/^[a-z0-9-]{1,80}$/', $slug) !== 1) return null;
    $q = $db->prepare('SELECT * FROM ' . prefijo() . '_fundaciones WHERE slug = ?');
    $q->execute([$slug]);
    $r = $q->fetch();
    return $r ?: null;
}

/** Slug único a partir del nombre: «Casa Hogar Ñandú, A.C.» → casa-hogar-nandu-ac. */
function fundacion_slug(PDO $db, string $nombre, int $cuentaId): string {
    $base = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', mb_strtolower($nombre)) ?: 'fundacion';
    $base = trim(preg_replace('/[^a-z0-9]+/', '-', str_replace(['.', "'"], '', $base)), '-') ?: 'fundacion';
    $base = substr($base, 0, 70);
    $q = $db->prepare('SELECT cuenta_id FROM ' . prefijo() . '_fundaciones WHERE slug = ?');
    for ($i = 1; ; $i++) {
        $slug = $i === 1 ? $base : "$base-$i";
        $q->execute([$slug]);
        $de = $q->fetchColumn();
        if ($de === false || (int)$de === $cuentaId) return $slug;
    }
}

/** ¿Puede recibir donativos ahora? Publicada y, con dinero real, con su CLABE activa. */
function fundacion_puede_donar(PDO $db, array $f): bool {
    if ($f['estado'] !== 'aprobada') return false;
    // Ficticias con dinero real: sólo la de demostración, cuya CLABE es la del titular de la llave de Pey
    // (DECISIONES 12 dic 2026). Las demás no tienen CLABE real y por eso no reciben.
    if ((int)($f['ejemplo'] ?? 0) === 1) return true;   // ficticias: sin CLABE, el cobro cae a la cuenta del titular de la llave   // sin CLABE: cae a la cuenta del titular de la llave
    return pey_modo() === 'simulado' || codi_banco_activo($db, (int)$f['cuenta_id']) !== null;
}

/** Lo que ve el público de una fundación (nunca la CLABE, el correo ni ids internos). */
function fundacion_publica(PDO $db, array $f): array {
    return [
        'slug' => $f['slug'], 'nombre' => $f['nombre'], 'razon_social' => $f['razon_social'], 'rfc' => $f['rfc'],
        'causa' => $f['causa'], 'causa_nombre' => CAUSAS[$f['causa']] ?? 'Otra', 'descripcion' => $f['descripcion'],
        'ciudad' => $f['ciudad'], 'estado_mx' => $f['estado_mx'], 'sitio' => $f['sitio'],
        'donataria_sat' => (bool)$f['donataria_sat'] && ((int)($f['ejemplo'] ?? 0) === 0 || pey_modo() === 'simulado'),   // una ficticia no da recibo deducible real 'puede_donar' => fundacion_puede_donar($db, $f),
        'ejemplo' => (int)($f['ejemplo'] ?? 0) === 1,
        'portada' => function_exists('portada_url') ? portada_url((string)$f['slug'], null, $f['portada'] ?? null) : null,
        'lat' => isset($f['lat']) ? (float)$f['lat'] : null, 'lng' => isset($f['lng']) ? (float)$f['lng'] : null,
    ];
}

/** Lo que falta para pedir la revisión: perfil, CLABE a nombre de la fundación e inscripción. */
function fundacion_pasos(PDO $db, ?array $f, int $cuentaId): array {
    $p = prefijo();
    $q = $db->prepare("SELECT estado FROM {$p}_cuentas_banco WHERE cuenta_id = ? AND tipo = 'BUSINESS' AND estado <> 'ERROR' ORDER BY id DESC LIMIT 1");
    $q->execute([$cuentaId]);
    $clabe = (string)$q->fetchColumn();
    $q = $db->prepare("SELECT estado FROM {$p}_cuotas WHERE cuenta_id = ? AND tipo = 'inscripcion'");
    $q->execute([$cuentaId]);
    $insc = (string)$q->fetchColumn();
    return [
        'perfil' => $f !== null,
        'clabe' => $clabe === '' ? 'falta' : ($clabe === 'ACTIVE' ? 'activa' : 'en_revision'),
        'inscripcion' => $insc === 'pagada' ? 'pagada' : 'falta',
    ];
}

/** Cuota de una cuenta (para la pantalla). */
function fundacion_cuota_publica(array $c): array {
    return [
        'id' => (int)$c['id'], 'tipo' => $c['tipo'], 'periodo' => $c['periodo'], 'base_centavos' => (int)$c['base_centavos'],
        'monto_centavos' => (int)$c['monto_centavos'], 'estado' => $c['estado'],
        'vence_en' => $c['vence_en'] ? str_replace(' ', 'T', $c['vence_en']) . 'Z' : null,
        'pagada_en' => $c['pagada_en'] ? str_replace(' ', 'T', $c['pagada_en']) . 'Z' : null,
    ];
}

/** Inscripción de la cuenta: la crea si no existe (sólo con perfil y CLABE). */
function fundacion_inscripcion(PDO $db, int $cuentaId): array {
    $p = prefijo();
    $f = fundacion_de_cuenta($db, $cuentaId);
    $pasos = fundacion_pasos($db, $f, $cuentaId);
    if (!$f) responder_error('Primero completa los datos de tu fundación.', 409);
    if ($pasos['clabe'] === 'falta') responder_error('Primero registra la CLABE a nombre de la fundación.', 409);
    $db->prepare("INSERT IGNORE INTO {$p}_cuotas (cuenta_id, tipo, periodo, monto_centavos, estado) VALUES (?, 'inscripcion', '', ?, 'pendiente')")
       ->execute([$cuentaId, INSCRIPCION_CENTAVOS]);
    $q = $db->prepare("SELECT * FROM {$p}_cuotas WHERE cuenta_id = ? AND tipo = 'inscripcion'");
    $q->execute([$cuentaId]);
    return $q->fetch();
}

/** Comisión del mes: 1% redondeado al centavo (medio centavo hacia arriba). */
function fundacion_comision(int $baseCentavos): int {
    return intdiv($baseCentavos * COMISION_PUNTOS_BASE + 5000, 10000);
}

/** Inicio y fin (UTC) de un mes de la Ciudad de México 'AAAA-MM'. */
function fundacion_mes_utc(string $periodo): array {
    $zona = new DateTimeZone(ZONA_MEXICO);
    $ini = new DateTimeImmutable($periodo . '-01 00:00:00', $zona);
    $fin = $ini->modify('+1 month');
    $utc = new DateTimeZone('UTC');
    return [$ini->setTimezone($utc)->format('Y-m-d H:i:s'), $fin->setTimezone($utc)->format('Y-m-d H:i:s')];
}

/** Lo recibido en donativos confirmados por una cuenta en un mes. */
function fundacion_recibido_mes(PDO $db, int $cuentaId, string $periodo): int {
    $p = prefijo();
    [$ini, $fin] = fundacion_mes_utc($periodo);
    $q = $db->prepare("SELECT COALESCE(SUM(pg.monto_centavos), 0) FROM {$p}_pagos pg JOIN {$p}_cobros c ON c.id = pg.cobro_id
                        WHERE pg.cuenta_id = ? AND c.proposito = 'donativo' AND pg.estado IN ('confirmado','revision')
                          AND pg.pagado_en >= ? AND pg.pagado_en < ?
                          AND NOT EXISTS (SELECT 1 FROM {$p}_proyectos pr JOIN {$p}_campanas ca ON ca.id = pr.campana_id
                                           WHERE pr.id = c.proyecto_id AND ca.sin_comision = 1)");
    $q->execute([$cuentaId, $ini, $fin]);
    return (int)$q->fetchColumn();
}

/**
 * Corre a diario (cron): genera la comisión del mes anterior a quien recibió algo (una vez por mes,
 * idempotente) y pausa a quien tiene una comisión vencida. Devuelve un resumen sin datos personales.
 */
function fundacion_cobrar_comisiones(PDO $db, ?DateTimeImmutable $ahora = null): array {
    $p = prefijo();
    $ahora = $ahora ?: new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $periodo = $ahora->setTimezone(new DateTimeZone(ZONA_MEXICO))->modify('first day of last month')->format('Y-m');
    $vence = $ahora->modify('+' . COMISION_DIAS_PARA_PAGAR . ' days')->format('Y-m-d H:i:s');
    $creadas = 0;
    $cuentas = $db->query("SELECT cuenta_id FROM {$p}_fundaciones WHERE estado IN ('aprobada','pausada') AND ejemplo = 0")->fetchAll(PDO::FETCH_COLUMN);
    $ins = $db->prepare("INSERT IGNORE INTO {$p}_cuotas (cuenta_id, tipo, periodo, base_centavos, monto_centavos, estado, vence_en)
                         VALUES (?, 'comision', ?, ?, ?, 'pendiente', ?)");
    foreach ($cuentas as $cuentaId) {
        $base = fundacion_recibido_mes($db, (int)$cuentaId, $periodo);
        $monto = fundacion_comision($base);
        if ($monto < 1) continue;   // no recibió nada: no paga nada
        $ins->execute([(int)$cuentaId, $periodo, $base, $monto, $vence]);
        if ($ins->rowCount() > 0) {
            $creadas++;
            bitacora($db, (int)$cuentaId, null, 'comision_generada', ['periodo' => $periodo]);
        }
    }
    $vencidas = $db->prepare("UPDATE {$p}_cuotas SET estado = 'vencida' WHERE tipo = 'comision' AND estado = 'pendiente' AND vence_en < ?");
    $vencidas->execute([$ahora->format('Y-m-d H:i:s')]);
    $pausa = $db->prepare("UPDATE {$p}_fundaciones f SET f.estado = 'pausada',
                             f.motivo = 'Tienes una comisión vencida. Págala y tu botón de donar vuelve solo.'
                           WHERE f.estado = 'aprobada' AND EXISTS (SELECT 1 FROM {$p}_cuotas c WHERE c.cuenta_id = f.cuenta_id AND c.estado = 'vencida')");
    $pausa->execute();
    return ['periodo' => $periodo, 'comisiones_nuevas' => $creadas, 'vencidas' => $vencidas->rowCount(), 'pausadas' => $pausa->rowCount()];
}

/** ¿Es administrador de la plataforma? (aprueba fundaciones). Se prende con servidor/admin.php. */
function es_admin(PDO $db, int $usuarioId): bool {
    $q = $db->prepare('SELECT admin FROM ' . prefijo() . '_usuarios WHERE id = ?');
    $q->execute([$usuarioId]);
    return (int)$q->fetchColumn() === 1;
}
