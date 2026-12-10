<?php
declare(strict_types=1);
/*
 * Sincronía idempotente (MOTOR.md §3, docs/SINCRONIA.md).
 * Cada tabla que viaja se registra en TABLAS_SYNC con cómo resuelve conflictos:
 *   'ultimo'  → gana el cambio más reciente por reloj del servidor (lo que pierde va a bitácora)
 *   'suma'    → la fila es un movimiento: se inserta una vez y el saldo se calcula sumando
 * Las columnas permitidas se declaran: nada que mande el teléfono entra si no está en la lista.
 *
 * Las mismas tablas, con el mismo nombre, están en TABLAS_SYNC de app/BaseLocal.kt y cada una
 * tiene su migración (lanzar.py compara los dos lados). Al agregar una: migración nueva, renglón
 * aquí, renglón en la app y renglón en docs/SINCRONIA.md, en el mismo commit.
 *
 * Horas: todo en UTC. La conexión debe venir de base_datos() (servidor/base.php), que pone la
 * sesión de la base en UTC; el teléfono manda `hecho_en` en ISO con Z.
 */

require_once __DIR__ . '/permisos.php';   // responder_error()

const TABLAS_SYNC = [
    'clientes' => ['modo' => 'ultimo', 'columnas' => ['nombre', 'telefono', 'borrado']],   // migración 003
    // 'movimientos' => ['modo' => 'suma', 'columnas' => ['producto_uid', 'cantidad', 'motivo']],
];
const SYNC_MAX_FILAS = 800;

/** Aplica una tanda. Devuelve los uid aceptados (también los que ya estaban: idempotente). */
function sync_subir(PDO $db, string $prefijo, int $cuentaId, array $filas): array {
    if (count($filas) > SYNC_MAX_FILAS) responder_error('Tanda demasiado grande.', 413);
    $aceptados = [];
    $ya = $db->prepare("SELECT 1 FROM {$prefijo}_ops_hechas WHERE cuenta_id = ? AND uid = ?");
    $marca = $db->prepare("INSERT IGNORE INTO {$prefijo}_ops_hechas (cuenta_id, uid) VALUES (?, ?)");
    foreach ($filas as $f) {
        $tabla = (string)($f['tabla'] ?? '');
        $uid = (string)($f['uid'] ?? '');
        $op = (string)($f['op'] ?? '');   // uid de la operación (distinto del uid de la fila en 'ultimo')
        if (!isset(TABLAS_SYNC[$tabla]) || preg_match('/^[0-9a-f-]{36}$/', $uid) !== 1 || preg_match('/^[0-9a-f-]{36}$/', $op) !== 1) continue;
        $ya->execute([$cuentaId, $op]);
        if ($ya->fetchColumn()) { $aceptados[] = $op; continue; }   // llegó dos veces: misma respuesta
        $def = TABLAS_SYNC[$tabla];
        $datos = array_intersect_key((array)($f['datos'] ?? []), array_flip($def['columnas']));
        $db->beginTransaction();
        try {
            if ($def['modo'] === 'suma') sync_insertar($db, "{$prefijo}_{$tabla}", $cuentaId, $uid, $datos);
            else sync_ultimo($db, $prefijo, "{$prefijo}_{$tabla}", $cuentaId, $uid, $datos, (string)($f['hecho_en'] ?? ''));
            $marca->execute([$cuentaId, $op]);
            $db->commit();
            $aceptados[] = $op;
        } catch (Throwable $e) {
            $db->rollBack();
            error_log("sync_subir $tabla: " . $e->getMessage());   // sin datos del cliente
        }
    }
    return $aceptados;
}

function sync_insertar(PDO $db, string $tabla, int $cuentaId, string $uid, array $datos): void {
    $cols = array_keys($datos);
    $sql = "INSERT IGNORE INTO `$tabla` (cuenta_id, uid" . ($cols ? ', `' . implode('`, `', $cols) . '`' : '') . ')'
         . ' VALUES (?, ?' . str_repeat(', ?', count($cols)) . ')';
    $db->prepare($sql)->execute(array_merge([$cuentaId, $uid], array_values($datos)));
}

function sync_ultimo(PDO $db, string $prefijo, string $tabla, int $cuentaId, string $uid, array $datos, string $hechoEn): void {
    $q = $db->prepare("SELECT actualizado_en FROM `$tabla` WHERE cuenta_id = ? AND uid = ? FOR UPDATE");
    $q->execute([$cuentaId, $uid]);
    $actual = $q->fetchColumn();
    if ($actual === false) { sync_insertar($db, $tabla, $cuentaId, $uid, $datos); return; }
    $hecho = sync_hora($hechoEn);
    if ($hecho !== '' && strcmp($hecho, (string)$actual) < 0) {
        // Pierde: no se aplica, pero queda en bitácora para que el dueño lo revise. Nada se pierde en silencio.
        $db->prepare("INSERT INTO {$prefijo}_bitacora (cuenta_id, accion, ctx) VALUES (?, 'sync.perdio', ?)")
           ->execute([$cuentaId, json_encode(['tabla' => $tabla, 'uid' => $uid, 'datos' => $datos], JSON_UNESCAPED_UNICODE)]);
        return;
    }
    if (!$datos) return;
    $set = implode(', ', array_map(function (string $c): string { return "`$c` = ?"; }, array_keys($datos)));
    $db->prepare("UPDATE `$tabla` SET $set WHERE cuenta_id = ? AND uid = ?")
       ->execute(array_merge(array_values($datos), [$cuentaId, $uid]));
}

/**
 * Hora del teléfono ('2026-01-31T18:05:09.123Z', UTC) en la forma de la base ('2026-01-31 18:05:09', UTC),
 * para poder compararlas como texto. '' si no viene o no es una hora.
 */
function sync_hora(string $iso): string {
    return preg_match('/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2}:\d{2})/', $iso, $m) === 1 ? $m[1] . ' ' . $m[2] : '';
}

/**
 * Filas cambiadas desde una marca (actualizado_en del servidor), por tabla, en páginas de 200.
 * Se usa >= (no >): varias filas pueden compartir el mismo segundo del corte; el teléfono
 * descarta por uid lo que ya tiene. Nueva marca = el actualizado_en mayor recibido.
 */
function sync_bajar(PDO $db, string $prefijo, int $cuentaId, string $desde): array {
    $res = [];
    foreach (TABLAS_SYNC as $tabla => $def) {
        $cols = '`' . implode('`, `', $def['columnas']) . '`';
        $q = $db->prepare("SELECT uid, $cols, actualizado_en FROM `{$prefijo}_{$tabla}` WHERE cuenta_id = ? AND actualizado_en >= ? ORDER BY actualizado_en LIMIT 200");
        $q->execute([$cuentaId, $desde]);
        $res[$tabla] = $q->fetchAll(PDO::FETCH_ASSOC);
    }
    return $res;
}
