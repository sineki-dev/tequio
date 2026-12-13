<?php
declare(strict_types=1);
/*
 * Proyectos con meta y rendición de cuentas pública (DECISIONES 10 dic 2026).
 * - El donativo a un proyecto va directo a la CLABE de la fundación, como cualquier donativo. La
 *   meta es informativa: la fundación se queda con lo que junte (no hay «todo o nada»).
 * - Evidencias (fotos, videos enlazados, facturas, recibos) y la declaración bajo protesta de
 *   decir verdad son públicas. Nada se borra: una evidencia se retira con motivo y se ve retirada.
 * - Archivos fuera de la web, en ARCHIVOS_DIR/<cuenta>/; las fotos se vuelven a codificar (se van
 *   los metadatos, como la ubicación GPS) y los PDF se entregan como descarga.
 */

require_once __DIR__ . '/fundaciones.php';

const PROYECTO_META_MIN = 100000;            // $1,000
const PROYECTO_META_MAX = 10000000000;       // $100 millones
const RENDICION_DIAS = 60;                   // días tras cerrar para declarar antes de no poder abrir otro
const ARCHIVO_MAX_BYTES = 10 * 1024 * 1024;  // 10 MB
const FOTO_LADO_MAX = 2000;                  // px
const FOTO_PIXELES_MAX = 30000000;           // 30 MP: arriba de eso no cabe en memoria
const CUENTA_ARCHIVOS_MAX = 500 * 1024 * 1024;
const TIPOS_EVIDENCIA = ['foto' => 'Foto', 'video' => 'Video', 'factura' => 'Factura', 'recibo' => 'Recibo', 'documento' => 'Documento'];

/** Texto de la declaración. Si cambia, sube la versión y deja la anterior en DECLARACION_TEXTOS:
 *  cada firma guarda la versión que aceptó y se le enseña ese texto. v2: la plataforma pasa a llamarse Tequio. */
const DECLARACION_VERSION = 'v2';
const DECLARACION_TEXTOS = [
    'v1' => 'Declaro bajo protesta de decir verdad, en nombre de %s, que los donativos recibidos a través de Codi%s se destinaron a los fines anunciados; que las evidencias publicadas son auténticas y corresponden a ese uso; y que conservamos los comprobantes originales a disposición de quien los solicite conforme a la ley.',
    'v2' => 'Declaro bajo protesta de decir verdad, en nombre de %s, que los donativos recibidos a través de Tequio%s se destinaron a los fines anunciados; que las evidencias publicadas son auténticas y corresponden a ese uso; y que conservamos los comprobantes originales a disposición de quien los solicite conforme a la ley.',
];

function archivos_dir(): string {
    return rtrim((string)(config_privada()['archivos'] ?? '/srv/codi/archivos'), '/');
}

function declaracion_texto(string $razonSocial, ?string $proyecto, string $version = DECLARACION_VERSION): string {
    return sprintf(DECLARACION_TEXTOS[$version] ?? DECLARACION_TEXTOS[DECLARACION_VERSION], $razonSocial, $proyecto !== null ? ' para el proyecto «' . $proyecto . '»' : '');
}

/** Todos los textos por versión, para enseñar a cada firma el que aceptó. */
function declaracion_textos(string $razonSocial, ?string $proyecto): array {
    $r = [];
    foreach (array_keys(DECLARACION_TEXTOS) as $v) $r[$v] = declaracion_texto($razonSocial, $proyecto, $v);
    return $r;
}

function proyecto_por_slug(PDO $db, int $cuentaId, string $slug): ?array {
    if (preg_match('/^[a-z0-9-]{1,80}$/', $slug) !== 1) return null;
    $q = $db->prepare('SELECT * FROM ' . prefijo() . '_proyectos WHERE cuenta_id = ? AND slug = ?');
    $q->execute([$cuentaId, $slug]);
    $r = $q->fetch();
    return $r ?: null;
}

function proyecto_slug(PDO $db, int $cuentaId, string $titulo, int $propioId = 0): string {
    $base = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', mb_strtolower($titulo)) ?: 'proyecto';
    $base = substr(trim(preg_replace('/[^a-z0-9]+/', '-', str_replace(['.', "'"], '', $base)), '-') ?: 'proyecto', 0, 70);
    $q = $db->prepare('SELECT id FROM ' . prefijo() . '_proyectos WHERE cuenta_id = ? AND slug = ?');
    for ($i = 1; ; $i++) {
        $slug = $i === 1 ? $base : "$base-$i";
        $q->execute([$cuentaId, $slug]);
        $de = $q->fetchColumn();
        if ($de === false || (int)$de === $propioId) return $slug;
    }
}

