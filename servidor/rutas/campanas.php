<?php
declare(strict_types=1);
/*
 * Ruta pública `campanas`: emergencias y eventos especiales.
 *   GET              campañas activas (y las cerradas de los últimos 90 días) con su total
 *   GET ?slug=…      una campaña: proyectos de fundaciones verificadas y enlaces a fondos oficiales
 * Lo recibido es la suma de los donativos confirmados a sus proyectos (cada uno fue directo a la
 * CLABE de su fundación). Límite: 120 por minuto por IP.
 */
require_once __DIR__ . '/../campanas.php';

$db = base_datos();
$p = prefijo();
ruta_publica($db, $p, 'campanas', 120, 60, sal_privada());
exigir_metodo('GET');

if (isset($_GET['slug'])) {
    $c = campana_por_slug($db, (string)$_GET['slug']);
    if (!$c || $c['estado'] === 'oculta') responder_error('No encontramos esa campaña.', 404);
    responder(['campana' => campana_publica($db, $c, true), 'pey_modo' => pey_modo()]);
}
$lista = $db->query("SELECT * FROM {$p}_campanas WHERE estado = 'activa' OR (estado = 'cerrada' AND actualizado_en > UTC_TIMESTAMP() - INTERVAL 90 DAY)
                     ORDER BY estado = 'activa' DESC, id DESC LIMIT 30")->fetchAll();
responder(['campanas' => array_map(static fn(array $c): array => campana_publica($db, $c), $lista), 'tipos' => TIPOS_CAMPANA]);
