<?php
declare(strict_types=1);
/*
 * Ruta pública `login`: correo + contraseña → sesión (cookie en web, token en app).
 *   POST {"correo","clave","canal":"web|app","aparato"}
 * Límite: 10 intentos cada 15 min por IP (además del bloqueo de red del servidor). Mismo mensaje
 * y mismo tiempo exista o no el correo.
 */
require_once __DIR__ . '/../sesion.php';

$db = base_datos();
$p = prefijo();
ruta_publica($db, $p, 'login', 10, 900, sal_privada());
exigir_metodo('POST');
origen_propio();

$d = leer_json();
$correo = mb_strtolower(texto($d, 'correo', 190));
$clave = (string)($d['clave'] ?? '');
$q = $db->prepare("SELECT u.id, u.clave_hash, m.cuenta_id
                     FROM {$p}_usuarios u
                     JOIN {$p}_miembros m ON m.usuario_id = u.id AND m.activo = 1
                    WHERE u.correo = ? AND u.activo = 1
                 ORDER BY m.rol = 'dueno' DESC, m.id LIMIT 1");
$q->execute([$correo]);
$u = $q->fetch();
$hash = $u['clave_hash'] ?? '$2y$10$abcdefghijklmnopqrstuuJ7xC0hSx0Jb2e8nB0y3m3HyP4C2bqyG';
$bien = password_verify(mb_substr($clave, 0, 200), $hash);
if (!$u || !$bien) responder_error('Correo o contraseña incorrectos.', 401);
if (password_needs_rehash($u['clave_hash'], PASSWORD_DEFAULT)) {
    $db->prepare("UPDATE {$p}_usuarios SET clave_hash = ? WHERE id = ?")->execute([password_hash($clave, PASSWORD_DEFAULT), (int)$u['id']]);
}
$canal = ($d['canal'] ?? '') === 'app' ? 'app' : 'web';
responder(sesion_crear($db, (int)$u['id'], (int)$u['cuenta_id'], $canal, texto($d, 'aparato', 64)));