/** Hoy en la Ciudad de México (las fechas de cierre son días de allá). */
function hoy_mexico(): string {
    return (new DateTimeImmutable('now', new DateTimeZone(ZONA_MEXICO)))->format('Y-m-d');
}

/** Recibido y número de donativos confirmados por proyecto (o de toda la fundación si $proyectoId es null). */
function recibido(PDO $db, int $cuentaId, ?int $proyectoId): array {
    $p = prefijo();
    $sql = "SELECT COALESCE(SUM(pg.monto_centavos), 0) AS total, COUNT(*) AS n FROM {$p}_pagos pg JOIN {$p}_cobros c ON c.id = pg.cobro_id
             WHERE pg.cuenta_id = ? AND c.proposito = 'donativo' AND pg.estado IN ('confirmado','revision')";
    $args = [$cuentaId];
    if ($proyectoId !== null) { $sql .= ' AND c.proyecto_id = ?'; $args[] = $proyectoId; }
    $q = $db->prepare($sql);
    $q->execute($args);
    $r = $q->fetch();
    return [(int)$r['total'], (int)$r['n']];
}

/** Evidencias de un proyecto (o generales con null), tal como las ve el público. */
function evidencias_publicas(PDO $db, int $cuentaId, ?int $proyectoId): array {
    $p = prefijo();
    $q = $db->prepare("SELECT * FROM {$p}_evidencias WHERE cuenta_id = ? AND " . ($proyectoId === null ? 'proyecto_id IS NULL' : 'proyecto_id = ?') . ' ORDER BY id DESC LIMIT 300');
    $q->execute($proyectoId === null ? [$cuentaId] : [$cuentaId, $proyectoId]);
    return array_map('evidencia_publica', $q->fetchAll());
}

function evidencia_publica(array $e): array {
    $retirada = $e['estado'] === 'retirada';
    return [
        'uid' => $e['uid'], 'tipo' => $e['tipo'], 'tipo_nombre' => TIPOS_EVIDENCIA[$e['tipo']] ?? $e['tipo'],
        'titulo' => $e['titulo'], 'descripcion' => $e['descripcion'],
        'gasto_centavos' => $e['gasto_centavos'] !== null ? (int)$e['gasto_centavos'] : null, 'fecha_gasto' => $e['fecha_gasto'],
        'archivo' => !$retirada && $e['archivo'] ? '/api/archivo.php?e=' . $e['uid'] : null,
        'es_pdf' => $e['mime'] === 'application/pdf', 'sha256' => $e['sha256'],
        'url' => !$retirada ? $e['url'] : null,
        'estado' => $e['estado'], 'motivo' => $e['motivo'],
        'retirada_en' => $e['retirada_en'] ? str_replace(' ', 'T', $e['retirada_en']) . 'Z' : null,
        'creado_en' => str_replace(' ', 'T', $e['creado_en']) . 'Z',
    ];
}

function declaraciones_publicas(PDO $db, int $cuentaId, ?int $proyectoId): array {
    $p = prefijo();
    $q = $db->prepare("SELECT * FROM {$p}_declaraciones WHERE cuenta_id = ? AND " . ($proyectoId === null ? 'proyecto_id IS NULL' : 'proyecto_id = ?') . ' ORDER BY id DESC');
    $q->execute($proyectoId === null ? [$cuentaId] : [$cuentaId, $proyectoId]);
    return array_map(static function (array $d): array {
        return ['nombre' => $d['nombre'], 'cargo' => $d['cargo'], 'version' => $d['version_texto'],
                'recibido_centavos' => (int)$d['recibido_centavos'], 'ejercido_centavos' => (int)$d['ejercido_centavos'],
                'comentario' => $d['comentario'], 'evidencias_n' => (int)$d['evidencias_n'], 'evidencias_sha256' => $d['evidencias_sha256'],
                'creado_en' => str_replace(' ', 'T', $d['creado_en']) . 'Z'];
    }, $q->fetchAll());
}

