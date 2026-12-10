<?php
declare(strict_types=1);
/*
 * Prende o apaga a un administrador de la plataforma (aprueba fundaciones). Sólo por línea de
 * órdenes en el servidor, como usuario codi:
 *   php admin.php correo@ejemplo.com          prende
 *   php admin.php correo@ejemplo.com --quitar apaga
 * La persona ya debe tener cuenta en Codi.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/sesion.php';

$correo = mb_strtolower((string)($argv[1] ?? ''));
if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) { fwrite(STDERR, "Uso: php admin.php correo [--quitar]\n"); exit(1); }
$valor = in_array('--quitar', $argv, true) ? 0 : 1;
$db = base_datos();
$q = $db->prepare('UPDATE ' . prefijo() . '_usuarios SET admin = ? WHERE correo = ?');
$q->execute([$valor, $correo]);
$q2 = $db->prepare('SELECT id FROM ' . prefijo() . '_usuarios WHERE correo = ?');
$q2->execute([$correo]);
$id = $q2->fetchColumn();
if ($id === false) { fwrite(STDERR, "No hay cuenta con ese correo.\n"); exit(1); }
bitacora($db, null, (int)$id, $valor ? 'admin_prender' : 'admin_quitar');
echo $valor ? "Administrador prendido.\n" : "Administrador apagado.\n";
