<?php
declare(strict_types=1);
/* Ruta `yo`: quién soy, mi cuenta, mi rol, módulos, modo de Pey y el CSRF de la web. GET. */
require_once __DIR__ . '/../sesion.php';
require_once __DIR__ . '/../versiones.php';
require_once __DIR__ . '/../fundaciones.php';
require_once __DIR__ . '/../uso.php';

[$db, $sesion] = ruta_con_sesion('yo');
$p = prefijo();
$q = $db->prepare("SELECT nombre, segmento FROM {$p}_cuentas WHERE id = ?");
$q->execute([$sesion['cuenta_id']]);
$cuenta = $q->fetch() ?: ['nombre' => '', 'segmento' => ''];
$salida = [
    'nombre' => $sesion['nombre'],
    'rol' => $sesion['rol'],
    'cuenta' => ['nombre' => $cuenta['nombre'], 'segmento' => $cuenta['segmento']],
    'modulos' => modulos_de_cuenta($db, $p, $sesion['cuenta_id'], (string)$cuenta['segmento'], []),
    'pey_modo' => pey_modo(),
    'admin' => es_admin($db, $sesion['usuario_id']),
];
if ($sesion['canal'] === 'web') $salida['csrf'] = csrf_de($sesion['token']);
try { uso_apuntar($db, $sesion, 'inicio'); } catch (Throwable $e) { error_log('uso: ' . $e->getMessage()); }
responder($salida);
