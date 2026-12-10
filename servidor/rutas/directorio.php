<?php
declare(strict_types=1);
/*
 * Ruta pública `directorio`: fundaciones publicadas (y pausadas, sin botón de donar).
 *   GET ?causa=…&q=texto            lista
 *   GET ?slug=…                       una fundación
 * Sólo datos públicos: nunca CLABE, correo ni montos recibidos. Límite: 120 por minuto por IP.
 */
require_once __DIR__ . '/../fundaciones.php';

$db = base_datos();
$p = prefijo();
ruta_publica($db, $p, 'directorio', 120, 60, sal_privada());
exigir_metodo('GET');

if (isset($_GET['slug'])) {
    $f = fundacion_por_slug($db, (string)$_GET['slug']);
    if (!$f || !in_array($f['estado'], ['aprobada', 'pausada'], true)) responder_error('No encontramos esa fundación.', 404);
    responder(['fundacion' => fundacion_publica($db, $f), 'pey_modo' => pey_modo()]);
}
$donde = ["estado IN ('aprobada','pausada')"];
$args = [];
$causa = (string)($_GET['causa'] ?? '');
if (array_key_exists($causa, CAUSAS)) { $donde[] = 'causa = ?'; $args[] = $causa; }
$texto = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 60);
if ($texto !== '') {
    $donde[] = '(nombre LIKE ? OR razon_social LIKE ? OR ciudad LIKE ? OR estado_mx LIKE ?)';
    $like = '%' . addcslashes($texto, '%_\\') . '%';
    array_push($args, $like, $like, $like, $like);
}
$q = $db->prepare("SELECT * FROM {$p}_fundaciones WHERE " . implode(' AND ', $donde) . ' ORDER BY nombre LIMIT 300');
$q->execute($args);
$lista = array_map(static function (array $f) use ($db): array {
    $r = fundacion_publica($db, $f);
    $r['descripcion'] = mb_substr($r['descripcion'], 0, 220);
    return $r;
}, $q->fetchAll());
responder(['fundaciones' => $lista, 'causas' => CAUSAS, 'pey_modo' => pey_modo()]);
