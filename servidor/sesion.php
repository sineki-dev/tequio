<?php
declare(strict_types=1);
/*
 * Acceso: alta, entrada y sesión (MOTOR.md §5, entorno W1 y A3). Tablas: migraciones/005_acceso.sql.
 *
 * - Web: cookie `__Host-cdi` (HttpOnly, Secure, SameSite=Strict). Todo lo que no sea GET por cookie
 *   exige la cabecera X-CSRF que entrega `yo` (huella del token con la sal privada).
 * - App: `Authorization: Bearer <token>`. La app guarda el token; el servidor sólo su huella.
 * - El servidor puede matar cualquier sesión (revocada = 1). Dar de baja a alguien cierra todas.
 */

require_once __DIR__ . '/base.php';
require_once __DIR__ . '/permisos.php';

const SESION_DIAS_WEB = 14;
const SESION_DIAS_APP = 90;
const SESION_COOKIE = '__Host-cdi';

/** Cuerpo JSON de la petición, con tope de tamaño. Nunca null: arreglo vacío si no vino nada válido. */
function leer_json(int $maximo = 20000): array {
    $crudo = (string)file_get_contents('php://input', false, null, 0, $maximo);
    $datos = json_decode($crudo, true);
    return is_array($datos) ? $datos : [];
}

/** Texto limpio: UTF-8 válido, sin controles, recortado. */
function texto(array $d, string $clave, int $largo): string {
    $v = mb_scrub((string)($d[$clave] ?? ''), 'UTF-8');
    $v = (string)preg_replace('/[\x00-\x1F\x7F]/u', '', $v);
    return mb_substr(trim($v), 0, $largo);
}

function uuid4(): string {
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

/** Rutas públicas desde la web: si el navegador manda Origin, debe ser el nuestro. */
function origen_propio(): void {
    $origen = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($origen !== '' && $origen !== 'https://' . ($_SERVER['HTTP_HOST'] ?? '')) responder_error('Origen no permitido.', 403);
}

function exigir_metodo(string $metodo): void {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== $metodo) responder_error('Método no permitido.', 405);
}

function sal_privada(): string {
    return (string)(config_privada()['sal'] ?? '');
}

/** Token de protección contra peticiones de otro sitio, ligado a la sesión. */
function csrf_de(string $token): string {
    return substr(hash_hmac('sha256', 'csrf:' . $token, sal_privada()), 0, 40);
}

/** Abre sesión. En web pone la cookie; en app devuelve el token para que la app lo guarde. */
function sesion_crear(PDO $db, int $usuarioId, int $cuentaId, string $canal, string $aparato = ''): array {
    $canal = $canal === 'app' ? 'app' : 'web';
    $token = bin2hex(random_bytes(32));
    $dias = $canal === 'app' ? SESION_DIAS_APP : SESION_DIAS_WEB;
    $vence = gmdate('Y-m-d H:i:s', time() + $dias * 86400);
    $db->prepare('INSERT INTO ' . prefijo() . '_sesiones (usuario_id, cuenta_id, token_hash, canal, aparato, vence_en) VALUES (?, ?, ?, ?, ?, ?)')
       ->execute([$usuarioId, $cuentaId, hash('sha256', $token), $canal, substr($aparato, 0, 64), $vence]);
    if ($canal === 'web') {
        setcookie(SESION_COOKIE, $token, ['expires' => time() + $dias * 86400, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
        return ['csrf' => csrf_de($token)];
    }
    return ['token' => $token];
}

/** Token que trae la petición y por dónde llegó. */
function token_peticion(): array {
    $auth = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    if (preg_match('/^Bearer ([0-9a-f]{64})$/', $auth, $m) === 1) return [$m[1], 'app'];
    $c = (string)($_COOKIE[SESION_COOKIE] ?? '');
    if (preg_match('/^[0-9a-f]{64}$/', $c) === 1) return [$c, 'web'];
    return ['', ''];
}

/**
 * Exige sesión viva. Devuelve ['usuario_id','cuenta_id','rol','miembro_activo','sesion_id','canal','nombre','token'].
 * 401 si no hay o venció (la app pide entrar otra vez sin borrar nada); 403 si falta el CSRF en web.
 */
function exigir_sesion(PDO $db): array {
    [$token, $via] = token_peticion();
    if ($token === '') responder_error('Entra otra vez.', 401);
    $p = prefijo();
    $q = $db->prepare("SELECT s.id, s.usuario_id, s.cuenta_id, s.canal, u.nombre, u.activo AS usuario_activo,
                              m.rol, m.activo AS miembro_activo
                         FROM {$p}_sesiones s
                         JOIN {$p}_usuarios u ON u.id = s.usuario_id
                    LEFT JOIN {$p}_miembros m ON m.cuenta_id = s.cuenta_id AND m.usuario_id = s.usuario_id
                        WHERE s.token_hash = ? AND s.revocada = 0 AND s.vence_en > UTC_TIMESTAMP()");
    $q->execute([hash('sha256', $token)]);
    $s = $q->fetch();
    if (!$s || !(int)$s['usuario_activo']) responder_error('Entra otra vez.', 401);
    if ($via === 'web' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        $enviado = (string)($_SERVER['HTTP_X_CSRF'] ?? '');
        if (!hash_equals(csrf_de($token), $enviado)) responder_error('La página caducó. Recárgala.', 403);
    }
    $db->prepare("UPDATE {$p}_sesiones SET ultimo_uso = UTC_TIMESTAMP() WHERE id = ? AND ultimo_uso < UTC_TIMESTAMP() - INTERVAL 5 MINUTE")
       ->execute([(int)$s['id']]);
    return [
        'usuario_id' => (int)$s['usuario_id'],
        'cuenta_id' => (int)$s['cuenta_id'],
        'rol' => (string)($s['rol'] ?? ''),
        'miembro_activo' => $s['miembro_activo'] !== null && (int)$s['miembro_activo'] === 1,
        'sesion_id' => (int)$s['id'],
        'canal' => $via,
        'nombre' => (string)$s['nombre'],
        'token' => $token,
    ];
}

/** Atajo de toda ruta con sesión: base, sesión y permiso de la ruta. */
function ruta_con_sesion(string $ruta): array {
    $db = base_datos();
    $sesion = exigir_sesion($db);
    api_autorizar($db, prefijo(), $sesion, $ruta);
    return [$db, $sesion];
}

/** Bitácora: ids y claves, nunca datos personales ni montos con nombre. */
function bitacora(PDO $db, ?int $cuentaId, ?int $usuarioId, string $accion, array $ctx = [], ?array $deshacer = null): void {
    $db->prepare('INSERT INTO ' . prefijo() . '_bitacora (cuenta_id, usuario_id, accion, ctx, deshacer) VALUES (?, ?, ?, ?, ?)')
       ->execute([$cuentaId, $usuarioId, $accion, json_encode($ctx, JSON_UNESCAPED_UNICODE), $deshacer ? json_encode($deshacer) : null]);
}
