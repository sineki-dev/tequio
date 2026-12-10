#!/bin/bash
# Recorrido de fundaciones en MODO SIMULADO (sin dinero real). Corre EN el servidor, como root,
# porque prende un administrador de prueba, adelanta fechas y corre el guion de comisiones:
#   ssh fulldi 'bash -s https://codi.fulldi.com' < pruebas/fundaciones.sh
# Crea cuentas @codi.test con contraseñas al azar y las BORRA al terminar (no quedan en el directorio).
set -uo pipefail
BASE=${1:-https://codi.fulldi.com}
TMP=$(mktemp -d)
SQL() { sudo -u codi mysql codi_dev -N -e "$1"; }
limpiar() {
  SQL "DELETE c FROM cdi_cuentas c JOIN cdi_miembros m ON m.cuenta_id = c.id JOIN cdi_usuarios u ON u.id = m.usuario_id WHERE u.correo LIKE '%@codi.test';
       DELETE FROM cdi_usuarios WHERE correo LIKE '%@codi.test';"
  rm -rf "$TMP"
}
trap limpiar EXIT
# Corre desde el mismo servidor: su IP choca con el límite de 5 registros por hora. Se libera sólo el de registro.
sudo -u codi mysql codi_dev -N -e "DELETE FROM cdi_limites WHERE clave LIKE 'registro:%'"
FALLAS=0
ok()   { echo "  ok   $1"; }
mal()  { echo "  MAL  $1"; FALLAS=$((FALLAS+1)); }
campo() { python3 -c "import sys,json; d=json.load(sys.stdin); print(eval('d'+sys.argv[1]))" "$1" 2>/dev/null; }
uuid() { python3 -c 'import uuid; print(uuid.uuid4())'; }
clave() { python3 -c 'import secrets; print(secrets.token_urlsafe(18))'; }
rfc() { python3 -c 'import random,string; print("".join(random.choices("ABCDEFGHJKLMNPRSTUVWXYZ",k=3))+"%06d"%random.randint(0,999999)+"".join(random.choices(string.ascii_uppercase+string.digits,k=3)))'; }
clabe() { python3 -c '
import random; b="012180"+"".join(random.choice("0123456789") for _ in range(11)); p=[3,7,1]
s=sum((int(c)*p[i%3])%10 for i,c in enumerate(b)); print(b+str((10-s%10)%10))'; }
# alta <nombre-de-jar> → deja la sesión en el jar y el CSRF en $TMP/<jar>.csrf
alta() {
  local J=$TMP/$1 C="f-$1-$(date +%s)-$RANDOM@codi.test"
  curl -s -c "$J" -H "Origin: $BASE" -H 'Content-Type: application/json' -X POST "$BASE/api/registro.php" \
    -d "{\"nombre\":\"Prueba\",\"correo\":\"$C\",\"clave\":\"$(clave)\",\"canal\":\"web\"}" > /dev/null
  curl -s -b "$J" "$BASE/api/yo.php" | campo "['csrf']" > "$J.csrf"
  echo "$C"
}
w() { local J=$TMP/$1; shift; curl -s -b "$J" -c "$J" -H "Origin: $BASE" -H 'Content-Type: application/json' -H "X-CSRF: $(cat "$J.csrf")" "$@"; }
pub() { curl -s -H "Origin: $BASE" -H 'Content-Type: application/json' "$@"; }

echo "1. Alta de la fundación"
CF=$(alta f)
R=$(w f -X POST "$BASE/api/banco.php" -d "{\"uid\":\"$(uuid)\",\"clabe\":\"$(clabe)\",\"titular\":\"X\"}")
[ "$(echo "$R" | campo "['ok']")" = "False" ] && ok "CLABE antes del perfil → rechazada" || mal "CLABE sin perfil: $R"
R=$(w f -X POST "$BASE/api/fundacion.php" -d '{"nombre":"Casa Prueba","razon_social":"Casa Prueba AC","rfc":"XAXX010101000","descripcion":"Una descripción suficientemente larga para pasar la validación."}')
[ "$(echo "$R" | campo "['ok']")" = "False" ] && ok "RFC de persona física → rechazado" || mal "RFC físico aceptado: $R"
RFC=$(rfc)
R=$(w f -X POST "$BASE/api/fundacion.php" -d "{\"nombre\":\"Casa Ñandú de Prueba\",\"razon_social\":\"Casa Ñandú de Prueba, A.C.\",\"rfc\":\"$RFC\",\"causa\":\"ninez\",\"ciudad\":\"Puebla\",\"estado_mx\":\"Puebla\",\"descripcion\":\"Fundación de prueba del recorrido automático: se borra al terminar.\"}")
SLUG=$(echo "$R" | campo "['fundacion']['slug']")
[ "$(echo "$R" | campo "['fundacion']['estado']")" = "registro" ] && ok "perfil guardado (slug $SLUG)" || mal "perfil: $R"
R=$(w f -X POST "$BASE/api/cuota_pagar.php" -d "{\"uid\":\"$(uuid)\",\"inscripcion\":true}")
[ "$(echo "$R" | campo "['ok']")" = "False" ] && ok "inscripción sin CLABE → rechazada" || mal "inscripción sin CLABE: $R"
R=$(w f -X POST "$BASE/api/banco.php" -d "{\"uid\":\"$(uuid)\",\"clabe\":\"$(clabe)\",\"titular\":\"Casa Ñandú de Prueba, A.C.\",\"tipo\":\"PERSON\"}")
[ "$(echo "$R" | campo "['cuenta_banco']['estado']")" = "PENDING" ] && ok "CLABE registrada" || mal "CLABE: $R"
[ "$(SQL "SELECT tipo FROM cdi_cuentas_banco b JOIN cdi_fundaciones f ON f.cuenta_id=b.cuenta_id WHERE f.slug='$SLUG'")" = "BUSINESS" ] && ok "CLABE forzada a persona moral" || mal "CLABE no quedó BUSINESS"
w f -X POST "$BASE/api/simular_pago.php" -d '{"activar_bancos":true}' > /dev/null
R=$(pub "$BASE/api/directorio.php?slug=$SLUG")
[ "$(echo "$R" | campo "['ok']")" = "False" ] && ok "sin aprobar no sale en el directorio" || mal "sale sin aprobar: $R"

echo "2. Inscripción de \$1,500 a la cuenta de Codi"
UI=$(uuid)
R=$(w f -X POST "$BASE/api/cuota_pagar.php" -d "{\"uid\":\"$UI\",\"inscripcion\":true}")
[ "$(echo "$R" | campo "['cobro']['monto_centavos']")" = "150000" ] && [ "$(echo "$R" | campo "['cobro']['proposito']")" = "cuota" ] && ok "QR de inscripción \$1,500" || mal "inscripción: $R"
[ "$(SQL "SELECT COALESCE(cuenta_banco_id,'nulo') FROM cdi_cobros WHERE uid='$UI'")" = "nulo" ] && ok "la inscripción no va a la CLABE de la fundación" || mal "inscripción apuntó a la CLABE de la fundación"
R=$(w f -X POST "$BASE/api/simular_pago.php" -d "{\"uid\":\"$UI\"}")
[ "$(echo "$R" | campo "['aviso']['respuesta']['resultado']")" = "pagado" ] && ok "inscripción pagada" || mal "pago inscripción: $R"
R=$(w f "$BASE/api/fundacion.php")
[ "$(echo "$R" | campo "['fundacion']['estado']")" = "en_revision" ] && ok "pasa sola a revisión" || mal "estado tras pagar: $R"
R=$(w f -X POST "$BASE/api/cuota_pagar.php" -d "{\"uid\":\"$(uuid)\",\"inscripcion\":true}")
[ "$(echo "$R" | campo "['ok']")" = "False" ] && ok "no se cobra dos veces la inscripción" || mal "segunda inscripción: $R"
R=$(w f -X POST "$BASE/api/fundacion.php" -d "{\"nombre\":\"Casa Ñandú de Prueba\",\"razon_social\":\"Otra razón social\",\"rfc\":\"$RFC\",\"causa\":\"ninez\",\"descripcion\":\"Fundación de prueba del recorrido automático: se borra al terminar.\"}")
[ "$(echo "$R" | campo "['fundacion']['razon_social']")" = "Casa Ñandú de Prueba, A.C." ] && ok "en revisión no cambia la razón social" || mal "cambió razón social: $R"

echo "3. Aprobación (sólo administrador)"
CODIGO=$(w f -o /dev/null -w '%{http_code}' "$BASE/api/admin_fundaciones.php")
[ "$CODIGO" = "404" ] && ok "quien no es admin no ve la ruta (404)" || mal "no admin dio $CODIGO"
CA=$(alta a)
sudo -u codi APP_CONFIG=/srv/codi/privado/config.json php /srv/codi/dev/servidor/admin.php "$CA" > /dev/null
R=$(w a "$BASE/api/admin_fundaciones.php?estado=en_revision")
echo "$R" | campo "['fundaciones']" | grep -q "$SLUG" && ok "admin ve la fundación en revisión" || mal "lista admin: $R"
R=$(w a -X POST "$BASE/api/admin_fundaciones.php" -d "{\"slug\":\"$SLUG\",\"accion\":\"aprobar\"}")
[ "$(echo "$R" | campo "['ok']")" = "False" ] && ok "aprobar sin confirmar donataria SAT → no" || mal "aprobó sin SAT: $R"
R=$(w a -X POST "$BASE/api/admin_fundaciones.php" -d "{\"slug\":\"$SLUG\",\"accion\":\"correccion\"}")
[ "$(echo "$R" | campo "['ok']")" = "False" ] && ok "corrección sin motivo → no" || mal "corrección sin motivo: $R"
w a -X POST "$BASE/api/admin_fundaciones.php" -d "{\"slug\":\"$SLUG\",\"accion\":\"correccion\",\"motivo\":\"Falta la descripción de qué hacen con los donativos\"}" > /dev/null
R=$(w f "$BASE/api/fundacion.php")
[ "$(echo "$R" | campo "['fundacion']['estado']")" = "correccion" ] && [ -n "$(echo "$R" | campo "['fundacion']['motivo']")" ] && ok "la fundación ve la corrección y su motivo" || mal "corrección: $R"
w f -X POST "$BASE/api/fundacion.php" -d '{"accion":"enviar"}' > /dev/null
R=$(w a -X POST "$BASE/api/admin_fundaciones.php" -d "{\"slug\":\"$SLUG\",\"accion\":\"aprobar\",\"donataria_sat\":true}")
[ "$(echo "$R" | campo "['estado']")" = "aprobada" ] && ok "reenviada sin pagar otra vez y aprobada" || mal "aprobar: $R"

echo "4. Directorio y donativo público (sin cuenta)"
R=$(pub "$BASE/api/directorio.php?q=%C3%91and%C3%BA")
echo "$R" | campo "['fundaciones']" | grep -q "$SLUG" && ok "sale en el directorio (búsqueda con acentos)" || mal "directorio: $R"
echo "$R" | grep -qi "clabe\|correo\|@codi.test" && mal "el directorio filtra datos privados" || ok "sin CLABE ni correo en el directorio"
UD=$(uuid)
R=$(pub -X POST "$BASE/api/donar.php" -d "{\"slug\":\"$SLUG\",\"uid\":\"$UD\",\"tipo\":\"qr\",\"monto_centavos\":20000}")
[ "$(echo "$R" | campo "['donativo']['estado']")" = "pendiente" ] && ok "QR de donativo \$200" || mal "donar: $R"
CODIGO=$(curl -s -o /dev/null -w '%{http_code}' -H "Origin: https://malo.example" -H 'Content-Type: application/json' -X POST "$BASE/api/donar.php" -d "{\"slug\":\"$SLUG\",\"uid\":\"$(uuid)\",\"monto_centavos\":100}")
[ "$CODIGO" = "403" ] && ok "donar desde otro sitio → 403" || mal "otro origen dio $CODIGO"
R=$(pub -X POST "$BASE/api/donar.php" -d "{\"slug\":\"$SLUG\",\"uid\":\"$UI\",\"tipo\":\"qr\",\"monto_centavos\":100}")
[ "$(echo "$R" | campo "['ok']")" = "False" ] && ok "no se puede leer un cobro de cuota por donar.php" || mal "fuga de cuota: $R"
w f -X POST "$BASE/api/simular_pago.php" -d "{\"uid\":\"$UD\"}" > /dev/null
R=$(pub "$BASE/api/donar.php?slug=$SLUG&uid=$UD")
[ "$(echo "$R" | campo "['donativo']['estado']")" = "pagado" ] && ok "quien dona ve que llegó" || mal "estado donativo: $R"
R=$(w f "$BASE/api/cobros.php")
[ "$(echo "$R" | campo "['cobrado_centavos']")" = "20000" ] && ok "la fundación ve \$200 recibidos (sin contar la inscripción)" || mal "cobros fundación: $R"

echo "5. Comisión mensual del 1% y pausa"
SQL "UPDATE cdi_pagos pg JOIN cdi_cobros c ON c.id=pg.cobro_id SET pg.pagado_en = UTC_TIMESTAMP() - INTERVAL 1 MONTH WHERE c.uid='$UD'"
sudo -u codi APP_CONFIG=/srv/codi/privado/config.json php /srv/codi/dev/servidor/comisiones.php > /dev/null
sudo -u codi APP_CONFIG=/srv/codi/privado/config.json php /srv/codi/dev/servidor/comisiones.php > /dev/null
R=$(w f "$BASE/api/fundacion.php")
COM=$(echo "$R" | python3 -c "import sys,json; c=[c for c in json.load(sys.stdin)['cuotas'] if c['tipo']=='comision']; print(len(c), c[0]['monto_centavos'] if c else 0, c[0]['id'] if c else 0)")
read -r N MONTO CUOTA <<< "$COM"
[ "$N" = "1" ] && [ "$MONTO" = "200" ] && ok "comisión \$2.00 (1% de \$200), una sola aunque corra dos veces" || mal "comisión: $COM"
SQL "UPDATE cdi_cuotas SET vence_en = UTC_TIMESTAMP() - INTERVAL 1 HOUR WHERE id=$CUOTA"
sudo -u codi APP_CONFIG=/srv/codi/privado/config.json php /srv/codi/dev/servidor/comisiones.php > /dev/null
R=$(pub "$BASE/api/directorio.php?slug=$SLUG")
[ "$(echo "$R" | campo "['fundacion']['puede_donar']")" = "False" ] && ok "a los 10 días sin pagar: botón de donar pausado" || mal "pausa: $R"
R=$(pub -X POST "$BASE/api/donar.php" -d "{\"slug\":\"$SLUG\",\"uid\":\"$(uuid)\",\"tipo\":\"qr\",\"monto_centavos\":5000}")
[ "$(echo "$R" | campo "['ok']")" = "False" ] && ok "pausada no recibe donativos nuevos" || mal "donó pausada: $R"
UC=$(uuid)
w f -X POST "$BASE/api/cuota_pagar.php" -d "{\"uid\":\"$UC\",\"cuota\":$CUOTA}" > /dev/null
w f -X POST "$BASE/api/simular_pago.php" -d "{\"uid\":\"$UC\"}" > /dev/null
R=$(pub "$BASE/api/directorio.php?slug=$SLUG")
[ "$(echo "$R" | campo "['fundacion']['puede_donar']")" = "True" ] && ok "al pagar la comisión vuelve sola" || mal "reanudar: $R"

echo
[ $FALLAS = 0 ] && echo "TODO BIEN" || { echo "$FALLAS FALLA(S)"; exit 1; }
