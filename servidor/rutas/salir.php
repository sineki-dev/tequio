<?php
declare(strict_types=1);
/* Ruta `salir`: cierra la sesión que llama (la revoca en el servidor y borra la cookie). POST. */
require_once __DIR__ . '/../sesion.php';

[$db, $sesion] = ruta_con_sesion('salir');
exigir_metodo('POST');
$db->prepare('UPDATE ' . prefijo() . '_sesiones SET revocada = 1 WHERE id = ?')->execute([$sesion['sesion_id']]);
setcookie(SESION_COOKIE, '', ['expires' => 1, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
responder([]);
