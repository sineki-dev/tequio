<?php
declare(strict_types=1);
/*
 * Roles y permisos (MOTOR.md §5). El servidor autoriza; la app sólo esconde.
 * LISTA BLANCA: para quien no es el dueño, toda ruta está negada salvo que esté en
 * EQUIPO_PUEDE o la sume su rol (fijo: ROL_RUTAS; propio: sus casillas → PERMISO_RUTAS).
 *
 * La app tiene el espejo: PERMISO_PANTALLAS con LAS MISMAS claves que PERMISO_RUTAS.
 * Cambiar una clave aquí sin cambiarla en la app es un defecto (lanzar.py lo marca si ve ambos).
 *
 * Las rutas sin token no pasan por api_autorizar: se declaran con ruta_publica() (abajo), que
 * les pone límite de intentos por IP.
 */

/** Lo que todo el equipo puede pedir (además de lo de su rol). */
const EQUIPO_PUEDE = ['yo', 'inicio', 'estado', 'sync_subir', 'sync_bajar', 'fallo', 'ayuda', 'salir'];

/** Sólo el dueño, aunque una casilla dijera otra cosa. */
/** banco_registrar: la CLABE es a donde llega el dinero. simular_pago: sólo existe en modo simulado. */
/** fundacion_editar: datos legales de la fundación. cuota_pagar: lo que se le paga a Codi. */
const SOLO_DUENO = ['plan', 'suscripcion', 'cambiar_segmento', 'borrar_cuenta', 'banco_registrar', 'simular_pago', 'fundacion_editar', 'cuota_pagar', 'admin_fundaciones', 'declarar'];

/** Roles fijos de fábrica: nombre visible y rutas que suman. */
const ROLES_FIJOS = [
    'gerente'   => ['Gerente', 'Todo el negocio y también invitar; plan y suscripción siguen siendo del dueño'],
    'encargado' => ['Encargado', 'Todo el negocio menos el equipo'],
    'cajero'    => ['Cajero', 'Cobrar, caja y clientes'],
    'ayudante'  => ['Ayudante', 'Lo del día, sin números'],
];
const ROL_RUTAS = [
    'gerente'   => ['equipo', 'equipo_invitar', 'equipo_quitar', 'rol_guardar', 'rol_borrar', 'reportes', 'catalogo_editar', 'cobro_crear', 'cobros', 'banco', 'fundacion', 'proyectos', 'evidencias'],
    'encargado' => ['reportes', 'catalogo_editar', 'cobro_crear', 'cobros', 'banco', 'fundacion', 'proyectos', 'evidencias'],
    'cajero'    => ['cobro_crear', 'cobros'],
    'ayudante'  => [],
];

/** Casillas de un rol propio → rutas. La app tiene PERMISO_PANTALLAS con estas mismas claves. */
const PERMISO_RUTAS = [
    'catalogo' => ['catalogo_editar'],
    'reportes' => ['reportes'],
    'equipo'   => ['equipo', 'equipo_invitar', 'equipo_quitar'],
    'dinero'   => ['reportes'],   // «costos y deudas»: además esconde importes en la app
    'cobrar'   => ['cobro_crear', 'cobros'],
    'banco'    => ['banco'],      // ver las CLABE; registrarlas es sólo del dueño
];

/** ¿Puede este rol pedir esta ruta? $permisosPropios = casillas guardadas del rol propio ('p<id>'). */
function puede_ruta(string $rol, string $ruta, array $permisosPropios = []): bool {
    if ($rol === '' || $rol === 'dueno') return true;
    if (in_array($ruta, SOLO_DUENO, true)) return false;
    if (in_array($ruta, EQUIPO_PUEDE, true)) return true;
    if (isset(ROL_RUTAS[$rol])) return in_array($ruta, ROL_RUTAS[$rol], true);
    if (preg_match('/^p\d+$/', $rol) === 1) {
        foreach ($permisosPropios as $clave) {
            if (in_array($ruta, PERMISO_RUTAS[$clave] ?? [], true)) return true;
        }
    }
    return false;   // por omisión, NO
}

/** Casillas guardadas de un rol propio (filtradas a claves conocidas). */
function permisos_rol_propio(PDO $db, string $prefijo, int $cuentaId, string $rol): array {
    if (preg_match('/^p(\d+)$/', $rol, $m) !== 1) return [];
    $q = $db->prepare("SELECT permisos FROM {$prefijo}_roles WHERE id = ? AND cuenta_id = ?");
    $q->execute([(int)$m[1], $cuentaId]);
    $lista = json_decode((string)$q->fetchColumn(), true);
    return is_array($lista) ? array_values(array_intersect($lista, array_keys(PERMISO_RUTAS))) : [];
}

/**
 * Llamar al principio de cada ruta, antes de leer nada:
 *   api_autorizar($db, $prefijo, $sesion, $ruta);
 * Contesta 423 si ya no pertenece a la cuenta y 403 si su rol no puede.
 */
function api_autorizar(PDO $db, string $prefijo, array $sesion, string $ruta): void {
    if (($sesion['miembro_activo'] ?? true) === false) responder_error('Ya no eres parte de este equipo.', 423);
    $rol = (string)($sesion['rol'] ?? '');
    $propios = permisos_rol_propio($db, $prefijo, (int)$sesion['cuenta_id'], $rol);
    if (!puede_ruta($rol, $ruta, $propios)) responder_error('Eso lo hace el dueño del negocio.', 403);
}

/**
 * Rutas sin token (`fallo`, `login`, `registro`, `recuperar`): llamar al principio, antes de leer nada:
 *   ruta_publica($db, $prefijo, 'login', 10, 900);     // 10 intentos cada 15 minutos por IP
 * Toda ruta o autoriza (api_autorizar) o se declara pública con su límite de intentos: no hay
 * tercera opción (revisar.py marca crítica la ruta que no llame a ninguna de las dos).
 * Contesta 429 al pasarse. La IP no se guarda: sólo su huella con la sal de la configuración privada.
 * Detrás de un proxy, la IP real la pone el servidor web; nunca se cree una cabecera que mande el cliente.
 */
function ruta_publica(PDO $db, string $prefijo, string $ruta, int $maximo, int $segundos, string $sal = ''): void {
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $clave = $ruta . ':' . substr(hash_hmac('sha256', $ip, $sal !== '' ? $sal : $prefijo), 0, 32);
    $ventana = intdiv(time(), max(1, $segundos));
    $db->prepare("INSERT INTO {$prefijo}_limites (clave, ventana, cuenta) VALUES (?, ?, 1)
                  ON DUPLICATE KEY UPDATE cuenta = cuenta + 1")->execute([$clave, $ventana]);
    $q = $db->prepare("SELECT cuenta FROM {$prefijo}_limites WHERE clave = ? AND ventana = ?");
    $q->execute([$clave, $ventana]);
    if ((int)$q->fetchColumn() > $maximo) responder_error('Demasiados intentos. Espera un momento y vuelve a probar.', 429);
}

function responder_error(string $mensaje, int $codigo): void {
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => $mensaje], JSON_UNESCAPED_UNICODE);
    exit;
}
