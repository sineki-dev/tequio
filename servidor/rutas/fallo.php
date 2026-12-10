<?php
declare(strict_types=1);
/*
 * Ruta pública `fallo` (MOTOR.md §6, paracaídas): la app manda aquí, en su siguiente apertura,
 * la traza que guardó al caerse. Sin token: la app pudo caerse antes de tener sesión.
 *
 *   POST {"version": 12, "aparato": "<id de instalación>", "traza": "…"}
 *
 * - Límite por IP (20 por hora): nadie llena la tabla a propósito.
 * - Todo se recorta y se limpia; la traza no lleva datos del cliente (la app sólo manda la pila).
 * - La tabla se poda sola (servidor/limpiar.php).
 */

require_once __DIR__ . '/../base.php';
require_once __DIR__ . '/../permisos.php';

$db = base_datos();
$prefijo = prefijo();
ruta_publica($db, $prefijo, 'fallo', 20, 3600, (string)(config_privada()['sal'] ?? ''));

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') responder_error('Método no permitido.', 405);

$datos = json_decode((string)file_get_contents('php://input', false, null, 0, 20000), true);
if (!is_array($datos)) responder_error('Petición inválida.', 400);

$traza = mb_substr(mb_scrub((string)($datos['traza'] ?? ''), 'UTF-8'), 0, 6000);
$aparato = substr((string)preg_replace('/[^A-Za-z0-9_-]/', '', (string)($datos['aparato'] ?? '')), 0, 64);
$version = max(0, min(2000000000, (int)($datos['version'] ?? 0)));
if (trim($traza) === '') responder_error('Falta la traza.', 400);

$db->prepare("INSERT INTO {$prefijo}_fallos (version_code, aparato, traza) VALUES (?, ?, ?)")
   ->execute([$version, $aparato, $traza]);

responder([]);
