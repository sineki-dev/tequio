<?php
declare(strict_types=1);
/*
 * Ruta `banco`: GET lista las CLABE registradas (banco, titular, ••últimos 4, estado).
 * POST {"uid","alias","titular","clabe","tipo":"PERSON|BUSINESS","rfc"} registra una (ruta
 * `banco_registrar`, sólo el dueño: es a donde llega el dinero). La CLABE completa no se guarda.
 */
require_once __DIR__ . '/../codi.php';
require_once __DIR__ . '/../uso.php';

$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
[$db, $sesion] = ruta_con_sesion($post ? 'banco_registrar' : 'banco');
$p = prefijo();

if ($post) {
    $d = leer_json();
    $uid = (string)($d['uid'] ?? '');
    $clabe = preg_replace('/\D/', '', (string)($d['clabe'] ?? ''));
    $titular = texto($d, 'titular', 120);
    $alias = texto($d, 'alias', 60) ?: 'Mi cuenta';
    $tipo = ($d['tipo'] ?? '') === 'BUSINESS' ? 'BUSINESS' : 'PERSON';
    $rfc = strtoupper(preg_replace('/[^A-Za-z0-9&Ñ]/u', '', texto($d, 'rfc', 13)));
    // Una fundación sólo recibe en una cuenta de persona moral con su propio RFC (DECISIONES 10 dic 2026).
    $fund = $db->prepare("SELECT rfc FROM {$p}_fundaciones WHERE cuenta_id = ?");
    $fund->execute([$sesion['cuenta_id']]);
    $rfcFundacion = (string)$fund->fetchColumn();
    if ($rfcFundacion === '') responder_error('Primero completa los datos de tu fundación (razón social y RFC).', 409);
    $tipo = 'BUSINESS';
    $rfc = $rfcFundacion;
    if (preg_match('/^[0-9a-f-]{36}$/', $uid) !== 1) responder_error('Petición inválida.', 400);
    if (!codi_clabe_valida($clabe)) responder_error('La CLABE no es válida: son 18 dígitos y el último es de control.', 400);
    if ($titular === '') responder_error('Escribe el nombre del titular tal como aparece en el banco.', 400);
    $r = codi_registrar_banco($db, $sesion, $uid, $alias, $titular, $clabe, $tipo, $rfc);
    try { uso_apuntar($db, $sesion, 'banco', true); } catch (Throwable $e) { error_log('uso: ' . $e->getMessage()); }
    responder(['cuenta_banco' => $r]);
}

$q = $db->prepare("SELECT uid, alias, titular, banco, ultimos4, tipo, estado, principal, creado_en FROM {$p}_cuentas_banco WHERE cuenta_id = ? ORDER BY id DESC");
$q->execute([$sesion['cuenta_id']]);
responder(['cuentas' => $q->fetchAll()]);
