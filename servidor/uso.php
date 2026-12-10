<?php
declare(strict_types=1);
/*
 * Seguimiento de uso y estímulos (MOTOR.md §11, docs/USO.md). Tablas: migraciones/004_uso.sql.
 *
 * Qué se guarda: cuándo, desde dónde y qué PARTE de la app se usó, y cuántas veces. Nunca el
 * contenido (textos, montos, nombres, contacto, lugar), ni la dirección con identificadores.
 *
 * Candado legal: nada de esto corre mientras la configuración privada no traiga la fecha del
 * aviso de privacidad que ya lo nombra:
 *   "uso_aviso_desde": "AAAA-MM-DD"         vacío o ausente = no se mide nada
 *   "estimulos_aviso_desde": "AAAA-MM-DD"   vacío o ausente = no sale ningún estímulo
 * Y sólo cuenta quien aceptó ese aviso (o uno posterior) y no se negó después.
 *
 * Reglas:
 * - Medir nunca tumba ni frena la petición: todo va en try/catch y, si se puede, ya mandada la respuesta.
 * - Lo que corre solo (sincronía, avisos en segundo plano, revisión de versión) NO se apunta.
 * - Un intento que falló no cuenta como «guardó».
 * - Negarse vale hacia atrás: uso_olvidar() borra lo ya guardado. También al borrar la cuenta.
 * - Una función nueva agrega su renglón a USO_FUNCIONES en el mismo commit.
 */

require_once __DIR__ . '/base.php';

/** Lo que cuenta como «la usa»: tantos registros, el último dentro de tantos días. */
const USO_USA_DESDE = 3;
const USO_RECIENTE_DIAS = 30;

/** Topes de los estímulos por persona. Son compromisos del aviso de privacidad: si cambian aquí, cambian allá. */
const ESTIMULOS_CADA_DIAS = 3;
const ESTIMULOS_POR_SEMANA = 2;
const ESTIMULOS_POR_MES = 6;
const ESTIMULOS_CANSANCIO = 3;      // tantos seguidos sin tocarlos ni lograrlos y descansa un mes
const ESTIMULOS_HORA_DESDE = 10;    // hora local de la persona
const ESTIMULOS_HORA_HASTA = 18;

/**
 * Catálogo de funciones que se siguen: clave => [tabla sin prefijo, parte de la app, ¿se configura una vez?].
 * La tabla debe llevar cuenta_id y creado_en. Lo que se configura una vez cuenta como «la usa» con tenerlo.
 */
const USO_FUNCIONES = [
    'clientes' => ['clientes', 'clientes', false],
    'cobros'   => ['cobros', 'cobros', false],
    'banco'    => ['cuentas_banco', 'banco', true],
    'fundacion' => ['fundaciones', 'fundacion', true],
    'proyectos' => ['proyectos', 'proyectos', false],
    'evidencias' => ['evidencias', 'proyectos', false],
];

/** Fecha del aviso que abre el candado ('uso' o 'estimulos'); cadena vacía = cerrado. */
function uso_candado(string $que = 'uso'): string {
    $v = (string)(config_privada()[$que . '_aviso_desde'] ?? '');
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
}

/** ¿Se puede medir a esta persona (o mandarle estímulos)? Candado abierto, aviso aceptado y sin negativa posterior. */
function uso_permitido(PDO $db, int $usuarioId, string $que = 'uso'): bool {
    static $memo = [];
    $k = "$usuarioId:$que";
    if (isset($memo[$k])) return $memo[$k];
    $desde = uso_candado($que);
    if ($desde === '' || ($que === 'estimulos' && !uso_permitido($db, $usuarioId, 'uso'))) return $memo[$k] = false;
    $prefijo = prefijo();
    $ultimo = function (string $documento) use ($db, $prefijo, $usuarioId): ?array {
        $q = $db->prepare("SELECT version, acepta FROM {$prefijo}_consentimientos WHERE usuario_id = ? AND documento = ? ORDER BY id DESC LIMIT 1");
        $q->execute([$usuarioId, $documento]);
        return $q->fetch() ?: null;
    };
    $aviso = $ultimo('aviso');
    if (!$aviso || !(int)$aviso['acepta'] || (string)$aviso['version'] < $desde) return $memo[$k] = false;
    $propio = $ultimo($que);
    return $memo[$k] = !($propio && !(int)$propio['acepta']);
}