/** ¿Recibe donativos este proyecto hoy? */
function proyecto_abierto(array $pr): bool {
    return $pr['estado'] === 'activo' && ($pr['cierra_en'] === null || $pr['cierra_en'] >= hoy_mexico());
}

/** Lo que ve el público de un proyecto. Con $detalle trae evidencias y declaraciones. */
function proyecto_publico(PDO $db, array $fund, array $pr, bool $detalle = false): array {
    $p = prefijo();
    [$recibido, $n] = recibido($db, (int)$pr['cuenta_id'], (int)$pr['id']);
    $q = $db->prepare("SELECT COUNT(*) AS n, COALESCE(SUM(gasto_centavos), 0) AS gasto FROM {$p}_evidencias WHERE cuenta_id = ? AND proyecto_id = ? AND estado = 'publica'");
    $q->execute([(int)$pr['cuenta_id'], (int)$pr['id']]);
    $ev = $q->fetch();
    $q = $db->prepare("SELECT COUNT(*) FROM {$p}_declaraciones WHERE cuenta_id = ? AND proyecto_id = ?");
    $q->execute([(int)$pr['cuenta_id'], (int)$pr['id']]);
    $decl = (int)$q->fetchColumn();
    $abierto = proyecto_abierto($pr);
    $r = [
        'slug' => $pr['slug'], 'titulo' => $pr['titulo'], 'descripcion' => $pr['descripcion'],
        'meta_centavos' => (int)$pr['meta_centavos'], 'recibido_centavos' => $recibido, 'donativos' => $n,
        'avance' => (int)min(100, floor($recibido * 100 / max(1, (int)$pr['meta_centavos']))),
        'cierra_en' => $pr['cierra_en'], 'estado' => $abierto ? 'activo' : ($pr['estado'] === 'oculto' ? 'oculto' : 'cerrado'),
        'puede_donar' => $abierto && fundacion_puede_donar($db, $fund),
        'evidencias_n' => (int)$ev['n'], 'gasto_comprobado_centavos' => (int)$ev['gasto'], 'declaraciones_n' => $decl,
        'rendicion_pendiente' => !$abierto && $recibido > 0 && $decl === 0,
        'creado_en' => str_replace(' ', 'T', $pr['creado_en']) . 'Z',
        'campana' => null,
        'portada' => portada_url((string)$fund['slug'], (string)$pr['slug'], $pr['portada'] ?? null),
    ];
    if (!empty($pr['campana_id'])) {
        $q = $db->prepare("SELECT slug, titulo, tipo FROM {$p}_campanas WHERE id = ? AND estado <> 'oculta'");
        $q->execute([(int)$pr['campana_id']]);
        if ($c = $q->fetch()) $r['campana'] = ['slug' => $c['slug'], 'titulo' => $c['titulo'], 'tipo' => $c['tipo']];
    }
    if ($detalle) {
        $r['evidencias'] = evidencias_publicas($db, (int)$pr['cuenta_id'], (int)$pr['id']);
        $r['declaraciones'] = declaraciones_publicas($db, (int)$pr['cuenta_id'], (int)$pr['id']);
        $r['declaracion_texto'] = declaracion_texto($fund['razon_social'], $pr['titulo']);
        $r['declaracion_textos'] = declaracion_textos($fund['razon_social'], $pr['titulo']);
    }
    return $r;
}

/** Proyectos de una fundación que se ven en público (sin los ocultos), los activos primero. */
function proyectos_publicos(PDO $db, array $fund): array {
    $q = $db->prepare('SELECT * FROM ' . prefijo() . "_proyectos WHERE cuenta_id = ? AND estado <> 'oculto' ORDER BY estado = 'activo' DESC, id DESC LIMIT 100");
    $q->execute([(int)$fund['cuenta_id']]);
    return array_map(static fn(array $pr): array => proyecto_publico($db, $fund, $pr), $q->fetchAll());
}

