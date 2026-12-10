<?php
declare(strict_types=1);
/*
 * Capas 1, 2, 5 y 6 de actualización (MOTOR.md §4). La app pide `estado` al abrir y cada 15 min
 * y recibe: versión mínima y recomendada, módulos de su cuenta, novedades y plazos de avisos.
 *
 * Receta: código nuevo apagado → versionCode arriba → publicar → APP_VERSION_RECOMENDADA al nuevo
 * versionCode y su novedad con `modulo` → piloto (modulos_cuenta) → segmento (MODULOS_SEGMENTO).
 */

/** Freno de emergencia: sólo error grave (pierde datos, cobra mal). La app lo revisa al volver, nunca a media operación. */
const APP_VERSION_MINIMA = 0;
/** La app baja la nueva en segundo plano si está debajo de ésta (o la tienda lleva días sin actualizarla). */
const APP_VERSION_RECOMENDADA = 4;
/** Liga para quien no instaló desde la tienda (vacío = no hay). */
const APP_APK_URL = '';   // la app se instala desde DeviceBridge (canal privado), no hay descarga pública

/** Lo que tiene toda cuenta. */
const MODULOS_TODOS = ['cobros', 'banco', 'clientes', 'fundacion', 'proyectos'];

/** Capa 1: extras por segmento (además de los de su pack). */
const MODULOS_SEGMENTO = [
    // 'ejemplo' => ['inventario'],
];

/** Capa 6: novedades. Sólo se muestran a quien tiene `modulo` ('' = a todos). Una vez por versión. */
const APP_NOVEDADES = [
    // ['version' => 2, 'modulo' => 'inventario', 'titulo' => 'Inventario', 'texto' => 'Ya puedes…'],
];

/** Plazos de avisos de teléfono callado (horas). Viajan como ajuste: cambian sin versión nueva. */
const AVISOS_PLAZOS = [
    'respaldo_aviso' => 24, 'respaldo_banda' => 72, 'respaldo_alerta' => 168,
    'mejoras_aviso' => 336, 'mejoras_banda' => 720,
];

/** Módulos que ve una cuenta: todos + pack + segmento ± excepciones de la cuenta. */
function modulos_de_cuenta(PDO $db, string $prefijo, int $cuentaId, string $segmento, array $delPack): array {
    $mods = array_fill_keys(array_merge(MODULOS_TODOS, $delPack, MODULOS_SEGMENTO[$segmento] ?? []), true);
    $q = $db->prepare("SELECT modulo, encendido FROM {$prefijo}_modulos_cuenta WHERE cuenta_id = ?");
    $q->execute([$cuentaId]);
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $f) {
        if ((int)$f['encendido'] === 1) $mods[$f['modulo']] = true; else unset($mods[$f['modulo']]);
    }
    return array_keys($mods);
}

/** Respuesta de `estado` (la app ignora los campos que no conoce y los módulos que no conoce). */
function estado_app(PDO $db, string $prefijo, int $cuentaId, string $segmento, array $delPack, int $versionApp): array {
    $mods = modulos_de_cuenta($db, $prefijo, $cuentaId, $segmento, $delPack);
    $novedades = array_values(array_filter(APP_NOVEDADES, function (array $n) use ($mods, $versionApp): bool {
        return $n['version'] <= $versionApp && ($n['modulo'] === '' || in_array($n['modulo'], $mods, true));
    }));
    return [
        'minima' => APP_VERSION_MINIMA,
        'recomendada' => APP_VERSION_RECOMENDADA,
        'apk' => APP_APK_URL,
        'modulos' => $mods,
        'novedades' => $novedades,
        'avisos' => AVISOS_PLAZOS,
    ];
}
