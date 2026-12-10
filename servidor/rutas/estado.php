<?php
declare(strict_types=1);
/* Ruta `estado` (capas 1, 2, 5 y 6 de actualización): la app la pide al abrir. GET ?version=N */
require_once __DIR__ . '/../sesion.php';
require_once __DIR__ . '/../versiones.php';

[$db, $sesion] = ruta_con_sesion('estado');
$p = prefijo();
$q = $db->prepare("SELECT segmento FROM {$p}_cuentas WHERE id = ?");
$q->execute([$sesion['cuenta_id']]);
$version = max(0, (int)($_GET['version'] ?? 0));
responder(estado_app($db, $p, $sesion['cuenta_id'], (string)$q->fetchColumn(), [], $version));