/** Proyecto cerrado hace más de RENDICION_DIAS, con donativos y sin declaración: no deja abrir otro. */
function rendicion_atrasada(PDO $db, int $cuentaId): ?string {
    $p = prefijo();
    $q = $db->prepare("SELECT pr.titulo FROM {$p}_proyectos pr
                        WHERE pr.cuenta_id = ? AND pr.estado = 'cerrado' AND pr.cerrado_en < UTC_TIMESTAMP() - INTERVAL " . RENDICION_DIAS . " DAY
                          AND NOT EXISTS (SELECT 1 FROM {$p}_declaraciones d WHERE d.cuenta_id = pr.cuenta_id AND d.proyecto_id = pr.id)
                          AND EXISTS (SELECT 1 FROM {$p}_cobros c JOIN {$p}_pagos pg ON pg.cobro_id = c.id WHERE c.proyecto_id = pr.id AND c.proposito = 'donativo')
                        LIMIT 1");
    $q->execute([$cuentaId]);
    $t = $q->fetchColumn();
    return $t === false ? null : (string)$t;
}

/** Cron diario: cierra los proyectos cuya fecha ya pasó. */
function proyectos_cerrar_vencidos(PDO $db): int {
    $q = $db->prepare('UPDATE ' . prefijo() . "_proyectos SET estado = 'cerrado', cerrado_en = UTC_TIMESTAMP() WHERE estado = 'activo' AND cierra_en IS NOT NULL AND cierra_en < ?");
    $q->execute([hoy_mexico()]);
    return $q->rowCount();
}

/**
 * Guarda el archivo de una evidencia. Fotos (JPEG, PNG, WebP): se vuelven a codificar sin
 * metadatos y a lo más FOTO_LADO_MAX por lado. PDF: se guarda tal cual. Devuelve
 * [nombre, mime, bytes, sha256] o contesta 400/413.
 */
function evidencia_guardar_archivo(int $cuentaId, string $datos): array {
    $largo = strlen($datos);
    if ($largo === 0) responder_error('Falta el archivo.', 400);
    if ($largo > ARCHIVO_MAX_BYTES) responder_error('El archivo pesa más de 10 MB.', 413);
    $p = prefijo();
    $db = base_datos();
    $q = $db->prepare("SELECT COALESCE(SUM(bytes), 0) FROM {$p}_evidencias WHERE cuenta_id = ?");
    $q->execute([$cuentaId]);
    if ((int)$q->fetchColumn() + $largo > CUENTA_ARCHIVOS_MAX) responder_error('Ya usaste el espacio para archivos de tu fundación (500 MB). Escríbenos.', 413);

    $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($datos) ?: '';
    if ($mime === 'application/pdf') {
        if (strncmp($datos, '%PDF-', 5) !== 0) responder_error('El PDF no es válido.', 400);
        $salida = $datos;
        $ext = 'pdf';
    } elseif (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        $info = @getimagesizefromstring($datos);
        if (!$info || $info[0] < 1 || $info[1] < 1) responder_error('La imagen no es válida.', 400);
        if ($info[0] * $info[1] > FOTO_PIXELES_MAX) responder_error('La foto es demasiado grande; tómala con menos resolución.', 413);
        $img = @imagecreatefromstring($datos);
        if (!$img) responder_error('La imagen no es válida.', 400);
        $w = imagesx($img); $h = imagesy($img);
        $f = min(1, FOTO_LADO_MAX / max($w, $h));
        if ($f < 1) {
            $nueva = imagescale($img, (int)round($w * $f), (int)round($h * $f), IMG_BICUBIC);
            imagedestroy($img);
            $img = $nueva;
        }
        ob_start();
        if ($mime === 'image/png') { imagepng($img, null, 6); $ext = 'png'; $mime = 'image/png'; }
        else { imagejpeg($img, null, 82); $ext = 'jpg'; $mime = 'image/jpeg'; }
        $salida = (string)ob_get_clean();
        imagedestroy($img);
    } else {
        responder_error('Sube una foto (JPG, PNG o WebP) o un PDF.', 400);
    }
    $dir = archivos_dir() . '/' . $cuentaId;
    if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) { error_log('evidencia: no pude crear ' . $dir); responder_error('No se pudo guardar. Intenta más tarde.', 500); }
    $nombre = bin2hex(random_bytes(16)) . '.' . $ext;
    if (file_put_contents($dir . '/' . $nombre, $salida, LOCK_EX) !== strlen($salida)) { error_log('evidencia: no pude escribir'); responder_error('No se pudo guardar. Intenta más tarde.', 500); }
    return [$nombre, $mime, strlen($salida), hash('sha256', $salida)];
}

