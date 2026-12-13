<?php
declare(strict_types=1);
/*
 * Campañas especiales (DECISIONES 10 dic 2026): emergencias por desastre y eventos reconocidos.
 * Las crea un administrador de Codi. Una campaña NO recibe dinero: agrupa proyectos de fundaciones
 * verificadas (cada donativo va directo a la CLABE de esa fundación, con su rendición de cuentas)
 * y enlaza a fondos oficiales, que se donan en su propio sitio. Codi nunca cobra a nombre de otro
 * (Teletón, Cruz Roja, gobierno): si quieren recibir por Codi, se registran como cualquier fundación.
 */
require_once __DIR__ . '/proyectos.php';

const TIPOS_CAMPANA = ['emergencia' => 'Emergencia', 'evento' => 'Evento especial'];

function campana_por_slug(PDO $db, string $slug): ?array {
    $q = $db->prepare('SELECT * FROM ' . prefijo() . '_campanas WHERE slug = ?');
    $q->execute([$slug]);
    $c = $q->fetch();
    return $c ?: null;
}

function campana_por_id(PDO $db, int $id): ?array {
    $q = $db->prepare('SELECT * FROM ' . prefijo() . '_campanas WHERE id = ?');
    $q->execute([$id]);
    $c = $q->fetch();
    return $c ?: null;
}

function campana_abierta(array $c): bool {
    return $c['estado'] === 'activa' && ($c['termina_en'] === null || $c['termina_en'] >= hoy_mexico());
}

function campana_slug(PDO $db, string $titulo, int $propioId = 0): string {
    $base = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $titulo) ?: '')), '-');
    $base = substr($base !== '' ? $base : 'campana', 0, 70);
    $q = $db->prepare('SELECT COUNT(*) FROM ' . prefijo() . '_campanas WHERE slug = ? AND id <> ?');
    for ($i = 1, $slug = $base; ; $slug = $base . '-' . ++$i) {
        $q->execute([$slug, $propioId]);
        if ((int)$q->fetchColumn() === 0) return $slug;
    }
}

/** Lo resumido que se enseña en un proyecto que pertenece a una campaña. */
function campana_chica(array $c): array {
    return ['slug' => $c['slug'], 'titulo' => $c['titulo'], 'tipo' => $c['tipo'], 'tipo_nombre' => TIPOS_CAMPANA[$c['tipo']] ?? $c['tipo']];
}

function campana_enlaces(PDO $db, int $campanaId): array {
    $q = $db->prepare('SELECT id, nombre, url, nota FROM ' . prefijo() . '_campana_enlaces WHERE campana_id = ? ORDER BY id');
    $q->execute([$campanaId]);
    return array_map(static fn(array $e): array => ['id' => (int)$e['id'], 'nombre' => $e['nombre'], 'url' => $e['url'], 'nota' => $e['nota']], $q->fetchAll());
}

/** Proyectos visibles de la campaña: de fundaciones publicadas y no ocultos. */
function campana_proyectos(PDO $db, int $campanaId): array {
    $p = prefijo();
    $q = $db->prepare("SELECT pr.*, f.id AS f_id FROM {$p}_proyectos pr JOIN {$p}_fundaciones f ON f.cuenta_id = pr.cuenta_id
                        WHERE pr.campana_id = ? AND pr.estado <> 'oculto' AND f.estado IN ('aprobada','pausada')
                        ORDER BY pr.estado = 'activo' DESC, pr.id LIMIT 300");
    $q->execute([$campanaId]);
    $lista = [];
    foreach ($q->fetchAll() as $pr) {
        $f = fundacion_de_cuenta($db, (int)$pr['cuenta_id']);
        $lista[] = proyecto_publico($db, $f, $pr) + ['fundacion' => ['slug' => $f['slug'], 'nombre' => $f['nombre'], 'ciudad' => $f['ciudad'], 'donataria_sat' => (bool)$f['donataria_sat'] && ((int)($f['ejemplo'] ?? 0) === 0 || pey_modo() === 'simulado')]];
    }
    return $lista;
}

function campana_publica(PDO $db, array $c, bool $detalle = false): array {
    $p = prefijo();
    $q = $db->prepare("SELECT COALESCE(SUM(pg.monto_centavos), 0) AS total, COUNT(pg.id) AS n, COUNT(DISTINCT pr.cuenta_id) AS fundaciones
                         FROM {$p}_proyectos pr
                         JOIN {$p}_fundaciones f ON f.cuenta_id = pr.cuenta_id AND f.estado IN ('aprobada','pausada')
                         LEFT JOIN {$p}_cobros co ON co.proyecto_id = pr.id AND co.proposito = 'donativo'
                         LEFT JOIN {$p}_pagos pg ON pg.cobro_id = co.id AND pg.estado IN ('confirmado','revision')
                        WHERE pr.campana_id = ? AND pr.estado <> 'oculto'");
    $q->execute([(int)$c['id']]);
    $t = $q->fetch();
    $q = $db->prepare("SELECT COUNT(DISTINCT pr.cuenta_id) FROM {$p}_proyectos pr JOIN {$p}_fundaciones f ON f.cuenta_id = pr.cuenta_id AND f.estado IN ('aprobada','pausada')
                        WHERE pr.campana_id = ? AND pr.estado <> 'oculto'");
    $q->execute([(int)$c['id']]);
    $abierta = campana_abierta($c);
    $r = campana_chica($c) + [
        'descripcion' => $c['descripcion'], 'zona' => $c['zona'], 'termina_en' => $c['termina_en'],
        'estado' => $abierta ? 'activa' : ($c['estado'] === 'oculta' ? 'oculta' : 'cerrada'),
        'sin_comision' => (bool)$c['sin_comision'],
        'recibido_centavos' => (int)$t['total'], 'donativos' => (int)$t['n'], 'fundaciones' => (int)$q->fetchColumn(),
        'creado_en' => str_replace(' ', 'T', $c['creado_en']) . 'Z',
    ];
    if ($detalle) {
        $r['proyectos'] = campana_proyectos($db, (int)$c['id']);
        $r['enlaces'] = campana_enlaces($db, (int)$c['id']);
    }
    return $r;
}

/** Campañas a las que una fundación puede sumar un proyecto. */
function campanas_abiertas(PDO $db): array {
    $lista = $db->query('SELECT * FROM ' . prefijo() . "_campanas WHERE estado = 'activa' ORDER BY id DESC LIMIT 50")->fetchAll();
    return array_values(array_filter($lista, 'campana_abierta'));
}

/** Liga de fondo oficial: sólo https y sin credenciales en la dirección. */
function campana_url_valida(string $url): bool {
    if (strlen($url) > 500 || !filter_var($url, FILTER_VALIDATE_URL)) return false;
    $u = parse_url($url);
    return ($u['scheme'] ?? '') === 'https' && !empty($u['host']) && !isset($u['user']) && !isset($u['pass']);
}