/** Guarda la decisión de la persona. Negarse al uso borra además lo ya guardado. */
function uso_decidir(PDO $db, int $usuarioId, string $documento, string $version, bool $acepta, string $canal = 'app'): void {
    $prefijo = prefijo();
    $db->prepare("INSERT INTO {$prefijo}_consentimientos (usuario_id, documento, version, acepta, canal) VALUES (?, ?, ?, ?, ?)")
       ->execute([$usuarioId, $documento, $version, $acepta ? 1 : 0, substr($canal, 0, 10)]);
    if ($documento === 'uso' && !$acepta) uso_olvidar($db, $usuarioId);
}

/**
 * Apunta que la persona usó una parte. Llamar desde cada ruta que atiende a una pantalla, después de autorizar:
 *   uso_apuntar($db, $sesion, 'clientes', $guardoAlgo);
 * $sesion trae usuario_id, cuenta_id, rol y (si se sabe) canal, plan y version_app. Nunca lanza.
 */
function uso_apuntar(PDO $db, array $sesion, string $parte, bool $guardo = false): void {
    try {
        $u = (int)($sesion['usuario_id'] ?? 0);
        if ($u <= 0 || !uso_permitido($db, $u)) return;
        $prefijo = prefijo();
        $db->prepare("INSERT INTO {$prefijo}_uso_diario (fecha, usuario_id, canal, parte, cuenta_id, rol, plan, version_app, veces, guardados)
                      VALUES (UTC_DATE(), ?, ?, ?, ?, ?, ?, ?, 1, ?)
                      ON DUPLICATE KEY UPDATE veces = veces + 1, guardados = guardados + VALUES(guardados),
                        cuenta_id = VALUES(cuenta_id), rol = VALUES(rol), plan = VALUES(plan), version_app = COALESCE(VALUES(version_app), version_app)")
           ->execute([$u, substr((string)($sesion['canal'] ?? 'app'), 0, 10), substr($parte, 0, 30), (int)($sesion['cuenta_id'] ?? 0) ?: null,
                      substr((string)($sesion['rol'] ?? ''), 0, 20), substr((string)($sesion['plan'] ?? ''), 0, 30),
                      isset($sesion['version_app']) ? substr((string)$sesion['version_app'], 0, 24) : null, $guardo ? 1 : 0]);
    } catch (Throwable $e) {
        error_log('uso: ' . $e->getMessage());
    }
}

/** Borra el rastro de uso de una persona: al negarse, al borrar su cuenta o si lo pide. Devuelve cuánto borró por tabla. */
function uso_olvidar(PDO $db, int $usuarioId): array {
    $prefijo = prefijo();
    $r = [];
    foreach (['uso_diario', 'uso_funciones', 'estimulos_envios'] as $tabla) {
        try {
            $q = $db->prepare("DELETE FROM {$prefijo}_{$tabla} WHERE usuario_id = ?");
            $q->execute([$usuarioId]);
            $r[$tabla] = $q->rowCount();
        } catch (Throwable $e) { $r[$tabla] = null; error_log("uso: olvidar $tabla: " . $e->getMessage()); }
    }
    return $r;
}

/** Junta en uso_mensual cada mes ya cerrado que falte. Lo llama limpiar.php ANTES de podar el detalle. */
function uso_resumir_meses(PDO $db): int {
    $prefijo = prefijo();
    $meses = $db->query("SELECT DISTINCT DATE_FORMAT(fecha, '%Y-%m') FROM {$prefijo}_uso_diario
                          WHERE fecha < DATE_FORMAT(UTC_DATE(), '%Y-%m-01')
                            AND DATE_FORMAT(fecha, '%Y-%m') NOT IN (SELECT periodo FROM {$prefijo}_uso_mensual)")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($meses as $m) {
        $db->prepare("INSERT IGNORE INTO {$prefijo}_uso_mensual (periodo, parte, canal, plan, personas, cuentas, dias, veces, guardados)
                      SELECT ?, parte, canal, plan, COUNT(DISTINCT usuario_id), COUNT(DISTINCT cuenta_id), COUNT(*), SUM(veces), SUM(guardados)
                        FROM {$prefijo}_uso_diario WHERE fecha BETWEEN ? AND LAST_DAY(?) GROUP BY parte, canal, plan")
           ->execute([$m, "$m-01", "$m-01"]);
    }
    return count($meses);
}

/** nunca | vio | empezo | usa | dejo, a partir de cuántos registros hay, cuándo fue el último y si abrió esa parte. */
function uso_estado(int $registros, ?string $ultima, ?string $vista, bool $unaVez, string $hoy): string {
    if ($registros <= 0) return $vista ? 'vio' : 'nunca';
    if ($unaVez) return 'usa';
    if ($ultima !== null && $ultima < gmdate('Y-m-d', strtotime("$hoy -" . USO_RECIENTE_DIAS . ' day'))) return 'dejo';
    return $registros >= USO_USA_DESDE ? 'usa' : 'empezo';
}

/**
 * Recalcula uso_funciones para todas las cuentas (una vez al día, desde limpiar.php). Sale de CONTAR lo que ya
 * existe: no lee ningún contenido. No entran las cuentas cuyo dueño no permite el uso (lo decide $cuentaEntra).
 */
function uso_calcular_funciones(PDO $db, ?callable $cuentaEntra = null): int {
    $prefijo = prefijo();
    $hoy = gmdate('Y-m-d');
    $antes = [];
    foreach ($db->query("SELECT cuenta_id, funcion, estado, desde FROM {$prefijo}_uso_funciones WHERE usuario_id = 0") as $x)
        $antes[$x['cuenta_id'] . ':' . $x['funcion']] = [$x['estado'], $x['desde']];
    $cuentas = $db->query("SELECT id FROM {$prefijo}_cuentas")->fetchAll(PDO::FETCH_COLUMN);
    $filas = [];
    foreach (USO_FUNCIONES as $clave => [$tabla, $parte, $unaVez]) {
        $n = $db->query("SELECT cuenta_id, COUNT(*) n, MIN(DATE(creado_en)) primera, MAX(DATE(creado_en)) ultima FROM {$prefijo}_{$tabla} GROUP BY cuenta_id")
                ->fetchAll(PDO::FETCH_UNIQUE);
        $q = $db->prepare("SELECT cuenta_id, MAX(fecha) FROM {$prefijo}_uso_diario WHERE parte = ? AND cuenta_id IS NOT NULL GROUP BY cuenta_id");
        $q->execute([$parte]);
        $vistas = $q->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($cuentas as $c) {
            if ($cuentaEntra && !$cuentaEntra((int)$c)) continue;
            $x = $n[$c] ?? ['n' => 0, 'primera' => null, 'ultima' => null];
            $estado = uso_estado((int)$x['n'], $x['ultima'], $vistas[$c] ?? null, (bool)$unaVez, $hoy);
            $previo = $antes["$c:$clave"] ?? null;
            $filas[] = [(int)$c, $clave, $estado, (int)$x['n'], $x['primera'], $x['ultima'], $vistas[$c] ?? null,
                        $previo && $previo[0] === $estado ? $previo[1] : $hoy];
        }
    }
    $db->beginTransaction();
    try {
        $db->exec("DELETE FROM {$prefijo}_uso_funciones WHERE usuario_id = 0");
        $ins = $db->prepare("INSERT INTO {$prefijo}_uso_funciones (cuenta_id, usuario_id, funcion, estado, registros, primera, ultima, vista, desde) VALUES (?, 0, ?, ?, ?, ?, ?, ?, ?)");
        foreach ($filas as $f) $ins->execute($f);
        $db->commit();
    } catch (Throwable $e) { $db->rollBack(); throw $e; }
    return count($filas);
}

/**
 * ¿Se le puede mandar un estímulo a esta persona ahora? $horaLocal = su hora (0 a 23), $diaSemana = 1 lunes … 7 domingo.
 * Revisa candado, permiso, horario, topes y cansancio. Qué estímulo le toca lo decide la app con su catálogo
 * (renglones fijos, sin montos, nombres, precios ni planes; sólo lo que su plan trae y su rol administra).
 */
function estimulo_puede(PDO $db, int $usuarioId, int $horaLocal, int $diaSemana): bool {
    if (!uso_permitido($db, $usuarioId, 'estimulos')) return false;
    if ($horaLocal < ESTIMULOS_HORA_DESDE || $horaLocal >= ESTIMULOS_HORA_HASTA || $diaSemana === 7) return false;
    $prefijo = prefijo();
    $q = $db->prepare("SELECT DATEDIFF(UTC_DATE(), DATE(creado_en)) hace, tocado_en IS NOT NULL OR logrado_en IS NOT NULL caso
                         FROM {$prefijo}_estimulos_envios WHERE usuario_id = ? AND creado_en > UTC_TIMESTAMP() - INTERVAL 31 DAY ORDER BY id DESC");
    $q->execute([$usuarioId]);
    $h = $q->fetchAll();
    if (!$h) return true;
    if ((int)$h[0]['hace'] < ESTIMULOS_CADA_DIAS) return false;
    if (count(array_filter($h, fn($e) => (int)$e['hace'] < 7)) >= ESTIMULOS_POR_SEMANA) return false;
    if (count($h) >= ESTIMULOS_POR_MES) return false;
    $ultimos = array_slice($h, 0, ESTIMULOS_CANSANCIO);
    return !(count($ultimos) === ESTIMULOS_CANSANCIO && !array_filter($ultimos, fn($e) => (int)$e['caso']));
}

/** Anota un estímulo mandado. $registros = cuántos tenía de esa función, para saber después si sirvió. */
function estimulo_anotar(PDO $db, int $usuarioId, int $cuentaId, string $clave, string $funcion, int $registros): int {
    $prefijo = prefijo();
    $db->prepare("INSERT INTO {$prefijo}_estimulos_envios (clave, funcion, usuario_id, cuenta_id, registros) VALUES (?, ?, ?, ?, ?)")
       ->execute([substr($clave, 0, 40), substr($funcion, 0, 30), $usuarioId, $cuentaId, max(0, $registros)]);
    return (int)$db->lastInsertId();
}

/** La persona lo vio, lo tocó o dijo «este no» (sólo los suyos). Un estímulo descartado no vuelve a salir. */
function estimulo_marcar(PDO $db, int $usuarioId, int $envioId, string $accion): bool {
    if (!in_array($accion, ['visto', 'toque', 'descartar'], true)) return false;
    $prefijo = prefijo();
    $q = $db->prepare("UPDATE {$prefijo}_estimulos_envios
                          SET visto_en = COALESCE(visto_en, UTC_TIMESTAMP()),
                              tocado_en = IF(? = 'toque', COALESCE(tocado_en, UTC_TIMESTAMP()), tocado_en),
                              descartado_en = IF(? = 'descartar', COALESCE(descartado_en, UTC_TIMESTAMP()), descartado_en)
                        WHERE id = ? AND usuario_id = ?");
    $q->execute([$accion, $accion, $envioId, $usuarioId]);
    return $q->rowCount() > 0;
}