// ---------- Portadas (foto de la fundación y de cada proyecto) ----------

const PORTADA_LADO_MAX = 1600;   // px; la web la achica antes de subirla (nginx: 256 KB)

/** Guarda una foto de portada sin metadatos (se vuelve a codificar como JPG). Devuelve el nombre. */
function portada_guardar(int $cuentaId, string $datos): string {
    if ($datos === '') responder_error('Falta la foto.', 400);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($datos) ?: '';
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) responder_error('Sube una foto JPG, PNG o WebP.', 400);
    $info = @getimagesizefromstring($datos);
    if (!$info || $info[0] < 200 || $info[1] < 120) responder_error('La foto es muy chica; usa una de al menos 800 px de ancho.', 400);
    if ($info[0] * $info[1] > FOTO_PIXELES_MAX) responder_error('La foto es demasiado grande.', 413);
    $img = @imagecreatefromstring($datos);
    if (!$img) responder_error('La foto no es válida.', 400);
    $w = imagesx($img); $h = imagesy($img);
    $f = min(1, PORTADA_LADO_MAX / max($w, $h));
    if ($f < 1) { $n = imagescale($img, (int)round($w * $f), (int)round($h * $f), IMG_BICUBIC); imagedestroy($img); $img = $n; }
    ob_start(); imagejpeg($img, null, 82); $salida = (string)ob_get_clean(); imagedestroy($img);
    $dir = archivos_dir() . '/' . $cuentaId;
    if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) { error_log('portada: no pude crear ' . $dir); responder_error('No se pudo guardar. Intenta más tarde.', 500); }
    $nombre = 'p' . bin2hex(random_bytes(15)) . '.jpg';
    if (file_put_contents($dir . '/' . $nombre, $salida, LOCK_EX) !== strlen($salida)) { error_log('portada: no pude escribir'); responder_error('No se pudo guardar. Intenta más tarde.', 500); }
    return $nombre;
}

/** Borra del disco una portada reemplazada (sólo nombres de portada; nunca una evidencia). */
function portada_borrar(int $cuentaId, ?string $nombre): void {
    if ($nombre !== null && preg_match('/^p[0-9a-f]{30}\.jpg$/', $nombre) === 1) @unlink(archivos_dir() . '/' . $cuentaId . '/' . $nombre);
}

/** URL pública de la portada (cambia cuando cambia la foto) o null. */
function portada_url(string $fundSlug, ?string $proySlug, ?string $nombre): ?string {
    if ($nombre === null || $nombre === '') return null;
    return '/api/portada.php?f=' . rawurlencode($fundSlug) . ($proySlug !== null ? '&p=' . rawurlencode($proySlug) : '') . '&v=' . substr($nombre, 1, 8);
}

/** Proyectos activos de todas las fundaciones publicadas, para la portada («proyectos con meta»). */
function proyectos_destacados(PDO $db, int $max = 12): array {
    $p = prefijo();
    $ejemplos = '';   // las ficticias se enseñan marcadas en todo modo
    $q = $db->query("SELECT pr.*, f.slug AS f_slug FROM {$p}_proyectos pr JOIN {$p}_fundaciones f ON f.cuenta_id = pr.cuenta_id
                      WHERE pr.estado = 'activo' AND (pr.cierra_en IS NULL OR pr.cierra_en >= UTC_DATE()) AND f.estado = 'aprobada'{$ejemplos}
                      ORDER BY pr.id DESC LIMIT " . (int)$max);
    $r = [];
    foreach ($q->fetchAll() as $pr) {
        $f = fundacion_por_slug($db, (string)$pr['f_slug']);
        if (!$f) continue;
        $r[] = proyecto_publico($db, $f, $pr) + ['fundacion' => ['slug' => $f['slug'], 'nombre' => $f['nombre'], 'ciudad' => $f['ciudad'],
                                                                 'estado_mx' => $f['estado_mx'], 'ejemplo' => (int)$f['ejemplo'] === 1, 'causa' => $f['causa']]];
    }
    // Primero los que van más cerca de su meta sin haberla alcanzado: es donde un donativo empuja más.
    usort($r, static fn($a, $b) => ($a['avance'] >= 100) <=> ($b['avance'] >= 100) ?: $b['avance'] <=> $a['avance']);
    return $r;
}
