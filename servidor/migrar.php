<?php
declare(strict_types=1);
/*
 * Aplica las migraciones pendientes de servidor/migraciones/NNN_nombre.sql, en orden.
 * Uso (sólo por línea de órdenes):
 *   php migrar.php                 ensayo: dice qué aplicaría
 *   php migrar.php --aplicar       respalda la base y aplica lo pendiente
 *
 * Reglas del motor:
 * - Guarda cada migración aplicada con su huella (sha256) en la tabla `migraciones`.
 * - Si una migración ya aplicada cambió en disco, SE NIEGA a seguir: las migraciones no se editan.
 * - Respaldo con mysqldump antes de aplicar (ruta en la configuración privada).
 * - Cada archivo debe ser idempotente (IF NOT EXISTS); si falla a la mitad, se corrige con otra nueva.
 *
 * Configuración privada (fuera del repo): $CONFIG = ruta a un JSON con
 *   {"dsn": "mysql:host=localhost;dbname=…;charset=utf8mb4", "usuario": "…", "clave": "…",
 *    "base": "…", "respaldos": "/ruta/privada/respaldos"}
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }

$CONFIG = getenv('APP_CONFIG') ?: __DIR__ . '/../../privado/config.json';
$aplicar = in_array('--aplicar', $argv, true);

$cfg = json_decode((string)@file_get_contents($CONFIG), true);
if (!is_array($cfg) || empty($cfg['dsn'])) { fwrite(STDERR, "No encuentro la configuración privada ($CONFIG).\n"); exit(1); }

$db = new PDO($cfg['dsn'], $cfg['usuario'] ?? '', $cfg['clave'] ?? '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$db->exec("CREATE TABLE IF NOT EXISTS migraciones (
    archivo VARCHAR(120) PRIMARY KEY,
    huella CHAR(64) NOT NULL,
    aplicada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$hechas = [];
foreach ($db->query('SELECT archivo, huella FROM migraciones') as $f) $hechas[$f['archivo']] = $f['huella'];

$archivos = glob(__DIR__ . '/migraciones/[0-9][0-9][0-9]_*.sql') ?: [];
sort($archivos, SORT_STRING);

$pendientes = [];
$numeros = [];
foreach ($archivos as $ruta) {
    $nombre = basename($ruta);
    $num = substr($nombre, 0, 3);
    if (isset($numeros[$num])) { fwrite(STDERR, "Número repetido: $nombre y {$numeros[$num]}\n"); exit(1); }
    $numeros[$num] = $nombre;
    $sql = (string)file_get_contents($ruta);
    if (strpos($sql, '{{') !== false) { fwrite(STDERR, "$nombre aún tiene marcas {{…}} de la plantilla.\n"); exit(1); }
    $huella = hash('sha256', $sql);
    if (isset($hechas[$nombre])) {
        if ($hechas[$nombre] !== $huella) {
            fwrite(STDERR, "ALTO: $nombre ya se aplicó y cambió en disco. Una migración no se edita: escribe otra nueva.\n");
            exit(1);
        }
        continue;
    }
    $pendientes[] = [$nombre, $sql, $huella];
}

if (!$pendientes) { echo "Sin migraciones pendientes.\n"; exit(0); }
foreach ($pendientes as [$n]) echo ($aplicar ? 'Aplicar: ' : 'Pendiente: ') . "$n\n";
if (!$aplicar) { echo "Ensayo. Para aplicar: php migrar.php --aplicar\n"; exit(0); }

// Respaldo antes de tocar nada.
$dir = rtrim((string)($cfg['respaldos'] ?? ''), '/');
if ($dir === '' || !is_dir($dir)) { fwrite(STDERR, "Falta la carpeta de respaldos en la configuración.\n"); exit(1); }
$destino = $dir . '/' . ($cfg['base'] ?? 'base') . '-antes-' . date('Ymd-His') . '.sql.gz';
$orden = sprintf('mysqldump --single-transaction --routines %s | gzip > %s',
    escapeshellarg((string)($cfg['base'] ?? '')), escapeshellarg($destino));
exec($orden, $salida, $codigo);
if ($codigo !== 0 || !is_file($destino) || filesize($destino) < 100) { fwrite(STDERR, "El respaldo falló; no se aplica nada.\n"); exit(1); }
echo "Respaldo: $destino\n";

$guardar = $db->prepare('INSERT INTO migraciones (archivo, huella) VALUES (?, ?)');
foreach ($pendientes as [$nombre, $sql, $huella]) {
    try {
        $db->exec($sql);   // MySQL hace commit implícito en DDL: por eso cada archivo es idempotente.
        $guardar->execute([$nombre, $huella]);
        echo "Aplicada: $nombre\n";
    } catch (Throwable $e) {
        fwrite(STDERR, "Falló $nombre: " . $e->getMessage() . "\nSe detiene aquí. Respaldo en $destino\n");
        exit(1);
    }
}
echo "Listo.\n";
