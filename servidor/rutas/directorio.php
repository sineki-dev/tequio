<?php
declare(strict_types=1);
/*
 * Ruta pública `directorio`: fundaciones publicadas (y pausadas, sin botón de donar).
 *   GET ?causa=…&q=texto            lista
 *   GET ?slug=…                       una fundación, con sus proyectos y su rendición de cuentas general
 *   GET ?slug=…&proyecto=…            un proyecto con evidencias y declaraciones
 * Las fundaciones de ejemplo (ficticias) sólo salen con Pey en modo simulado.
 * Sólo datos públicos: nunca CLABE, correo ni montos recibidos. Límite: 120 por minuto por IP.
 */
require_once __DIR__ . '/../proyectos.php';

$db = base_datos();
$p = prefijo();
ruta_publica($db, $p, 'directorio', 120, 60, sal_privada());
exigir_metodo('GET');

if (isset($_GET['slug'])) {
    $f = fundacion_por_slug($db, (string)$_GET['slug']);
    if (!$f || !in_array($f['estado'], ['aprobada', 'pausada'], true) || ((int)$f['ejemplo'] === 1 && pey_modo() !== 'simulado')) responder_error('No encontramos esa fundación.', 404);
    $cuentaId = (int)$f['cuenta_id'];
    if (isset($_GET['proyecto'])) {
        $pr = proyecto_por_slug($db, $cuentaId, (string)$_GET['proyecto']);
        if (!$pr || $pr['estado'] === 'oculto') responder_error('No encontramos ese proyecto.', 404);
        responder(['fundacion' => fundacion_publica($db, $f), 'proyecto' => proyecto_publico($db, $f, $pr, true), 'pey_modo' => pey_modo()]);
    }
    [$recibido, $n] = recibido($db, $cuentaId, null);
    responder(['fundacion' => fundacion_publica($db, $f) + ['recibido_centavos' => $recibido, 'donativos' => $n],
               'proyectos' => proyectos_publicos($db, $f),
               'rendicion' => ['evidencias' => evidencias_publicas($db, $cuentaId, null), 'declaraciones' => declaraciones_publicas($db, $cuentaId, null),
                               'declaracion_texto' => declaracion_texto($f['razon_social'], null),
                               'declaracion_textos' => declaracion_textos($f['razon_social'], null)],
               'pey_modo' => pey_modo()]);
}
$donde = ["estado IN ('aprobada','pausada')"];
if (pey_modo() !== 'simulado') $donde[] = 'ejemplo = 0';   // las ficticias sólo se enseñan sin dinero real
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
// Proyectos con meta para la portada: sólo sin filtros (la búsqueda es de fundaciones).
$destacados = ($texto === '' && $causa === '') ? proyectos_destacados($db) : [];
responder(['fundaciones' => $lista, 'causas' => CAUSAS, 'proyectos' => $destacados, 'pey_modo' => pey_modo()]);
