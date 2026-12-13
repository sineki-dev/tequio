#!/bin/bash
# Recorrido de punta a punta contra un entorno en MODO SIMULADO (sin dinero real):
#   bash pruebas/recorrido.sh https://tequio.fulldi.com
# Crea una cuenta de prueba con correo al azar @codi.test y contraseña al azar (no se guardan).
# Sale con 1 si algo no da lo esperado.
set -uo pipefail
BASE=${1:-https://tequio.fulldi.com}
# Con Pey en producción estas pruebas generarían cobros reales: se niegan a correr.
if ! curl -s "$BASE/api/directorio.php" | grep -q '"pey_modo":"simulado"'; then echo "El entorno no está en modo simulado: no corro pruebas que cobran."; exit 1; fi
TMP=$(mktemp -d); trap 'rm -rf "$TMP"' EXIT
# Corre EN el servidor como root (ssh fulldi 'bash -s URL' < pruebas/recorrido.sh): al final borra las cuentas @codi.test.
limpiar() { sudo -u codi mysql codi_dev -N -e "DELETE c FROM cdi_cuentas c JOIN cdi_miembros m ON m.cuenta_id = c.id JOIN cdi_usuarios u ON u.id = m.usuario_id WHERE u.correo LIKE '%@codi.test'; DELETE FROM cdi_usuarios WHERE correo LIKE '%@codi.test';" 2>/dev/null; rm -rf "$TMP"; }
trap limpiar EXIT
# Corre desde el mismo servidor: su IP choca con el límite de 5 registros por hora. Se libera sólo el de registro.
sudo -u codi mysql codi_dev -N -e "DELETE FROM cdi_limites WHERE clave LIKE 'registro:%'"
JAR=$TMP/galletas
FALLAS=0
ok()   { echo "  ok   $1"; }
mal()  { echo "  MAL  $1"; FALLAS=$((FALLAS+1)); }
campo() { python3 -c "import sys,json; d=json.load(sys.stdin); print(eval('d'+sys.argv[1]))" "$1" 2>/dev/null; }
uuid() { python3 -c 'import uuid; print(uuid.uuid4())'; }
web()  { curl -s -b "$JAR" -c "$JAR" -H "Origin: $BASE" -H 'Content-Type: application/json' "$@"; }

CORREO="prueba-$(date +%s)-$RANDOM@codi.test"
CLAVE=$(python3 -c 'import secrets; print(secrets.token_urlsafe(18))')

echo "1. Alta y sesión web"
R=$(web -X POST "$BASE/api/registro.php" -d "{\"nombre\":\"Prueba\",\"correo\":\"$CORREO\",\"clave\":\"$CLAVE\",\"canal\":\"web\"}")
[ "$(echo "$R" | campo "['ok']")" = "True" ] && ok "registro" || mal "registro: $R"
R=$(web "$BASE/api/yo.php"); CSRF=$(echo "$R" | campo "['csrf']")
[ -n "$CSRF" ] && [ "$(echo "$R" | campo "['pey_modo']")" = "simulado" ] && ok "yo (modo simulado, csrf)" || mal "yo: $R"
CODIGO=$(web -o /dev/null -w '%{http_code}' -X POST "$BASE/api/cobro_crear.php" -d '{}')
[ "$CODIGO" = "403" ] && ok "POST sin CSRF → 403" || mal "POST sin CSRF dio $CODIGO"
CODIGO=$(curl -s -o /dev/null -w '%{http_code}' -X POST -H "Origin: https://malo.example" -H 'Content-Type: application/json' "$BASE/api/login.php" -d '{}')
[ "$CODIGO" = "403" ] && ok "login desde otro origen → 403" || mal "otro origen dio $CODIGO"
X=(-H "X-CSRF: $CSRF")

echo "2. Fundación y CLABE"
RFC=$(python3 -c 'import random; print("PRU"+"%06d"%random.randint(0,999999)+"AB1")')
R=$(web "${X[@]}" -X POST "$BASE/api/fundacion.php" -d "{\"nombre\":\"Recorrido\",\"razon_social\":\"Recorrido AC\",\"rfc\":\"$RFC\",\"descripcion\":\"Fundación del recorrido automático, se borra al terminar la prueba.\"}")
[ "$(echo "$R" | campo "['fundacion']['estado']")" = "registro" ] && ok "perfil de fundación" || mal "perfil: $R"
R=$(web "${X[@]}" -X POST "$BASE/api/banco.php" -d "{\"uid\":\"$(uuid)\",\"clabe\":\"012180001234567890\",\"titular\":\"Prueba\"}")
[ "$(echo "$R" | campo "['ok']")" = "False" ] && ok "CLABE con dígito de control malo → rechazada" || mal "CLABE mala aceptada: $R"
CLABE=$(python3 -c '
b="01218000123456789"; p=[3,7,1]; s=sum((int(c)*p[i%3])%10 for i,c in enumerate(b)); print(b+str((10-s%10)%10))')
R=$(web "${X[@]}" -X POST "$BASE/api/banco.php" -d "{\"uid\":\"$(uuid)\",\"clabe\":\"$CLABE\",\"titular\":\"Prueba Uno\",\"alias\":\"Principal\"}")
[ "$(echo "$R" | campo "['cuenta_banco']['estado']")" = "PENDING" ] && ok "CLABE registrada (PENDING, BBVA ••$(echo "$R" | campo "['cuenta_banco']['ultimos4']"))" || mal "registro CLABE: $R"
web "${X[@]}" -X POST "$BASE/api/simular_pago.php" -d '{"activar_bancos":true}' > /dev/null
R=$(web "$BASE/api/banco.php")
[ "$(echo "$R" | campo "['cuentas'][0]['estado']")" = "ACTIVE" ] && ok "aviso bank.account.updated → ACTIVE (consulta de vuelta)" || mal "activar: $R"

echo "3. Donativo en persona (QR del panel), idempotente"
U=$(uuid)
R1=$(web "${X[@]}" -X POST "$BASE/api/cobro_crear.php" -d "{\"uid\":\"$U\",\"tipo\":\"qr\",\"monto_centavos\":8550,\"concepto\":\"Pedido 12\"}")
R2=$(web "${X[@]}" -X POST "$BASE/api/cobro_crear.php" -d "{\"uid\":\"$U\",\"tipo\":\"qr\",\"monto_centavos\":8550,\"concepto\":\"Pedido 12\"}")
[ "$(echo "$R1" | campo "['cobro']['estado']")" = "pendiente" ] && ok "cobro QR pendiente" || mal "cobro: $R1"
[ "$(echo "$R1" | campo "['cobro']['qr_texto']")" = "$(echo "$R2" | campo "['cobro']['qr_texto']")" ] && ok "mismo uid → mismo cobro" || mal "uid repetido dio otro cobro"
R=$(web "${X[@]}" -X POST "$BASE/api/simular_pago.php" -d "{\"uid\":\"$U\"}")
[ "$(echo "$R" | campo "['aviso']['respuesta']['resultado']")" = "pagado" ] && ok "aviso firmado → pagado" || mal "simular: $R"
R=$(web "$BASE/api/cobros.php?uid=$U")
[ "$(echo "$R" | campo "['cobros'][0]['pagado_centavos']")" = "8550" ] && ok "cobro pagado \$85.50" || mal "cobros: $R"

echo "4. Push con monto distinto queda en revisión"
U2=$(uuid)
web "${X[@]}" -X POST "$BASE/api/cobro_crear.php" -d "{\"uid\":\"$U2\",\"tipo\":\"push\",\"monto_centavos\":10000,\"concepto\":\"Abono\",\"telefono\":\"5512345678\"}" > /dev/null
R=$(web "${X[@]}" -X POST "$BASE/api/simular_pago.php" -d "{\"uid\":\"$U2\",\"monto_centavos\":9000}")
[ "$(echo "$R" | campo "['aviso']['respuesta']['resultado']")" = "revision" ] && ok "monto distinto → revisión" || mal "push: $R"

echo "5. Aviso con firma falsa"
CODIGO=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$BASE/api/webhook_pey.php" -H 'Content-Type: application/json' \
  -H "webhook-id: msg_falso" -H "webhook-timestamp: $(date +%s)" -H "webhook-signature: v1,AAAA" -d '{"type":"codi.qr.payment_received","transactionId":"X"}')
[ "$CODIGO" = "401" ] && ok "firma falsa → 401" || mal "firma falsa dio $CODIGO"

echo "6. Listas, CSV y app"
R=$(web "$BASE/api/cobros.php?estado=pagado")
[ "$(echo "$R" | campo "['cobrado_centavos']")" = "17550" ] && ok "total cobrado \$175.50 (85.50 + 90.00)" || mal "total: $R"
web "$BASE/api/cobros.php?formato=csv" | head -1 | grep -q "concepto" && ok "CSV" || mal "CSV"
R=$(curl -s -X POST -H 'Content-Type: application/json' "$BASE/api/login.php" -d "{\"correo\":\"$CORREO\",\"clave\":\"$CLAVE\",\"canal\":\"app\",\"aparato\":\"prueba\"}")
TOKEN=$(echo "$R" | campo "['token']")
[ ${#TOKEN} = 64 ] && ok "login de app → token" || mal "login app: $R"
R=$(curl -s -H "Authorization: Bearer $TOKEN" "$BASE/api/estado.php?version=1")
[ "$(echo "$R" | campo "['recomendada']")" = "5" ] && ok "estado de la app" || mal "estado: $R"
R=$(curl -s -X POST -H "Authorization: Bearer $TOKEN" "$BASE/api/salir.php")
CODIGO=$(curl -s -o /dev/null -w '%{http_code}' -H "Authorization: Bearer $TOKEN" "$BASE/api/yo.php")
[ "$CODIGO" = "401" ] && ok "salir mata el token" || mal "token vivo tras salir ($CODIGO)"
CODIGO=$(curl -s -o /dev/null -w '%{http_code}' -X POST -H 'Content-Type: application/json' "$BASE/api/login.php" -d "{\"correo\":\"$CORREO\",\"clave\":\"mala-mala-mala\"}")
[ "$CODIGO" = "401" ] && ok "contraseña mala → 401" || mal "contraseña mala dio $CODIGO"

echo
[ $FALLAS = 0 ] && echo "TODO BIEN" || { echo "$FALLAS FALLA(S)"; exit 1; }
