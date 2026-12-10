<?php
declare(strict_types=1);
/*
 * Ruta pública `registro`: crea persona, cuenta (negocio o persona) y la deja como dueña.
 *   POST {"nombre","correo","clave","cuenta","segmento":"negocio|persona","canal":"web|app","aparato"}
 * Límite: 5 por hora por IP. Origen propio en web. La respuesta no dice si el correo ya existía.
 */
require_once __DIR__ . '/../sesion.php';

$db = base_datos();
$p = prefijo();
ruta_publica($db, $p, 'registro', 5, 3600, sal_privada());
exigir_metodo('POST');
origen_propio();

$d = leer_json();
if (texto($d, 'sitio', 50) !== '') responder_error('Petición inválida.', 400);   // honeypot
$nombre = texto($d, 'nombre', 120);
$correo = mb_strtolower(texto($d, 'correo', 190));
$clave = (string)($d['clave'] ?? '');
$cuenta = texto($d, 'cuenta', 120);
$segmento = ($d['segmento'] ?? '') === 'persona' ? 'persona' : 'negocio';
$canal = ($d['canal'] ?? '') === 'app' ? 'app' : 'web';

if ($nombre === '' || !filter_var($correo, FILTER_VALIDATE_EMAIL)) responder_error('Revisa tu nombre y tu correo.', 400);
if (mb_strlen($clave) < 10 || mb_strlen($clave) > 200) responder_error('La contraseña debe tener al menos 10 caracteres.', 400);
if ($cuenta === '') $cuenta = $nombre;

$db->beginTransaction();
try {
    $ins = $db->prepare("INSERT IGNORE INTO {$p}_usuarios (correo, nombre, clave_hash) VALUES (?, ?, ?)");
    $ins->execute([$correo, $nombre, password_hash($clave, PASSWORD_DEFAULT)]);
    if ($ins->rowCount() === 0) {
        $db->rollBack();
        responder_error('No se pudo crear la cuenta. Si ya tienes una, entra con tu correo.', 409);
    }
    $usuarioId = (int)$db->lastInsertId();
    $db->prepare("INSERT INTO {$p}_cuentas (nombre, segmento) VALUES (?, ?)")->execute([$cuenta, $segmento]);
    $cuentaId = (int)$db->lastInsertId();
    $db->prepare("INSERT INTO {$p}_miembros (cuenta_id, usuario_id, rol) VALUES (?, ?, 'dueno')")->execute([$cuentaId, $usuarioId]);
    bitacora($db, $cuentaId, $usuarioId, 'registro', ['segmento' => $segmento, 'canal' => $canal]);
    $db->commit();
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    error_log('registro: ' . $e->getMessage());
    responder_error('No se pudo crear la cuenta. Intenta más tarde.', 500);
}
responder(sesion_crear($db, $usuarioId, $cuentaId, $canal, texto($d, 'aparato', 64)));
