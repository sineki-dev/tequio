<?php
declare(strict_types=1);
/*
 * Arranque común del servidor: toda ruta y todo guion lo carga primero.
 *   require_once __DIR__ . '/base.php';        (desde una ruta: __DIR__ . '/../base.php')
 *   $db = base_datos();  $prefijo = prefijo();
 *
 * Reglas del motor que viven aquí:
 * - **Todo el servidor trabaja en UTC**: PHP y la sesión de la base. El teléfono manda sus horas
 *   en UTC (ISO con Z) y las comparaciones de sincronía sólo valen si los dos lados hablan igual.
 *   La hora local se pone al mostrar, nunca al guardar.
 * - Los errores van al registro, nunca a la respuesta.
 * - La configuración privada vive fuera del repo y nunca se imprime.
 *
 * Configuración privada: JSON en $APP_CONFIG o en ../privado/config.json (ver migrar.php) con
 *   {"dsn": "…", "usuario": "…", "clave": "…", "base": "…", "respaldos": "…", "sal": "texto largo al azar"}
 */

date_default_timezone_set('UTC');
ini_set('display_errors', '0');
ini_set('log_errors', '1');

/** Prefijo de las tablas de esta app. */
function prefijo(): string {
    return 'cdi';
}

/** Configuración privada (se lee una vez). Si falta, el servidor contesta 500 sin decir por qué. */
function config_privada(): array {
    static $cfg = null;
    if ($cfg === null) {
        $ruta = getenv('APP_CONFIG') ?: __DIR__ . '/../privado/config.json';
        $cfg = json_decode((string)@file_get_contents($ruta), true);
        if (!is_array($cfg) || empty($cfg['dsn'])) {
            error_log('base.php: no encuentro la configuración privada');
            http_response_code(500);
            exit;
        }
    }
    return $cfg;
}

/** Conexión a la base (una por petición), con errores como excepciones y la sesión en UTC. */
function base_datos(): PDO {
    static $db = null;
    if ($db === null) {
        $cfg = config_privada();
        $db = new PDO($cfg['dsn'], $cfg['usuario'] ?? '', $cfg['clave'] ?? '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $db->exec("SET time_zone = '+00:00'");
    }
    return $db;
}

/** Contesta JSON y termina. */
function responder(array $datos, int $codigo = 200): void {
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true] + $datos, JSON_UNESCAPED_UNICODE);
    exit;
}
