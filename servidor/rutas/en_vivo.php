<?php
declare(strict_types=1);
/*
 * Ruta pública `en_vivo`: los últimos donativos confirmados por Pey, para la pantalla de
 * demostración (/demo), que enseña lo que ve la fundación en su teléfono.   GET [?despues=<id>]
 * Sólo fundación, proyecto, monto, hora y si fue dinero real: nada de quien dona.
 * Límite: 120 por minuto por IP (la página pregunta cada 3 segundos).
 */
require_once __DIR__ . '/../proyectos.php';

$db = base_datos();
$p = prefijo();
ruta_publica($db, $p, 'en_vivo', 120, 60, sal_privada());
exigir_metodo('GET');
$q = $db->prepare("SELECT pg.id, pg.monto_centavos, pg.pagado_en, c.tipo, c.modo, f.nombre, f.slug, f.ejemplo, pr.titulo
                     FROM {$p}_pagos pg
                     JOIN {$p}_cobros c ON c.id = pg.cobro_id AND c.proposito = 'donativo'
                     JOIN {$p}_fundaciones f ON f.cuenta_id = pg.cuenta_id AND f.estado IN ('aprobada','pausada')
                LEFT JOIN {$p}_proyectos pr ON pr.id = c.proyecto_id
                    WHERE pg.estado = 'confirmado' AND pg.id > ?
                 ORDER BY pg.id DESC LIMIT 8");
$q->execute([max(0, (int)($_GET['despues'] ?? 0))]);
$lista = [];
foreach ($q->fetchAll() as $r) {
    $lista[] = ['id' => (int)$r['id'], 'centavos' => (int)$r['monto_centavos'], 'pagado_en' => str_replace(' ', 'T', (string)$r['pagado_en']) . 'Z',
                'tipo' => $r['tipo'], 'real' => $r['modo'] === 'produccion', 'fundacion' => $r['nombre'], 'slug' => $r['slug'],
                'proyecto' => $r['titulo']];
}
$demo = $db->query("SELECT slug, nombre FROM {$p}_fundaciones WHERE ejemplo = 1 AND slug = 'fundacion-raices-comunitarias' LIMIT 1")->fetch() ?: null;
responder(['donativos' => $lista, 'pey_modo' => pey_modo(), 'demo' => $demo]);
